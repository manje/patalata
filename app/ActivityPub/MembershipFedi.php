<?php

namespace App\ActivityPub;

use App\Jobs\EnviarActividadToActor;
use App\Models\Member;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

/**
 * Construye y envía las actividades ActivityStreams 2.0 relacionadas con la
 * pertenencia a una campaña (Group):
 *
 *  - Invite(actor=campaña, object=invitado, target=moderators)
 *      -> Accept / Reject (por parte del invitado) / Undo (cancela la campaña)
 *  - Join(actor=miembro, object=campaña)
 *      -> Accept / Reject (por parte de la campaña) / Undo (retira el miembro)
 *  - Add / Remove (actor=campaña, object=moderador, target=moderators)
 *  - Leave (actor=miembro, object=campaña)
 *
 * Solo el lado local origina actividades; las recibidas por inbox se aplican
 * con actualizaciones directas de BD para no reenviarlas.
 */
class MembershipFedi
{
    private const CONTEXT = 'https://www.w3.org/ns/activitystreams';

    public static function isLocal(?string $url): bool
    {
        if (!$url) return false;
        return parse_url($url, PHP_URL_HOST) === parse_url(config('app.url'), PHP_URL_HOST);
    }

    public static function idOf($value): ?string
    {
        if (is_array($value)) return isset($value['id']) ? (string) $value['id'] : null;
        return is_string($value) ? $value : null;
    }

    public static function moderatorsUrl(string $actorId): string
    {
        return rtrim($actorId, '/') . '/moderators';
    }

    public static function targetBelongsToActor($target, string $actorId): bool
    {
        $target = self::idOf($target);
        if (!$target) return false;
        $expected = self::moderatorsUrl($actorId);
        return rtrim($target, '/') === rtrim($expected, '/');
    }

    public static function slugFromActor(string $actorId): string
    {
        $path = parse_url($actorId, PHP_URL_PATH) ?? '';
        return basename(rtrim($path, '/'));
    }

    public static function inviteId(string $campaignId, string $inviteeId): string
    {
        return rtrim($campaignId, '/') . '#invite/' . sha1($inviteeId);
    }

    public static function joinId(string $joinerId, string $campaignId): string
    {
        return rtrim($joinerId, '/') . '#join/' . sha1($campaignId);
    }

    public static function inviteActivity(Member $member): array
    {
        return [
            '@context' => self::CONTEXT,
            'id' => self::inviteId($member->actor, $member->object),
            'type' => 'Invite',
            'actor' => $member->actor,
            'object' => $member->object,
            'target' => self::moderatorsUrl($member->actor),
            'to' => [$member->object],
        ];
    }

    public static function joinActivity(Member $member): array
    {
        return [
            '@context' => self::CONTEXT,
            'id' => self::joinId($member->object, $member->actor),
            'type' => 'Join',
            'actor' => $member->object,
            'object' => $member->actor,
            'to' => [$member->actor],
        ];
    }

    public static function addActivity(Member $member): array
    {
        return [
            '@context' => self::CONTEXT,
            'id' => rtrim($member->actor, '/') . '#add/' . sha1($member->object),
            'type' => 'Add',
            'actor' => $member->actor,
            'object' => $member->object,
            'target' => self::moderatorsUrl($member->actor),
            'role' => $member->status,
            'to' => [$member->object],
        ];
    }

    /**
     * Representación ActivityStreams del rol de un miembro (extensión propia,
     * se envía dentro de un Update estándar).
     */
    public static function memberObject(Member $member): array
    {
        return [
            '@context' => self::CONTEXT,
            'id' => self::moderatorsUrl($member->actor) . '#member/' . sha1($member->object),
            'type' => 'CampaignMember',
            'campaign' => $member->actor,
            'member' => $member->object,
            'role' => $member->status,
            'updated' => $member->updated_at ? $member->updated_at->toIso8601String() : now()->toIso8601String(),
        ];
    }

