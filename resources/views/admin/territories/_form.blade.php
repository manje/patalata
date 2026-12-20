@if ($errors->any())
    <div class="alert alert-error mb-4"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif
<form method="POST" action="{{ $action }}" class="bg-white shadow rounded p-6 space-y-4">
    @csrf
    @if (!empty($method)) @method($method) @endif
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
            <x-label for="name" value="Nombre" />
            <x-input id="name" name="name" class="block mt-1 w-full" value="{{ old('name', $territory->name) }}" required />
        </div>
        <div>
            <x-label for="slug" value="Slug (opcional)" />
            <x-input id="slug" name="slug" class="block mt-1 w-full" value="{{ old('slug', $territory->slug) }}" />
        </div>
        <div>
            <x-label for="kind" value="Tipo" />
            <select id="kind" name="kind" class="block mt-1 w-full border-gray-300 rounded-md shadow-sm">
                @foreach (['country','region','autonomous_community','autonomous_city','province','municipality','city','district','neighborhood','custom'] as $kind)
                    <option value="{{ $kind }}" @selected(old('kind', $territory->kind ?: 'custom') === $kind)>{{ $kind }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <x-label for="parent_id" value="Territorio padre" />
            <select id="parent_id" name="parent_id" class="block mt-1 w-full border-gray-300 rounded-md shadow-sm">
                <option value="">Sin padre</option>
                @foreach ($territories as $parent)
                    <option value="{{ $parent->id }}" @selected((string) old('parent_id', $territory->parent_id) === (string) $parent->id)>{{ $parent->full_name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <x-label for="external_code" value="Código externo" />
            <x-input id="external_code" name="external_code" class="block mt-1 w-full" value="{{ old('external_code', $territory->external_code) }}" />
        </div>
        <div>
            <x-label for="country_code" value="País (2 letras)" />
            <x-input id="country_code" name="country_code" class="block mt-1 w-full" value="{{ old('country_code', $territory->country_code) }}" />
        </div>
        <div>
            <x-label for="centroid_lat" value="Latitud centro (opcional)" />
            <x-input id="centroid_lat" name="centroid_lat" class="block mt-1 w-full" value="{{ old('centroid_lat', $territory->centroid_lat) }}" />
        </div>
        <div>
            <x-label for="centroid_lng" value="Longitud centro (opcional)" />
            <x-input id="centroid_lng" name="centroid_lng" class="block mt-1 w-full" value="{{ old('centroid_lng', $territory->centroid_lng) }}" />
        </div>
        <div>
            <x-label for="radius_km" value="Radio km (opcional)" />
            <x-input id="radius_km" name="radius_km" class="block mt-1 w-full" value="{{ old('radius_km', $territory->radius_km) }}" />
        </div>
        <div>
            <x-label for="visibility" value="Visibilidad" />
            <select id="visibility" name="visibility" class="block mt-1 w-full border-gray-300 rounded-md shadow-sm">
                <option value="public" @selected(old('visibility', $territory->visibility ?: 'public') === 'public')>Pública</option>
                <option value="private" @selected(old('visibility', $territory->visibility) === 'private')>Privada</option>
            </select>
        </div>
    </div>
    <div>
        <x-label for="geometry" value="Geometría GeoJSON (Polygon/MultiPolygon)" />
        <textarea id="geometry" name="geometry" rows="6" class="block mt-1 w-full border-gray-300 rounded-md shadow-sm font-mono text-xs">{{ old('geometry', $territory->geometry ? json_encode($territory->geometry, JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT) : '') }}</textarea>
    </div>
    <div class="flex justify-end gap-2">
        <a href="{{ route('admin.territories.index') }}" class="btn btn-ghost">Cancelar</a>
        <button type="submit" class="btn btn-primary">Guardar</button>
    </div>
</form>
