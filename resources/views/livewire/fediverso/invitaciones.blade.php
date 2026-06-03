<div>
    @if (session()->has('success'))
        <div class="alert alert-success mb-4">
            {{ session('success') }}
        </div>
    @endif

    @if (session()->has('error'))
        <div class="alert alert-error mb-4">
            {{ session('error') }}
        </div>
    @endif

    @if (count($invitaciones) == 0)
        <div class="text-center py-12">
            <i class="fa-solid fa-envelope-open text-6xl text-gray-300 mb-4"></i>
            <p class="text-xl text-gray-500">No tienes invitaciones pendientes</p>
        </div>
    @else
        @foreach ($invitaciones as $invitacion)
            <div class="border-b p-4 hover:bg-base-200 transition">
                <div class="flex items-start gap-4">
                    <div class="flex-shrink-0">
                        @if (isset($invitacion['campaign']['icon']['url']))
                            <img src="{{ $invitacion['campaign']['icon']['url'] }}" 
                                 alt="{{ $invitacion['campaign']['name'] }}" 
                                 class="w-16 h-16 rounded-full">
                        @else
                            <div class="w-16 h-16 rounded-full bg-gray-300 flex items-center justify-center">
                                <i class="fa-solid fa-users text-2xl text-gray-600"></i>
                            </div>
                        @endif
                    </div>
                    
                    <div class="flex-1">
                        <div class="font-bold text-lg">
                            {{ $invitacion['campaign']['name'] }}
                        </div>
                        <div class="text-sm text-gray-600 mb-2">
                            @{{ $invitacion['campaign']['preferredUsername'] }}
                        </div>
                        
                        @if (isset($invitacion['campaign']['summary']))
                            <div class="text-sm text-gray-700 mb-3">
                                {!! \App\ActivityPub\ActivityPub::limpiarHtml($invitacion['campaign']['summary']) !!}
                            </div>
                        @endif
                        
                        <div class="text-xs text-gray-500 mb-3">
                            Invitado {{ $invitacion['member']->created_at->diffForHumans() }}
                        </div>
                        
                        <div class="flex gap-2">
                            <button 
                                wire:click="aceptarInvitacion({{ $invitacion['member']->id }})"
                                class="btn btn-sm btn-primary">
                                <i class="fa-solid fa-check mr-1"></i>
                                Aceptar invitación
                            </button>
                            <button 
                                wire:click="rechazarInvitacion({{ $invitacion['member']->id }})"
                                class="btn btn-sm btn-ghost">
                                <i class="fa-solid fa-times mr-1"></i>
                                Rechazar
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    @endif
</div>
