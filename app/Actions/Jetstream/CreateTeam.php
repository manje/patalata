<?php

namespace App\Actions\Jetstream;

use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Laravel\Jetstream\Contracts\CreatesTeams;
use Laravel\Jetstream\Events\AddingTeam;
use Laravel\Jetstream\Jetstream;
use Illuminate\Support\Str;

class CreateTeam implements CreatesTeams
{
    /**
     * Validate and create a new team for the given user.
     *
     * @param  array<string, string>  $input
     */
    public function create(User $user, array $input): Team
    {
        Gate::forUser($user)->authorize('create', Jetstream::newTeamModel());

        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:25', 'unique:users', 'unique:teams', 'unique:campaigns', 'regex:/^[a-z0-9_]+$/'],

            ])->validateWithBag('createTeam');

        $slug = $input['slug'] ?? Str::slug($input['name'], '_');
        $baseSlug = $slug;
        for ($suffix = 1; \App\Models\User::where('slug', $slug)->exists()
            || Team::where('slug', $slug)->exists()
            || \App\Models\Campaign::where('slug', $slug)->exists(); $suffix++) {
            $slug = $baseSlug.'_'.$suffix;
        }

        AddingTeam::dispatch($user);
        $user->switchTeam($team = $user->ownedTeams()->create([
            'name' => $input['name'],
            'slug' => $slug,
            'personal_team' => false,
        ]));

        return $team;
    }
}
