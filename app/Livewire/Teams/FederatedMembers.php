<?php

namespace App\Livewire\Teams;

use Livewire\Component;

use App\ActivityPub\ActivityPub;
use App\ActivityPub\MembershipFedi;
use App\Models\Member;
use App\Models\Team;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class FederatedMembers extends Component
{
    public $team;
    public $busca;
    public $invitado = null;
    public $mensaje = null;

    public function mount($team)
    {
        $this->team = $team;
    }

    private function equipo(): ?Team
    {
        $id = is_object($this->team) ? ($this->team->id ?? null) : ($this->team['id'] ?? null);
        return $id ? Team::find($id) : null;
    }

    private function autorizarAdmin(): Team
    {
        $team = $this->equipo();
        $user = Auth::user();
        if (!$team || !$user || $team->Rol($user) !== 'admin') {
            abort(403, 'No autorizado');
        }
        return $team;
    }

    public function updatedBusca()
    {
        $this->mensaje = null;
        $ap = new ActivityPub(ActivityPub::GetIdentidad());
        $this->invitado = $ap->GetActorByUsername($this->busca);
    }

    private function prevenirUltimoAdmin(Team $team, string $actor, string $rol): bool
    {
        if ($rol === 'admin') return true;
        $actorId = $team->GetActivity()['id'];
        $num = Member::where('actor', $actorId)->where('status', 'admin')->count();
        if ($num > 1) return true;
        $mem = Member::where('actor', $actorId)->where('object', $actor)->first();
        if (!$mem) return true;
        return $mem->status !== 'admin';
    }

    public function Invitar($actor = null)
    {
        $team = $this->autorizarAdmin();
        if (!$this->invitado || empty($this->invitado['id'])) return;
        $invitee = $this->invitado['id'];

        if (MembershipFedi::isLocal($invitee)) {
            $this->mensaje = 'Ese actor es local. Añádelo con el gestor de miembros del equipo.';
            return;
        }

        $actorId = $team->GetActivity()['id'];
        if (Member::where('actor', $actorId)->where('object', $invitee)->count() === 0) {
            Member::create([
                'actor' => $actorId,
                'object' => $invitee,
                'status' => 'Invite',
            ]);
        }
        $this->invitado = false;
        $this->busca = '';
        $this->mensaje = null;
    }

    public function SetRol($actor, $rol)
    {
        $team = $this->autorizarAdmin();
        if (!in_array($rol, ['admin', 'editor'], true)) return;
        Log::info("team setrol $actor - $rol");

        if (!$this->prevenirUltimoAdmin($team, $actor, $rol)) return;
        $actorId = $team->GetActivity()['id'];
        $member = Member::where('actor', $actorId)->where('object', $actor)->first();
        if ($member && !MembershipFedi::isLocal($member->object)) {
            $member->status = $rol;
            $member->save();
        }
    }

    public function BorrarMiembro($actor)
    {
        $team = $this->autorizarAdmin();
        Log::info("team borrar $actor");

        if (!$this->prevenirUltimoAdmin($team, $actor, 'delete')) return;
        $actorId = $team->GetActivity()['id'];
        $members = Member::where('actor', $actorId)->where('object', $actor)->get();
        foreach ($members as $member) {
            if (!MembershipFedi::isLocal($member->object)) {
                $member->delete();
            }
        }
    }

    public function render()
    {
        $team = $this->equipo();
        $list = ['admin' => [], 'editor' => [], 'Join' => [], 'Invite' => []];
        $puede = false;

        $user = Auth::user();
        if ($team && $user && $team->Rol($user) === 'admin') {
            $puede = true;
            $actorId = $team->GetActivity()['id'];
            $miembros = Member::where('actor', $actorId)->orderByDesc('id')->get();
            $ap = new ActivityPub($user);
            foreach ($miembros as $miembro) {
                if (MembershipFedi::isLocal($miembro->object)) continue;
                $k = $miembro->status;
                if (!isset($list[$k])) $k = 'editor';
                $actor = $ap->GetActorByUrl($miembro->object);
                if (is_array($actor)) {
                    $actor['created_at'] = $miembro->created_at;
                    $list[$k][] = $actor;
                }
            }
        }

        return view('livewire.teams.federated-members', [
            'team' => $team,
            'list' => $list,
            'invitado' => $this->invitado,
            'puede' => $puede,
            'mensaje' => $this->mensaje,
        ]);
    }
}
