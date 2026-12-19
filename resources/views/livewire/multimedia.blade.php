<div class="space-y-4">
    <div class="border-2 border-dashed border-gray-300 rounded-lg p-4 text-center">
        <input
            type="file"
            wire:model="media"
            multiple
            accept="image/*,audio/*,video/*"
            class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-md file:border-0 file:text-sm file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100"
        />
        <input type="hidden" name="uniqid" value="{{ $uniqid }}" />
        <p class="mt-2 text-xs text-gray-500">
            Puedes adjuntar imágenes, audio o vídeo. Máximo 10 MB por archivo.
        </p>
        <div wire:loading wire:target="media" class="mt-2 text-sm text-gray-500">
            Subiendo archivos...
        </div>
    </div>

    @error('media')
        <p class="text-sm text-red-500">{{ $message }}</p>
    @enderror
    @error('media.*')
        <p class="text-sm text-red-500">{{ $message }}</p>
    @enderror

    @foreach ($files as $key => $file)
        @php
            $mime = $file['mime'] ?? '';
            $src = asset('storage/' . ltrim($file['path'], '/'));
        @endphp
        <div class="border border-gray-200 rounded-lg p-3 flex gap-3 items-start"
             wire:key="media-file-{{ $uniqid }}-{{ $key }}-{{ md5($file['path']) }}">
            <div class="w-24 h-24 flex-shrink-0 bg-gray-100 rounded flex items-center justify-center overflow-hidden">
                @if (str_starts_with($mime, 'image/'))
                    <img src="{{ $src }}" alt="{{ $file['alt'] ?? '' }}" class="w-24 h-24 object-cover" />
                @elseif (str_starts_with($mime, 'video/'))
                    <video src="{{ $src }}" class="w-24 h-24 object-cover" muted></video>
                @elseif (str_starts_with($mime, 'audio/'))
                    <i class="fas fa-music text-2xl text-gray-400"></i>
                @else
                    <i class="fas fa-file text-2xl text-gray-400"></i>
                @endif
            </div>

            <div class="flex-1 min-w-0">
                <div class="text-xs text-gray-500 truncate mb-1">{{ basename($file['path']) }}</div>
                <textarea
                    class="w-full text-sm border-gray-300 rounded-md shadow-sm"
                    rows="2"
                    name="alt_{{ $key }}"
                    wire:model.live.debounce.500ms="files.{{ $key }}.alt"
                    wire:change="updateAlt"
                    placeholder="Texto alternativo para accesibilidad"
                ></textarea>
            </div>

            <button type="button"
                    class="text-gray-500 hover:text-red-600 p-1"
                    title="Quitar adjunto"
                    wire:click="removeFile({{ $key }})">
                <i class="fas fa-times"></i>
            </button>
        </div>
    @endforeach
</div>
