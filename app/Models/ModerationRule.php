<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ModerationRule extends Model
{
    use HasFactory;

    protected $fillable = ['action', 'target_type', 'target', 'reason', 'created_by'];

    public static function urlOf($value): ?string
    {
        if (is_array($value)) return isset($value['id']) ? (string) $value['id'] : null;
        return is_string($value) ? $value : null;
    }

    public static function hostOf(?string $url): ?string
    {
        if (!$url) return null;
        $host = parse_url($url, PHP_URL_HOST);
        if (!$host) $host = parse_url('https://' . trim($url), PHP_URL_HOST);
        return $host ? strtolower($host) : null;
    }

    private static function matches(string $action, $actorUrl, $postUrl = null): bool
    {
        $actorUrl = self::urlOf($actorUrl);
        $postUrl = self::urlOf($postUrl);
        if (!$actorUrl && !$postUrl) return false;
        $host = $actorUrl ? self::hostOf($actorUrl) : null;

        return static::query()->where('action', $action)->where(function ($q) use ($actorUrl, $postUrl, $host) {
            $any = false;
            if ($actorUrl) {
                $q->where(function ($q2) use ($actorUrl, $host) {
                    $q2->where(function ($x) use ($actorUrl) {
                        $x->where('target_type', 'profile')->where('target', $actorUrl);
                    });
                    if ($host) {
                        $q2->orWhere(function ($x) use ($host) {
                            $x->where('target_type', 'instance')->where('target', $host);
                        });
                    }
                });
                $any = true;
            }
            if ($postUrl) {
                if ($any) {
                    $q->orWhere(function ($x) use ($postUrl) {
                        $x->where('target_type', 'post')->where('target', $postUrl);
                    });
                } else {
                    $q->where('target_type', 'post')->where('target', $postUrl);
                }
            }
        })->exists();
    }

    public static function blocksActor($actorUrl): bool
    {
        return self::matches('block', $actorUrl);
    }

    public static function mutesActor($actorUrl): bool
    {
        return self::matches('mute', $actorUrl);
    }

    public static function blocksPost($postUrl, $actorUrl = null): bool
    {
        return self::matches('block', $actorUrl, $postUrl);
    }

    public static function mutesPost($postUrl, $actorUrl = null): bool
    {
        return self::matches('mute', $actorUrl, $postUrl);
    }

    public static function hidesPost($postUrl, $actorUrl = null): bool
    {
        return self::blocksPost($postUrl, $actorUrl) || self::mutesPost($postUrl, $actorUrl);
    }
}
