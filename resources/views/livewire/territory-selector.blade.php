<div class="mb-4">
    <label class="block text-sm font-medium text-gray-700">Territorio</label>
    <div class="mt-1">
        <input type="text"
               wire:model.live.debounce.300ms="search"
               placeholder="Buscar provincia, municipio o territorio..."
               class="block w-full border-gray-300 rounded-md shadow-sm focus:ring focus:ring-opacity-50" />
    </div>
    @if ($selectedTerritory)
        <div class="mt-2 flex items-center justify-between gap-2 rounded-md bg-indigo-50 px-3 py-2 text-sm text-indigo-800">
            <span>Seleccionado: <strong>{{ $selectedTerritory->full_name }}</strong> <span class="opacity-75">({{ $selectedTerritory->kind }})</span></span>
            <button type="button" wire:click="clearTerritory" class="text-xs underline">Quitar</button>
        </div>
    @endif
    <select wire:model.live="selected"
            id="{{ $name }}"
            class="mt-2 block w-full border-gray-300 rounded-md shadow-sm focus:ring focus:ring-opacity-50"
            {{ $required ? 'required' : '' }}>
        <option value="">Sin territorio</option>
        @foreach ($territories as $territory)
            <option value="{{ $territory->id }}">{{ $territory->full_name }} ({{ $territory->kind }})</option>
        @endforeach
    </select>
    <input type="hidden" name="{{ $name }}" value="{{ $selected }}" />
    @error($name)
        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
    @enderror
</div>
