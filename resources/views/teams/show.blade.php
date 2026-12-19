<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Team Settings') }}
        </h2>
    </x-slot>

    <div>
        <div class="max-w-7xl mx-auto py-10 sm:px-6 lg:px-8">
            {{-- @livewire('teams.update-team-name-form', ['team' => $team]) --}}

            <livewire:teams.update-team-nameimage-form :team="$team" />

            @livewire('teams.team-member-manager', ['team' => $team])

            @if (auth()->check() && $team->Rol(auth()->user()) === 'admin')
                <x-section-border />
                <div class="mt-10 sm:mt-0">
                    <h3 class="font-semibold text-lg text-gray-800 leading-tight">
                        Miembros federados (ActivityPub)
                    </h3>
                    <livewire:teams.federated-members :team="$team" />
                </div>
            @endif

            @if (Gate::check('delete', $team) && ! $team->personal_team)
                <x-section-border />

                <div class="mt-10 sm:mt-0">
                    @livewire('teams.delete-team-form', ['team' => $team])
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
