<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Territorios</h2>
            <div class="flex gap-2">
                <form method="POST" action="{{ route('admin.territories.import-spain') }}" class="inline" onsubmit="return confirm('¿Importar o actualizar los territorios de España?')">
                    @csrf
                    <button class="btn btn-ghost btn-sm">Importar España</button>
                </form>
                <form method="POST" action="{{ route('admin.territories.import-world') }}" class="inline" onsubmit="return confirm('¿Importar o actualizar países, regiones y ciudades del mundo?')">
                    @csrf
                    <button class="btn btn-ghost btn-sm">Importar mundo</button>
                </form>
                <a href="{{ route('admin.territories.create') }}" class="btn btn-primary btn-sm">Nuevo territorio</a>
            </div>
        </div>
    </x-slot>
    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            @if (session('status'))<div class="alert alert-success mb-4">{{ session('status') }}</div>@endif
            <div class="bg-white shadow rounded overflow-x-auto">
                <table class="table w-full">
                    <thead><tr><th>ID</th><th>Nombre</th><th>Tipo</th><th>Padre</th><th>Código</th><th>Visible</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($territories as $territory)
                        <tr>
                            <td>{{ $territory->id }}</td>
                            <td>{{ $territory->name }}<div class="text-xs text-gray-500">{{ $territory->slug }}</div></td>
                            <td>{{ $territory->kind }}</td>
                            <td>{{ $territory->parent?->name }}</td>
                            <td>{{ $territory->external_code }}</td>
                            <td>{{ $territory->visibility }}</td>
                            <td class="text-right whitespace-nowrap">
                                <a href="{{ route('admin.territories.edit', $territory) }}" class="btn btn-xs btn-primary">Editar</a>
                                <form method="POST" action="{{ route('admin.territories.destroy', $territory) }}" class="inline" onsubmit="return confirm('¿Eliminar territorio?')">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-xs btn-error">Eliminar</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $territories->links() }}</div>
        </div>
    </div>
</x-app-layout>
