<?php

namespace App\Livewire;

use Livewire\Component;

use App\ActivityPub\ActivityPub;
use App\Models\Member;
use Illuminate\Support\Facades\Auth;

class FediversoNavigationMenu extends Component
{
    public function getInvitacionesPendientesProperty()
    {
        $user = Auth::user();
        if (!$user) return 0;
        
        $ap = new ActivityPub($user);
        $identidad = $ap->GetIdentidad();
        
        if (!$identidad) return 0;
        
        $id = $identidad->GetActivity()['id'];
        
        return Member::where('status', 'Invite')
            ->where('object', $id)
            ->count();
    }

    public function render()
    {
        $identidad=ActivityPub::GetIdentidad();
        return view('livewire.fediverso-navigation-menu',compact('identidad'));
    }
}