    public static function updateMemberActivity(Member $member): array
    {
        return [
            '@context' => self::CONTEXT,
            'id' => rtrim($member->actor, '/') . '#member-update/' . sha1($member->object . '|' . $member->status . '|' . now()->timestamp),
            'type' => 'Update',
            'actor' => $member->actor,
            'object' => self::memberObject($member),
            'to' => [$member->object],
        ];
    }

    public static function forgetModeratorsCache(string $campaignActorId): void
    {
        $url = self::moderatorsUrl($campaignActorId);
        Cache::forget($url);
        Cache::forget($url . '?page=1');
    }

    public static function removeActivity(Member $member): array
    {
        return [
            '@context' => self::CONTEXT,
            'id' => rtrim($member->actor, '/') . '#remove/' . sha1($member->object),
            'type' => 'Remove',
            'actor' => $member->actor,
            'object' => $member->object,
            'target' => self::moderatorsUrl($member->actor),
            'to' => [$member->object],
        ];
    }

    public static function leaveActivity(Member $member): array
    {
        return [
            '@context' => self::CONTEXT,
            'id' => rtrim($member->object, '/') . '#leave/' . sha1($member->actor),
            'type' => 'Leave',
            'actor' => $member->object,
            'object' => $member->actor,
            'to' => [$member->actor],
        ];
    }

    /**
     * Envuelve una actividad en Accept/Reject/Undo.
     */
    public static function wrap(string $type, string $actor, array $object, array $to): array
    {
        $objectId = self::idOf($object) ?? json_encode($object);
        return [
            '@context' => self::CONTEXT,
            'id' => rtrim($actor, '/') . '#' . strtolower($type) . '/' . sha1($objectId),
            'type' => $type,
            'actor' => $actor,
            'object' => $object,
            'to' => $to,
        ];
    }

    /**
     * Eventos de creación de Member.
     */
    public static function created(Member $member): void
    {
        self::forgetModeratorsCache($member->actor);
        $campaignLocal = self::isLocal($member->actor);
        $memberLocal = self::isLocal($member->object);

        try {
            if ($member->status === 'Invite' && $campaignLocal && !$memberLocal) {
                self::send($member->actor, $member->object, self::inviteActivity($member));
            } elseif ($member->status === 'Join' && !$campaignLocal && $memberLocal) {
                // El miembro local solicita entrar en una campaña remota.
                self::send($member->object, $member->actor, self::joinActivity($member));
            } elseif (in_array($member->status, ['admin', 'editor'], true) && $campaignLocal && !$memberLocal) {
                self::send($member->actor, $member->object, self::addActivity($member));
            }
        } catch (\Throwable $e) {
            Log::error('[MEMBERSHIP-FEDI] created: ' . $e->getMessage());
        }
    }

    /**
     * Eventos de cambio de estado de Member.
     */
    public static function updating(Member $member): void
    {
        self::forgetModeratorsCache($member->actor);
        $old = $member->getOriginal('status');
        if ($old === $member->status) return;
        if (!in_array($member->status, ['admin', 'editor'], true)) return;

        $campaignLocal = self::isLocal($member->actor);
        $memberLocal = self::isLocal($member->object);

        try {
            if ($old === 'Invite') {
                if ($memberLocal && !$campaignLocal) {
                    $invite = self::inviteActivity($member);
                    self::send($member->object, $member->actor,
                        self::wrap('Accept', $member->object, $invite, [$member->actor]));
                } elseif ($campaignLocal && !$memberLocal) {
                    self::send($member->actor, $member->object, self::addActivity($member));
                }
            } elseif ($old === 'Join') {
                if ($campaignLocal && !$memberLocal) {
                    $join = self::joinActivity($member);
                    self::send($member->actor, $member->object,
                        self::wrap('Accept', $member->actor, $join, [$member->object]));
                }
            } elseif (in_array($old, ['admin', 'editor'], true)) {
                if ($campaignLocal && !$memberLocal) {
                    self::send($member->actor, $member->object, self::updateMemberActivity($member));
                }
            }

            if ($campaignLocal && !$memberLocal && $member->status === 'admin'
                && in_array($old, ['Invite', 'Join'], true)) {
                self::send($member->actor, $member->object, self::updateMemberActivity($member));
            }
        } catch (\Throwable $e) {
            Log::error('[MEMBERSHIP-FEDI] updating: ' . $e->getMessage());
        }
    }

