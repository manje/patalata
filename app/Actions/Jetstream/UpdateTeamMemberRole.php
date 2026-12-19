<?php

namespace App\Actions\Jetstream;

use App\Models\Team;
use App\Models\User;
use Laravel\Jetstream\Actions\UpdateTeamMemberRole as BaseUpdateTeamMemberRole;

class UpdateTeamMemberRole extends BaseUpdateTeamMemberRole
{
    public function update($user, $team, $teamMemberId, string $role)
    {
        parent::update($user, $team, $teamMemberId, $role);

        if ($team instanceof Team) {
            $member = User::find($teamMemberId);
            if ($member) {
                $team->syncFederatedMember($member, $role);
            }
        }
    }
}
