<div class="p-4">
    @if (!$puede)
        <p class="text-sm text-gray-600">Solo los administradores del equipo pueden gestionar miembros federados.</p>
    @else
        <div class="py-4">
            <p class="text-sm text-gray-700">
                Gestiona aquí las invitaciones y membresías federadas por ActivityPub.
                Los miembros locales del equipo se gestionan en la sección de miembros de Jetstream.
            </p>
        </div>

        @if ($mensaje)
            <div class="alert alert-warning mb-4">{{ $mensaje }}</div>
        @endif

        <div class="flex justify-between gap-4">
            <div class="w-full border-x">
                <h2 class="font-bold p-2 text-xl border-y">Administradores</h2>
                @foreach ($list['admin'] as $m)
                    <div class="border-b">
                        <div class="m-2"><x-fediverso.actor :actor="$m" /></div>
                        <div class="text-right p-2">
                            <button wire:click="SetRol('{{ $m['id'] }}','editor')" class="btn btn-xs btn-primary">Editor</button>
                            <button wire:click="BorrarMiembro('{{ $m['id'] }}')" class="btn btn-xs btn-primary">Borrar</button>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="w-full border-x">
                <h2 class="font-bold p-2 text-xl border-y">Editores</h2>
                @foreach ($list['editor'] as $m)
                    <div class="border-b">
                        <div class="m-2"><x-fediverso.actor :actor="$m" /></div>
                        <div class="text-right p-2">
                            <button wire:click="SetRol('{{ $m['id'] }}','admin')" class="btn btn-xs btn-primary">Administrador</button>
                            <button wire:click="BorrarMiembro('{{ $m['id'] }}')" class="btn btn-xs btn-primary">Borrar</button>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="w-full border-x">
                <h2 class="font-bold p-2 text-xl border-y">Solicitudes</h2>
                @foreach ($list['Join'] as $m)
                    <div class="border-b">
                        <div class="m-2"><x-fediverso.actor :actor="$m" /></div>
                        <div class="text-right p-2 flex flex-items">
                            <div class="w-full text-left text-xs">{{ $m['created_at']->diffForHumans() }}</div>
                            <div class="w-full">
                                <button wire:click="SetRol('{{ $m['id'] }}','editor')" class="btn btn-xs btn-primary">Aceptar</button>
                                <button wire:click="BorrarMiembro('{{ $m['id'] }}')" class="btn btn-xs btn-primary">Rechazar</button>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="w-full border-x">
                <h2 class="font-bold p-2 text-xl border-y">Invitaciones</h2>
                <div class="p-2 bg-base-200">
                    <p class="text-sm mb-2">Buscar usuario remoto para invitar:</p>
                    <x-input name="busca" wire:model.live.debounce.500ms="busca" id="buscaEquipo{{ $team->id ?? 'x' }}" class="w-full" Placeholder="user@instancia"/>
                    <span wire:target="Buscar" wire:loading.delay class="loading loading-ring loading-md"></span>
                    <div wire:target="Buscar" wire:loading.remove>
                        @if ($invitado)
                            <div class="m-2"><x-fediverso.actor :actor="$invitado" /></div>
                            <div class="text-right p-2 border-b">
                                <button wire:click="Invitar('{{ $invitado['id'] }}')" class="btn btn-xs btn-primary">Invitar</button>
                            </div>
                        @endif
                    </div>
                </div>
                <div class="p-2">
                    <p class="text-sm font-semibold mb-2">Invitaciones pendientes:</p>
                    @if (count($list['Invite']) == 0)
                        <p class="text-sm text-gray-500 italic">No hay invitaciones pendientes</p>
                    @else
                        @foreach ($list['Invite'] as $m)
                            <div class="border-b">
                                <div class="m-2"><x-fediverso.actor :actor="$m" /></div>
                                <div class="text-right p-2 flex flex-items">
                                    <div class="w-full text-left text-xs">Invitado {{ $m['created_at']->diffForHumans() }}</div>
                                    <div><button wire:click="BorrarMiembro('{{ $m['id'] }}')" class="btn btn-xs btn-error">Cancelar invitación</button></div>
                                </div>
                            </div>
                        @endforeach
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