    /**
     * Eventos de borrado de Member.
     */
    public static function deleting(Member $member): void
    {
        self::forgetModeratorsCache($member->actor);
        $campaignLocal = self::isLocal($member->actor);
        $memberLocal = self::isLocal($member->object);
        $status = $member->status;

        try {
            if ($status === 'Invite') {
                if ($memberLocal && !$campaignLocal) {
                    // El invitado rechaza la invitación.
                    $invite = self::inviteActivity($member);
                    self::send($member->object, $member->actor,
                        self::wrap('Reject', $member->object, $invite, [$member->actor]));
                } elseif ($campaignLocal && !$memberLocal) {
                    // La campaña cancela la invitación.
                    $invite = self::inviteActivity($member);
                    self::send($member->actor, $member->object,
                        self::wrap('Undo', $member->actor, $invite, [$member->object]));
                }
            } elseif ($status === 'Join') {
                if ($campaignLocal && !$memberLocal) {
                    // La campaña rechaza la solicitud.
                    $join = self::joinActivity($member);
                    self::send($member->actor, $member->object,
                        self::wrap('Reject', $member->actor, $join, [$member->object]));
                } elseif ($memberLocal && !$campaignLocal) {
                    // El miembro retira su solicitud.
                    $join = self::joinActivity($member);
                    self::send($member->object, $member->actor,
                        self::wrap('Undo', $member->object, $join, [$member->actor]));
                }
            } elseif (in_array($status, ['admin', 'editor'], true)) {
                if ($campaignLocal && !$memberLocal) {
                    self::send($member->actor, $member->object, self::removeActivity($member));
                } elseif ($memberLocal && !$campaignLocal) {
                    self::send($member->object, $member->actor, self::leaveActivity($member));
                }
            }
        } catch (\Throwable $e) {
            Log::error('[MEMBERSHIP-FEDI] deleting: ' . $e->getMessage());
        }
    }

    /**
     * Permite que otras partes (p. ej. el panel de administración remoto)
     * envíen actividades firmadas por un actor local.
     */
    public static function sendActivity(string $signerActorId, string $recipientId, array $activity): void
    {
        self::send($signerActorId, $recipientId, $activity);
    }

    /**
     * Comprueba si un actor es administrador de una campaña según la copia
     * local de Member. En el origen es la fuente de verdad; en una instancia
     * remota sirve para validar acciones delegadas recibidas.
     */
    public static function isCampaignAdmin(string $campaignId, ?string $actorId): bool
    {
        if (!$actorId) return false;
        $member = Member::where('actor', $campaignId)->where('object', $actorId)->first();
        return $member && $member->status === 'admin';
    }

    /**
     * Encola el envío de una actividad. Solo se envía si el actor que firma
     * (y del que parte la acción) es local y el destinatario es remoto.
     */
    private static function send(string $signerActorId, string $recipientId, array $activity): void
    {
        if (!self::isLocal($signerActorId)) return;
        if (self::isLocal($recipientId)) return;

        $slug = self::slugFromActor($signerActorId);
        $signer = ActivityPub::GetIdentidadBySlug($slug);
        if (!$signer) {
            Log::warning("[MEMBERSHIP-FEDI] No se encuentra el actor local $signerActorId");
            return;
        }

        Log::info('[MEMBERSHIP-FEDI] Enviando ' . ($activity['type'] ?? '?') . " $signerActorId -> $recipientId");
        Queue::push(new EnviarActividadToActor($signer, $recipientId, $activity));
    }
}
