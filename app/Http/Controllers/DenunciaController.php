<?php
namespace App\Http\Controllers;

use App\Models\Denuncia;
use App\Models\Municipio;
use App\Models\Category;
use App\Models\DenunciaFile;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;

class DenunciaController extends Controller
{
    public function index()
    {
        $denuncias = Denuncia::latest()->paginate(10);
        return view('denuncias.index', compact('denuncias'));
    }

    public function show($slug)
    {
        $denuncia = Denuncia::with('equipo', 'creador','denunciaFiles')->where('slug', $slug)->firstOrFail();
        return view('denuncias.show', compact('denuncia'));
    }

    public function create()
    {
    	// comprobamos por si no está registrado 
   		if (auth()->guest())
		{
			return redirect()->route('login');
		}
        // vemos si AllTemas es nulo
        if (is_null(auth()->user()->allTeams())==false) {
            $equipos = auth()->user()->allTeams(); // Obtener equipos del usuario
        } else {
            $equipos = [];
        }

        $municipios = Municipio::all();
        $categories = Category::all();
        $uniqid = false;
        return view('denuncias.create', compact('municipios', 'categories', 'equipos', 'uniqid'));
	
    }

    public function store(Request $request)
    {
        if ($request->filled('team_id')) {
            abort_unless(auth()->user()->belongsToTeam(\App\Models\Team::findOrFail($request->team_id)), 403);
        }
        $request->validate([
            'titulo' => 'required|string|max:255',
            'descripcion' => 'nullable|string',
            'municipio_id' => 'required|exists:municipios,id',
            'team_id' => 'nullable|exists:teams,id',
            'cover' => 'nullable|image|max:4096',
            'uniqid' => 'nullable|string',
            'categories' => 'nullable|array',
            'categories.*' => 'exists:categories,id',
        ]);

        $dir = now()->format('Y-m');
        $uniqid = $request->uniqid ?? null;
        $files = $uniqid ? Session::get('multimedia_tmp_'.$uniqid, []) : [];

        $denuncia = Denuncia::create([
            'user_id' => auth()->id(),
            'team_id' => $request->team_id,
            'municipio_id' => $request->municipio_id,
            'titulo' => $request->titulo,
            'descripcion' => $request->descripcion,
            'cover' => $request->file('cover') ? $request->file('cover')->store('denuncia/'.$dir, 'public') : null,
        ]);

        if ($request->has('categories')) {
            $denuncia->categories()->sync($request->categories);
        }

        foreach ($files as $file) {
            if (empty($file['path']) || !Storage::disk('public')->exists($file['path'])) {
                Log::warning('Adjunto temporal no encontrado: '.($file['path'] ?? ''));
                continue;
            }
            $type = $file['mime'] ?? '';
            if (!str_starts_with($type, 'image/') && !str_starts_with($type, 'video/') && !str_starts_with($type, 'audio/')) {
                continue;
            }
            $destination = 'denuncia/'.$dir.'/'.basename($file['path']);
            Storage::disk('public')->move($file['path'], $destination);
            DenunciaFile::create([
                'denuncia_id' => $denuncia->id,
                'file_path' => $destination,
                'file_type' => $type,
            ]);
        }

        if ($uniqid) {
            Session::forget('multimedia_tmp_'.$uniqid);
        }

        return redirect()->route('denuncias.show', $denuncia->slug);
    }
}
