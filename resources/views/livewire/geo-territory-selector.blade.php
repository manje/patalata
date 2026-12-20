<div class="mb-4">
    <label class="block text-sm font-medium text-gray-700">Territorio</label>
    <div class="mt-1 grid grid-cols-1 md:grid-cols-4 gap-2">
        <select wire:model.live="country_id" class="block w-full border-gray-300 rounded-md shadow-sm focus:ring focus:ring-opacity-50">
            <option value="">País</option>
            @foreach ($countries as $country)
                <option value="{{ $country->id }}">{{ $country->name }}</option>
            @endforeach
        </select>
        <select wire:model.live="community_id" class="block w-full border-gray-300 rounded-md shadow-sm focus:ring focus:ring-opacity-50" @disabled(empty($communities))>
            <option value="">{{ $communityLabel }}</option>
            @foreach ($communities as $community)
                <option value="{{ $community->id }}">{{ $community->name }}</option>
            @endforeach
        </select>
        <select wire:model.live="province_id" class="block w-full border-gray-300 rounded-md shadow-sm focus:ring focus:ring-opacity-50" @disabled(empty($provinces))>
            <option value="">{{ $provinceLabel }}</option>
            @foreach ($provinces as $province)
                <option value="{{ $province->id }}">{{ $province->name }}</option>
            @endforeach
        </select>
        <select wire:model.live="municipality_id" class="block w-full border-gray-300 rounded-md shadow-sm focus:ring focus:ring-opacity-50" @disabled(empty($municipalities))>
            <option value="">Municipio (opcional)</option>
            @foreach ($municipalities as $municipality)
                <option value="{{ $municipality->id }}">{{ $municipality->name }}</option>
            @endforeach
        </select>
    </div>
    @if ($custom)
        <div class="mt-2 text-sm text-indigo-700">Territorio seleccionado: <strong>{{ $custom->full_name }}</strong></div>
    @endif
    @if ($selectedId)
        <div class="mt-2 text-xs text-gray-500">
            <button type="button" wire:click="clearTerritory" class="underline">Quitar selección</button>
        </div>
    @endif
    <input type="hidden" name="{{ $name }}" value="{{ $selectedId }}" />
    @error($name)
        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
    @enderror
</div>
