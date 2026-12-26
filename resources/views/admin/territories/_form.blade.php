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
    $countryOptions = $countries ?? config('countries', []);
    $currentCountry = strtoupper((string) old('country_code', $territory->country_code));
    if ($currentCountry !== '' && !array_key_exists($currentCountry, $countryOptions)) {
        $countryOptions[$currentCountry] = $currentCountry;
    }
    $radiusValue = (int) old('radius_km', $territory->radius_km ?: 10);
    if ($radiusValue < 1) $radiusValue = 10;
@endphp
<form method="POST" action="{{ $action }}" class="bg-white shadow rounded p-6 space-y-5">
    @csrf
    @if (!empty($method)) @method($method) @endif

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
            <x-label for="name" value="Nombre" />
            <x-input id="name" name="name" class="block mt-1 w-full" value="{{ old('name', $territory->name) }}" required />
        </div>
        <div>
            <x-label for="slug" value="Slug" />
            <x-input id="slug" name="slug" class="block mt-1 w-full" value="{{ old('slug', $territory->slug) }}" required placeholder="Se genera al escribir el nombre" />
            <p class="mt-1 text-xs text-gray-500">Obligatorio. Se autogenera desde el nombre; puedes ajustarlo.</p>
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
            <x-label for="country_code" value="País" />
            <select id="country_code" name="country_code" class="block mt-1 w-full border-gray-300 rounded-md shadow-sm">
                <option value="">Selecciona un país</option>
                @foreach ($countryOptions as $code => $name)
                    <option value="{{ $code }}" @selected($currentCountry === strtoupper($code))>{{ $name }} ({{ $code }})</option>
                @endforeach
            </select>
        </div>
        <div>
            <x-label for="geoname_id" value="GeoNames ID (opcional)" />
            <x-input id="geoname_id" name="geoname_id" type="number" class="block mt-1 w-full" value="{{ old('geoname_id', $territory->geoname_id) }}" />
        </div>
        <div>
            <x-label for="visibility" value="Visibilidad" />
            <select id="visibility" name="visibility" class="block mt-1 w-full border-gray-300 rounded-md shadow-sm">
                <option value="public" @selected(old('visibility', $territory->visibility ?: 'public') === 'public')>Pública</option>
                <option value="private" @selected(old('visibility', $territory->visibility) === 'private')>Privada</option>
            </select>
        </div>
    </div>

    <div class="border-t pt-4">
        <label class="block text-sm font-medium text-gray-700">Ubicación en el mapa</label>
        <p class="mt-1 text-xs text-gray-500">Elige una única ubicación: un círculo (punto + radio) o un polígono. No hace falta escribir coordenadas.</p>
        <div class="mt-3 flex flex-wrap items-center gap-2">
            <button type="button" id="territory-draw-circle" class="btn btn-ghost btn-sm">Círculo (punto + radio)</button>
            <button type="button" id="territory-draw-polygon" class="btn btn-ghost btn-sm">Polígono</button>
            <button type="button" id="territory-finish-polygon" class="btn btn-primary btn-sm" disabled>Terminar polígono</button>
            <button type="button" id="territory-clear-geometry" class="btn btn-error btn-sm">Borrar ubicación</button>
            <label id="territory-radius-control" class="ml-auto flex items-center gap-2 text-sm text-gray-600">
                Radio: <strong id="territory-radius-value">{{ $radiusValue }}</strong> km
                <input type="range" id="territory-radius-slider" min="1" max="{{ max(1000, $radiusValue) }}" step="1" value="{{ $radiusValue }}" class="align-middle" />
            </label>
        </div>
        <div id="territory-map" class="mt-3 rounded-md border" style="height: 460px;"></div>
        <input type="hidden" id="centroid_lat" name="centroid_lat" value="{{ old('centroid_lat', $territory->centroid_lat) }}" />
        <input type="hidden" id="centroid_lng" name="centroid_lng" value="{{ old('centroid_lng', $territory->centroid_lng) }}" />
        <input type="hidden" id="radius_km" name="radius_km" value="{{ $radiusValue }}" />
        <textarea id="geometry" name="geometry" class="hidden">{{ old('geometry', $territory->geometry ? json_encode($territory->geometry, JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT) : '') }}</textarea>
        <p class="mt-2 text-xs text-gray-500">El territorio debe tener un punto con radio o un polígono dibujado en el mapa.</p>
    </div>

    <details class="border-t pt-4">
        <summary class="cursor-pointer text-sm font-medium text-gray-700">Fuente, licencia y atribución (opcional)</summary>
        <div class="mt-3 grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <x-label for="location_source" value="Fuente de localización" />
                <x-input id="location_source" name="location_source" class="block mt-1 w-full" placeholder="manual, OSM, GeoBoundaries, IGN..." value="{{ old('location_source', $territory->location_source) }}" />
            </div>
            <div>
                <x-label for="source_url" value="URL de la fuente" />
                <x-input id="source_url" name="source_url" class="block mt-1 w-full" value="{{ old('source_url', $territory->source_url) }}" />
            </div>
            <div>
                <x-label for="license" value="Licencia" />
                <x-input id="license" name="license" class="block mt-1 w-full" placeholder="ODbL 1.0, CC BY 4.0..." value="{{ old('license', $territory->license) }}" />
            </div>
            <div>
                <x-label for="attribution" value="Atribución" />
                <x-input id="attribution" name="attribution" class="block mt-1 w-full" value="{{ old('attribution', $territory->attribution) }}" />
            </div>
        </div>
    </details>

    <div class="flex justify-end gap-2">
        <a href="{{ route('admin.territories.index') }}" class="btn btn-ghost">Cancelar</a>
        <button type="submit" class="btn btn-primary">Guardar</button>
    </div>
</form>
@vite(['resources/js/territory-editor.js'])
