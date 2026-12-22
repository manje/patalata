@if ($errors->any())
    <div class="alert alert-error mb-4"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif
@php
    $genericKinds = ['country' => 'País', 'region' => 'Región', 'city' => 'Ciudad', 'custom' => 'Personalizado'];
    $currentKind = old('kind', $territory->kind ?: 'custom');
    $kindOptions = $genericKinds;
    if (!array_key_exists($currentKind, $kindOptions)) {
        $kindOptions[$currentKind] = $currentKind . ' (heredado)';
    }
@endphp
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
                @foreach ($kindOptions as $kind => $label)
                    <option value="{{ $kind }}" @selected($currentKind === $kind)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <x-label for="parent_id" value="Territorio padre (opcional)" />
            <select id="parent_id" name="parent_id" class="block mt-1 w-full border-gray-300 rounded-md shadow-sm">
                <option value="">Sin padre</option>
                @foreach ($territories as $parent)
                    <option value="{{ $parent->id }}" @selected((string) old('parent_id', $territory->parent_id) === (string) $parent->id)>{{ $parent->full_name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <x-label for="geoname_id" value="GeoNames ID (opcional)" />
            <x-input id="geoname_id" name="geoname_id" type="number" class="block mt-1 w-full" value="{{ old('geoname_id', $territory->geoname_id) }}" />
        </div>
        <div>
            <x-label for="country_code" value="País ISO-2 (opcional)" />
            <x-input id="country_code" name="country_code" class="block mt-1 w-full" maxlength="2" value="{{ old('country_code', $territory->country_code) }}" />
        </div>
        <div>
            <x-label for="centroid_lat" value="Latitud del centro" />
            <x-input id="centroid_lat" name="centroid_lat" type="number" step="0.0000001" class="block mt-1 w-full" value="{{ old('centroid_lat', $territory->centroid_lat) }}" />
        </div>
        <div>
            <x-label for="centroid_lng" value="Longitud del centro" />
            <x-input id="centroid_lng" name="centroid_lng" type="number" step="0.0000001" class="block mt-1 w-full" value="{{ old('centroid_lng', $territory->centroid_lng) }}" />
        </div>
        <div>
            <x-label for="radius_km" value="Radio en km (para círculo)" />
            <x-input id="radius_km" name="radius_km" type="number" min="0" class="block mt-1 w-full" value="{{ old('radius_km', $territory->radius_km) }}" />
        </div>
        <div>
            <x-label for="location_source" value="Fuente de localización" />
            <x-input id="location_source" name="location_source" class="block mt-1 w-full" placeholder="manual, OSM, GeoBoundaries, IGN..." value="{{ old('location_source', $territory->location_source) }}" />
        </div>
        <div>
            <x-label for="source_url" value="URL de la fuente (opcional)" />
            <x-input id="source_url" name="source_url" class="block mt-1 w-full" value="{{ old('source_url', $territory->source_url) }}" />
        </div>
        <div>
            <x-label for="license" value="Licencia (opcional)" />
            <x-input id="license" name="license" class="block mt-1 w-full" placeholder="ODbL 1.0, CC BY 4.0..." value="{{ old('license', $territory->license) }}" />
        </div>
        <div>
            <x-label for="attribution" value="Atribución (opcional)" />
            <x-input id="attribution" name="attribution" class="block mt-1 w-full" value="{{ old('attribution', $territory->attribution) }}" />
        </div>
        <div>
            <x-label for="visibility" value="Visibilidad" />
            <select id="visibility" name="visibility" class="block mt-1 w-full border-gray-300 rounded-md shadow-sm">
                <option value="public" @selected(old('visibility', $territory->visibility ?: 'public') === 'public')>Pública</option>
                <option value="private" @selected(old('visibility', $territory->visibility) === 'private')>Privada</option>
            </select>
        </div>
    </div>

    <div class="mt-2">
        <label class="block text-sm font-medium text-gray-700">Ubicación en el mapa</label>
        <p class="text-xs text-gray-500">Haz clic para marcar el centro y usa el radio, o dibuja un polígono. El territorio debe tener polígono o círculo.</p>
        <div class="mt-2 flex flex-wrap gap-2">
            <button type="button" id="territory-draw-circle" class="btn btn-ghost btn-sm">Marcar punto</button>
            <button type="button" id="territory-draw-polygon" class="btn btn-ghost btn-sm">Dibujar polígono</button>
            <button type="button" id="territory-finish-polygon" class="btn btn-primary btn-sm" disabled>Terminar polígono</button>
            <button type="button" id="territory-clear-geometry" class="btn btn-error btn-sm">Limpiar ubicación</button>
        </div>
        <div id="territory-map" class="mt-2 rounded-md border" style="height: 420px;"></div>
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
@vite(['resources/js/territory-editor.js'])
