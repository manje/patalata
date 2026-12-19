<?php

namespace App\Livewire\Fediverso;

use Livewire\Component;
use App\ActivityPub\ActivityPub;
use App\Models\Member;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class Invitaciones extends Component
{
    public function aceptarInvitacion($memberId)
    {
        $member = Member::find($memberId);
        
        if (!$member) {
            session()->flash('error', 'Invitación no encontrada');
            return;
        }
        
        $user = Auth::user();
        $ap = new ActivityPub($user);
        $identidad = $ap->GetIdentidad();
        $id=$identidad->GetActivity()['id'];
        
        // Verificar que es una invitación pendiente y para el usuario actual
        if ($member->status !== 'Invite' || $member->object !== $id) {
            session()->flash('error', 'No tienes permiso para aceptar esta invitación');
            return;
        }

        // Cambiar el estado a 'editor' (dispara Accept saliente si la campaña es remota)
        $member->status = 'editor';
        $member->save();
        
        session()->flash('success', 'Invitación aceptada correctamente');
    }
    
    public function rechazarInvitacion($memberId)
    {
        $member = Member::find($memberId);
        
        if (!$member) {
            session()->flash('error', 'Invitación no encontrada');
            return;
        }
        
        $user = Auth::user();
        $ap = new ActivityPub($user);
        $identidad = $ap->GetIdentidad();
        $id = $identidad->GetActivity()['id'];
        
        // Verificar que es una invitación pendiente y para el usuario actual
        if ($member->status !== 'Invite' || $member->object !== $id) {
            session()->flash('error', 'No tienes permiso para rechazar esta invitación');
            return;
        }

        // Eliminar la invitación (dispara Reject saliente si la campaña es remota)
        $member->delete();
        
        session()->flash('success', 'Invitación rechazada');
    }

    public function render()
    {
        $user = Auth::user();
        $ap = new ActivityPub($user);
        $identidad = $ap->GetIdentidad();
        $id=$identidad->GetActivity()['id'];
        
        $invitaciones = [];
        Log::info($identidad);
        
        if ($id) {
            $members = Member::where('status', 'Invite')
                ->where('object', $id)
                ->orderByDesc('created_at')
                ->get();
            
            foreach ($members as $member) {
                $campaign = $ap->GetActorByUrl($member->actor);
                if ($campaign) {
                    $invitaciones[] = [
                        'member' => $member,
                        'campaign' => $campaign,
                    ];
                }
            }
        }
        
        return view('livewire.fediverso.invitaciones', [
            'invitaciones' => $invitaciones,
        ]);
    }
}
