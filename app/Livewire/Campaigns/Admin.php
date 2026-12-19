<?php

namespace App\Livewire\Campaigns;

use Livewire\Component;

use App\ActivityPub\ActivityPub;
use App\ActivityPub\MembershipFedi;
use App\Models\Campaign;
use App\Models\Member;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class Admin extends Component
{
    public $campaign;
    public $busca;
    public $invitado=null;

    public function mount($campaign)
    {
        $this->campaign=$campaign;
    }

    private function esRemota(): bool
    {
        return isset($this->campaign['id']) && !MembershipFedi::isLocal($this->campaign['id']);
    }

    private function actorIdentidad(): ?string
    {
        $identidad = ActivityPub::GetIdentidad(Auth::user());
        if (!$identidad) return null;
        $act = $identidad->GetActivity();
        return $act['id'] ?? null;
    }

    private function autorizarAdmin(): void
    {
        $user = Auth::user();
        $campaignId = $this->campaign['id'] ?? null;
        if (!$user || !$campaignId) {
            abort(403, 'No autorizado');
        }
        if ($this->esRemota()) {
            $actorId = $this->actorIdentidad();
            $member = Member::where('actor', $campaignId)->where('object', $actorId)->first();
            if (!$member || $member->status !== 'admin') {
                abort(403, 'No autorizado');
            }
            return;
        }
        $slug = basename(parse_url($campaignId, PHP_URL_PATH) ?: '');
        $model = Campaign::where('slug', $slug)->first();
        if (!$model || $model->Rol($user) !== 'admin') {
            abort(403, 'No autorizado');
        }
    }

    public function updatedBusca()
    {
        $ap=new ActivityPub(ActivityPub::GetIdentidad());
        $this->invitado=$ap->GetActorByUsername($this->busca);
    }

    public function PrevenirAdmin($actor,$rol)
    {
        if ($rol=='admin') return true;
        $num=Member::where('actor',$this->campaign['id'])->where('status','admin')->count();
        if ($num>1) return true;
        $mem=Member::where('actor',$this->campaign['id'])->where('object',$actor)->first();
        if (!$mem) return true; // Si no existe el miembro, permitir la operación
        if ($mem->status=='admin')
            return false;
        else
            return true;
    }

    public function Invitar($actor)
    {
        $this->autorizarAdmin();
        if (!$this->invitado || empty($this->invitado['id'])) return;
        $campaignId = $this->campaign['id'];
        $invitee = $this->invitado['id'];

        if ($this->esRemota()) {
            $adminId = $this->actorIdentidad();
            if ($adminId) {
                $activity = [
                    '@context' => 'https://www.w3.org/ns/activitystreams',
                    'id' => rtrim($adminId, '/') . '#invite-request/' . sha1($campaignId . '|' . $invitee),
                    'type' => 'Invite',
                    'actor' => $adminId,
                    'object' => $invitee,
                    'target' => MembershipFedi::moderatorsUrl($campaignId),
                    'to' => [$campaignId],
                ];
                MembershipFedi::sendActivity($adminId, $campaignId, $activity);
                MembershipFedi::forgetModeratorsCache($campaignId);
            }
        } else {
            if (Member::where('actor',$campaignId)->where('object',$invitee)->count()==0)
                Member::create([
                    'actor'=>$campaignId,
                    'object'=>$invitee,
                    'status'=>'Invite'
                ]);
        }

        $this->invitado=false;
        $this->busca='';
    }

    public function SetRol($actor,$rol)
    {
        $this->autorizarAdmin();
        Log::info("setrol $actor - $rol");
        if ($this->esRemota()) {
            if (!in_array($rol, ['admin','editor'], true)) return;
            $adminId = $this->actorIdentidad();
            if ($adminId) {
                $activity = [
                    '@context' => 'https://www.w3.org/ns/activitystreams',
                    'id' => rtrim($adminId, '/') . '#member-update-request/' . sha1($this->campaign['id'] . '|' . $actor . '|' . $rol . '|' . now()->timestamp),
                    'type' => 'Update',
                    'actor' => $adminId,
                    'object' => [
                        '@context' => 'https://www.w3.org/ns/activitystreams',
                        'id' => MembershipFedi::moderatorsUrl($this->campaign['id']) . '#member/' . sha1($actor),
                        'type' => 'CampaignMember',
                        'campaign' => $this->campaign['id'],
                        'member' => $actor,
                        'role' => $rol,
                        'updated' => now()->toIso8601String(),
                    ],
                    'to' => [$this->campaign['id']],
                ];
                MembershipFedi::sendActivity($adminId, $this->campaign['id'], $activity);
                MembershipFedi::forgetModeratorsCache($this->campaign['id']);
            }
            return;
        }
        if ($this->PrevenirAdmin($actor,$rol)) {
            $member = Member::where('actor',$this->campaign['id'])->where('object',$actor)->first();
            if ($member) {
                $member->status = $rol;
                $member->save();
            }
        }
    }

    public function BorrarMiembro($actor)
    {
        $this->autorizarAdmin();
        Log::info("borrar $actor");
        if ($this->esRemota()) {
            $adminId = $this->actorIdentidad();
            if ($adminId) {
                $activity = [
                    '@context' => 'https://www.w3.org/ns/activitystreams',
                    'id' => rtrim($adminId, '/') . '#member-remove-request/' . sha1($this->campaign['id'] . '|' . $actor . '|' . now()->timestamp),
                    'type' => 'Remove',
                    'actor' => $adminId,
                    'object' => $actor,
                    'target' => MembershipFedi::moderatorsUrl($this->campaign['id']),
                    'to' => [$this->campaign['id']],
                ];
                MembershipFedi::sendActivity($adminId, $this->campaign['id'], $activity);
                MembershipFedi::forgetModeratorsCache($this->campaign['id']);
            }
            return;
        }
        if ($this->PrevenirAdmin($actor,'delete')) {
            $members = Member::where('actor',$this->campaign['id'])->where('object',$actor)->get();
            foreach ($members as $member) {
                $member->delete();
            }
        }
    }

    public function render()
    {
        $list=['admin'=>[],'editor'=>[],'Join'=>[],'Invite'=>[]];
        if ($this->esRemota()) {
            $ap = new ActivityPub(Auth::user());
            $moderatorsUrl = $this->campaign['moderators'] ?? MembershipFedi::idOf($this->campaign['attributedTo'] ?? null) ?? MembershipFedi::moderatorsUrl($this->campaign['id']);
            $entries = $ap->GetModeratorsForAdmin($moderatorsUrl);
            foreach ($entries as $entry) {
                $k = $entry['status'] ?? 'editor';
                if (!isset($list[$k])) $k = 'editor';
                $actor = $ap->GetActorByUrl($entry['object']);
                if (is_array($actor)) {
                    $actor['created_at'] = Carbon::now();
                    $list[$k][] = $actor;
                }
            }
        } else {
            $miembros=Member::where('actor',$this->campaign['id'])->orderByDesc('id')->get();
            foreach ($miembros as $miembro)
            {
                $k=$miembro->status;
                $ap=new ActivityPub( Auth()->user() );
                $actor=$ap->GetActorByUrl($miembro->object);
                if ($actor)
                {
                    $actor['created_at']=$miembro->created_at;
                    $list[$k][]=$actor;
                }
            }
        }
        return view('livewire.campaigns.admin',[
            'campaign'=>$this->campaign,
            'list'=>$list,
            'invitado'=>$this->invitado,
        ]);
    }
}
