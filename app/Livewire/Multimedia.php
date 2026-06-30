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
    public $uniqid=null;

    public function mount($files=false,$uniqid=false)
    {
        if ($files)
        {
            $this->files=[];
            foreach ($files as $file)
            {
                $this->files[]=['path'=>$file['file_path'],'mime'=>$file['file_type'],'alt'=>$file['alt_text']];
            }
        }
        if ($uniqid) {
            $this->uniqid = $uniqid;
            $this->files = session()->get('multimedia_tmp_' . $uniqid, []);
        } else {
            $this->uniqid = uniqid();
        }
        Session::put('multimedia_tmp_'.$this->uniqid, $this->files);
    }

    public function removeFile($key)
    {
        if (!isset($this->files[$key]['path'])) {
            return;
        }

        $path = $this->files[$key]['path'];

        // Prevenir Path Traversal y borrado de archivos fuera de temp_uploads
        if (str_contains($path, '..') || !str_starts_with($path, 'temp_uploads/')) {
            Log::warning("Intento de borrado de ruta no válida o Path Traversal: " . $path);
            session()->flash('error', 'Ruta de archivo no válida.');
            return;
        }

        // borro el fichero del storage
        Storage::disk('public')->delete($path);
        unset($this->files[$key]);
        Session::put('multimedia_tmp_'.$this->uniqid, $this->files);

    }

    public function updateAlt()
    {
        Session::put('multimedia_tmp_'.$this->uniqid, $this->files);
    }

    public function updatedMedia()
    {
        $this->validate([
            'media.*' => 'file|mimes:webp,jpeg,png,jpg,gif,mp4,mp3,wav,ogg,ogv|extensions:webp,jpeg,png,jpg,gif,mp4,mp3,wav,ogg,ogv|max:10240',
        ]);

        foreach ($this->media as $file) {
            
            $mime=mime_content_type($file->getRealPath());
            $path=$file->store("temp_uploads", "public");
            $this->files[]=['path'=>$path,'mime'=>$mime,'alt'=>''];
        }
        Session::put('multimedia_tmp_'.$this->uniqid, $this->files);
    }

    public function render()
    {
        return view('livewire.multimedia',['uniqid'=>$this->uniqid]);
    }
}
