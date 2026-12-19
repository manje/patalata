<?php

namespace App\Livewire;

use Livewire\Component;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;

class Multimedia extends Component
{
    use WithFileUploads;

    public $media = [];
    public $files = [];
    public $uniqid = null;

    public function mount($files = false, $uniqid = false)
    {
        if ($files) {
            $this->files = [];
            foreach ($files as $file) {
                $this->files[] = [
                    'path' => $file['file_path'],
                    'mime' => $file['file_type'],
                    'alt' => $file['alt_text'],
                ];
            }
        }
        if ($uniqid) {
            $this->uniqid = $uniqid;
            $this->files = session()->get('multimedia_tmp_' . $uniqid, $this->files);
        } else {
            $this->uniqid = uniqid();
        }
        Session::put('multimedia_tmp_' . $this->uniqid, $this->files);
    }

    public function removeFile($key)
    {
        if (!isset($this->files[$key]['path'])) {
            return;
        }

        $path = $this->files[$key]['path'];

        if (str_contains($path, '..')) {
            Log::warning('Ruta de adjunto no válida: ' . $path);
            return;
        }

        // Solo se borra físicamente si es un fichero temporal. Los ficheros
        // definitivos se eliminan en el controlador al guardar el formulario.
        if (str_starts_with($path, 'temp_uploads/')) {
            Storage::disk('public')->delete($path);
        }

        unset($this->files[$key]);
        $this->files = array_values($this->files);
        Session::put('multimedia_tmp_' . $this->uniqid, $this->files);
    }

    public function updateAlt()
    {
        Session::put('multimedia_tmp_' . $this->uniqid, $this->files);
    }

    public function updatedMedia()
    {
        $this->validate([
            'media.*' => 'file|mimes:webp,jpeg,png,jpg,gif,mp4,mp3,wav,ogg,ogv|extensions:webp,jpeg,png,jpg,gif,mp4,mp3,wav,ogg,ogv|max:10240',
        ]);

        foreach ($this->media as $file) {
            $mime = $file->getMimeType() ?: 'application/octet-stream';
            $path = $file->store('temp_uploads', 'public');
            if (!$path) continue;
            $this->files[] = [
                'path' => $path,
                'mime' => $mime,
                'alt' => '',
            ];
        }
        $this->media = [];
        Session::put('multimedia_tmp_' . $this->uniqid, $this->files);
    }

    public function render()
    {
        return view('livewire.multimedia', [
            'uniqid' => $this->uniqid,
        ]);
    }
}
