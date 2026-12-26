<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Territorios</h2>
            <div class="flex gap-2">
                <form method="POST" action="{{ route('admin.territories.import-spain') }}" class="inline" onsubmit="return confirm('¿Importar comunidades, provincias y municipios de España desde GeoBoundaries?')">
                    @csrf
                    <button class="btn btn-ghost btn-sm">Importar España</button>
                </form>
                <a href="{{ route('admin.territories.create') }}" class="btn btn-primary btn-sm">Nuevo territorio</a>
            </div>
        </div>
    </x-slot>
    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            @if (session('status'))<div class="alert alert-success mb-4">{{ session('status') }}</div>@endif
            @php
                $spainImportStatus = \Illuminate\Support\Facades\Cache::get(\App\Services\Geo\SpainTerritoryImporter::STATUS_CACHE_KEY);
            @endphp
            @if (is_array($spainImportStatus))
                <div class="alert mb-4 text-sm {{ ($spainImportStatus['status'] ?? '') === 'error' ? 'alert-error' : 'alert-info' }}">
                    <strong>Importación España:</strong> {{ $spainImportStatus['status'] ?? '' }}
                    @if (!empty($spainImportStatus['message'])) — {{ $spainImportStatus['message'] }} @endif
                    @if (!empty($spainImportStatus['counts']))
                        @php $c = $spainImportStatus['counts']; @endphp
                        — {{ $c['countries'] ?? 0 }} país, {{ $c['regions'] ?? 0 }} comunidades, {{ $c['subregions'] ?? 0 }} provincias, {{ $c['cities'] ?? 0 }} municipios
                    @endif
                </div>
            @endif
            <div class="bg-white shadow rounded overflow-x-auto">
                <table class="table w-full">
                    <thead><tr><th>ID</th><th>Nombre</th><th>Tipo</th><th>Padre</th><th>Ubicación</th><th>Fuente / Licencia</th><th>Visible</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($territories as $territory)
                        <tr>
                            <td>{{ $territory->id }}</td>
                            <td>{{ $territory->name }}<div class="text-xs text-gray-500">{{ $territory->slug }}</div></td>
                            <td>{{ $territory->kind }}</td>
                            <td>{{ $territory->parent?->name }}</td>
                            <td>
                                <span class="badge">{{ $territory->locationTypeLabel() }}</span>
                                @if ($territory->geoname_id)<div class="text-xs text-gray-500">GeoNames {{ $territory->geoname_id }}</div>@endif
                            </td>
                            <td>
                                {{ $territory->location_source ?: '—' }}
                                @if ($territory->license)<div class="text-xs text-gray-500">{{ $territory->license }}</div>@endif
                            </td>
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
