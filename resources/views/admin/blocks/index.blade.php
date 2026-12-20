<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 leading-tight">Bloqueos</h2></x-slot>
    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
            <form method="POST" action="{{ route('admin.blocks.store') }}" class="bg-white shadow rounded p-6">
                @csrf
                <h3 class="font-semibold mb-3">Añadir bloqueo</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div><x-label for="actor" value="Actor (URL ActivityPub)" /><x-input id="actor" name="actor" class="block mt-1 w-full" value="{{ old('actor') }}" required /></div>
                    <div><x-label for="object" value="Objeto bloqueado (URL)" /><x-input id="object" name="object" class="block mt-1 w-full" value="{{ old('object') }}" required /></div>
                </div>
                <div class="mt-4 text-right"><button class="btn btn-primary">Bloquear</button></div>
            </form>
            <div class="bg-white shadow rounded overflow-x-auto">
                <table class="table w-full">
                    <thead><tr><th>ID</th><th>Actor</th><th>Objeto</th><th>Fecha</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($blocks as $block)
                        <tr>
                            <td>{{ $block->id }}</td><td class="break-all">{{ $block->actor }}</td><td class="break-all">{{ $block->object }}</td><td>{{ $block->created_at }}</td>
                            <td class="text-right">
                                <form method="POST" action="{{ route('admin.blocks.destroy', $block) }}" onsubmit="return confirm('¿Eliminar bloqueo?')">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-xs btn-error">Eliminar</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div>{{ $blocks->links() }}</div>
        </div>
    </div>
</x-app-layout>
