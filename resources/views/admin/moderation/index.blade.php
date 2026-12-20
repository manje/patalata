<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 leading-tight">Moderación</h2></x-slot>
    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
            @if ($errors->any())<div class="alert alert-error">{{ $errors->first() }}</div>@endif
            <form method="POST" action="{{ route('admin.moderation.store') }}" class="bg-white shadow rounded p-6">
                @csrf
                <h3 class="font-semibold mb-3">Nueva regla de moderación</h3>
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <x-label for="action" value="Acción" />
                        <select id="action" name="action" class="block mt-1 w-full border-gray-300 rounded-md shadow-sm">
                            <option value="block" @selected(old('action') === 'block')>Bloquear</option>
                            <option value="mute" @selected(old('action') === 'mute')>Silenciar</option>
                        </select>
                    </div>
                    <div>
                        <x-label for="target_type" value="Aplicar a" />
                        <select id="target_type" name="target_type" class="block mt-1 w-full border-gray-300 rounded-md shadow-sm">
                            <option value="profile" @selected(old('target_type') === 'profile')>Perfil</option>
                            <option value="post" @selected(old('target_type') === 'post')>Publicación</option>
                            <option value="instance" @selected(old('target_type') === 'instance')>Instancia</option>
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <x-label for="target" value="Objetivo" />
                        <x-input id="target" name="target" class="block mt-1 w-full" value="{{ old('target') }}" required placeholder="URL del perfil/publicación o dominio de la instancia" />
                    </div>
                    <div class="md:col-span-4">
                        <x-label for="reason" value="Motivo (opcional)" />
                        <x-input id="reason" name="reason" class="block mt-1 w-full" value="{{ old('reason') }}" />
                    </div>
                </div>
                <div class="mt-4 text-right"><button class="btn btn-primary">Guardar regla</button></div>
            </form>
            <div class="bg-white shadow rounded overflow-x-auto">
                <table class="table w-full">
                    <thead><tr><th>ID</th><th>Acción</th><th>Tipo</th><th>Objetivo</th><th>Motivo</th><th>Fecha</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($rules as $rule)
                        <tr>
                            <td>{{ $rule->id }}</td>
                            <td>
                                <span class="badge {{ $rule->action === 'block' ? 'badge-error' : 'badge-warning' }}">{{ $rule->action === 'block' ? 'Bloquear' : 'Silenciar' }}</span>
                            </td>
                            <td>{{ $rule->target_type }}</td>
                            <td class="break-all">{{ $rule->target }}</td>
                            <td>{{ $rule->reason }}</td>
                            <td>{{ $rule->created_at }}</td>
                            <td class="text-right">
                                <form method="POST" action="{{ route('admin.moderation.destroy', $rule) }}" onsubmit="return confirm('¿Eliminar regla?')">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-xs btn-error">Eliminar</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div>{{ $rules->links() }}</div>
        </div>
    </div>
</x-app-layout>
