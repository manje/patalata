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
        
        // Verificar que la invitación es para el usuario actual
        if ($member->object !== $id) {
            session()->flash('error', 'No tienes permiso para aceptar esta invitación');
            return;
        }
        
        // Cambiar el estado a 'editor'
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
        
        // Verificar que la invitación es para el usuario actual
        if ($member->object !== $id) {
            session()->flash('error', 'No tienes permiso para rechazar esta invitación');
            return;
        }
        
        // Eliminar la invitación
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
