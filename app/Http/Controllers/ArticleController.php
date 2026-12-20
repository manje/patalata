<?php
namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\Category;
use App\Models\Member;
use App\Models\Team;
use App\Models\Apfile;
use App\Models\Reply;
use App\ActivityPub\ActivityPub;
use App\Traits\ModelFedi;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ArticleController extends Controller
{
    public function index()
    {
        $articles = Article::latest()->paginate(50);
        return view('articles.index', compact('articles'));
    }

    public function show(Request $request, $slug)
    {
        $article = Article::where('slug', $slug)->firstOrFail();
        if ($request->wantsJson())
            return response()->json($article->GetActivity());
        return view('articles.show', compact('article'));
    }

    public function create()
    {
        if (auth()->guest()) {
            return redirect()->route('login');
        }

        $user = auth()->user();

        if ($user && !is_null($user->allTeams())) 
            $equipos = $user->allTeams(); // Obtener equipos del usuario
        else
            $equipos = [];

        try {
            $categories = Category::all();
        } catch (\Exception $e) {
            Log::error('Error fetching data: ' . $e->getMessage());
            return view('articles.error', [
                'error' => 'Error al obtener datos necesarios para crear una campaña'
            ]);
        }
        $article=new Article();
        $article->campaigns=[];
        $uniqid=false;
        $article->uniqid=$uniqid;
        return view('articles.create', compact('categories', 'equipos', 'article','uniqid'));
    }

    public function store(Request $request)
    {
        $user = $request->user();
        if ($request->filled('team_id')) {
            abort_unless($user->belongsToTeam(Team::findOrFail($request->team_id)), 403);
        }

        $request->validate([
            'uniqid'=>'string',
            'name' => 'required|string|max:255',
            'summary' => 'required|string|max:2048',
            'content' => 'required|string|max:10000',
            'territory_id' => 'nullable|exists:territories,id',
            'team_id' => 'nullable|exists:teams,id',
            'categories' => 'nullable|array', // El nombre del campo es 'categorias'
            'categories.*' => 'exists:categories,id', // Verifica que cada categoría seleccionada exista
        ],
        [
            'name.required' => 'El nombre es obligatorio.',
            'name.max' => 'El nombre no debe exceder los 250 caracteres.',
            'summary.required' => 'El resumen es obligatorio.',
            'summary.max' => 'El resumen no debe exceder los 2000 caracteres.',
            'content.required' => 'El contenido de la campaña es obligatorio.',
            'territory_id.exists' => 'El territorio seleccionado no existe.',
            'team_id.exists' => 'El equipo seleccionado no existe.',
            'categories.*.exists' => 'Al menos una categoría seleccionada no existe.',
        ]
        
        );

        $dir = now()->format('Y/m');
        $destinationDir = "articles/$dir";

        // Verifica si el directorio existe, si no, lo crea
        if (!Storage::disk('public')->exists($destinationDir)) {
            Storage::disk('public')->makeDirectory($destinationDir);
        }


        $uniqid = $request->uniqid ?? null;
        $files = $uniqid ? Session::get('multimedia_tmp_'.$uniqid, []) : [];
        $article = null;

        DB::transaction(function () use (&$article, $request, $files, $destinationDir) {
            $article = new Article();
            $article->fill([
                'user_id' => Auth::user()->id,
                'team_id' => $request->team_id,
                'name' => $request->name,
                'summary' => $request->summary,
                'content' => $request->content,
            ]);
            $article->deferFederation = true;
            $article->save();

            if ($request->has('categories')) {
                $article->categories()->sync($request->categories);
            }
            $article->syncTerritories($request->filled('territory_id') ? [$request->territory_id] : []);

            foreach ($files as $file) {
                if (empty($file['path']) || !Storage::disk('public')->exists($file['path'])) {
                    Log::warning('Adjunto temporal no encontrado: '.($file['path'] ?? ''));
                    continue;
                }
                Storage::disk('public')->move($file['path'], $destinationDir.'/'.basename($file['path']));
                Apfile::create([
                    'file_path' => $destinationDir.'/'.basename($file['path']),
                    'file_type' => $file['mime'] ?? 'application/octet-stream',
                    'alt_text' => $file['alt'] ?? '',
                    'apfileable_id' => $article->id,
                    'apfileable_type' => Article::class,
                ]);
            }
        });

        if ($uniqid) {
            Session::forget('multimedia_tmp_'.$uniqid);
        }
        $article->load('apfiles');
        $article->federateCreation();

        return redirect()->route('articles.show', $article->slug);
    }

    public function edit(Request $request, $slug)
    {
        $article = Article::where('slug', $slug)->firstOrFail();
        abort_unless(
            $article->user_id === $request->user()->id
                || ($article->team_id && $request->user()->ownsTeam($article->equipo)),
            403
        );
        $uniqid=false;
        $categories = Category::all();
        return view('articles.edit', compact('article', 'categories','uniqid'));
    }

    public function update(Request $request, $slug)
    {
        $article = Article::where('slug', $slug)->firstOrFail();
        abort_unless(
            $article->user_id === $request->user()->id
                || ($article->team_id && $request->user()->ownsTeam($article->equipo)),
            403
        );
        Session::flash('uniqid', $request->uniqid);

        $request->validate([
            'name' => 'required|string|max:255',
            'summary' => 'required|string|max:2048',
            'content' => 'required|string|max:10000',
            'territory_id' => 'nullable|exists:territories,id',
            'categories' => 'nullable|array', // El nombre del campo es 'categorias'
            'categories.*' => 'exists:categories,id', // Verifica que cada categoría seleccionada exista
        ],
        [
            'name.required' => 'El nombre es obligatorio.',
            'name.max' => 'El nombre no debe exceder los 250 caracteres.',
            'summary.required' => 'El resumen es obligatorio.',
            'summary.max' => 'El resumen no debe exceder los 2000 caracteres.',
            'content.required' => 'El contenido de la campaña es obligatorio.',
            'territory_id.exists' => 'El territorio seleccionado no existe.',
            'categories.*.exists' => 'Al menos una categoría seleccionada no existe.',
        ]
        );

        $dir = now()->format('Y/m');
        $destinationDir = "articles/$dir";

        $uniqid = $request->uniqid ?? null;
        $files = $uniqid ? Session::get('multimedia_tmp_'.$uniqid, []) : [];
        $old = $article->apfiles()->get();

        DB::transaction(function () use ($article, $request, $files, $destinationDir, $old) {
            $article->name = $request->name;
            $article->summary = $request->summary;
            $article->content = $request->content;
            $article->deferFederation = true;
            $article->save();

            if ($request->has('categories')) {
                $article->categories()->sync($request->categories);
            }
            $article->syncTerritories($request->filled('territory_id') ? [$request->territory_id] : []);

            foreach ($files as $file) {
                $existe = null;
                foreach ($old as $f) {
                    if ($f->file_path == $file['path']) {
                        $existe = $f;
                        break;
                    }
                }
                if ($existe) {
                    if ($existe->alt_text != ($file['alt'] ?? '')) {
                        $existe->alt_text = $file['alt'] ?? '';
                        $existe->save();
                    }
                } else {
                    if (empty($file['path']) || !Storage::disk('public')->exists($file['path'])) {
                        Log::warning('Adjunto temporal no encontrado: '.($file['path'] ?? ''));
                        continue;
                    }
                    Storage::disk('public')->move($file['path'], $destinationDir.'/'.basename($file['path']));
                    Apfile::create([
                        'file_path' => $destinationDir.'/'.basename($file['path']),
                        'file_type' => $file['mime'] ?? 'application/octet-stream',
                        'alt_text' => $file['alt'] ?? '',
                        'apfileable_id' => $article->id,
                        'apfileable_type' => Article::class,
                    ]);
                }
            }

            foreach ($old as $f) {
                $existe = false;
                foreach ($files as $file) {
                    if ($f->file_path == $file['path']) {
                        $existe = true;
                        break;
                    }
                }
                if (!$existe) {
                    Storage::disk('public')->delete($f->file_path);
                    $f->delete();
                }
            }
        });

        if ($uniqid) {
            Session::forget('multimedia_tmp_'.$uniqid);
        }
        $article->load('apfiles');
        $article->federateUpdate();

        return redirect()->route('articles.show', $article->slug);
    }

    public function replies($slug)
    {
        $article = Article::where('slug', $slug)->firstOrFail();
        $listado=Reply::where('reply', $article->GetActivity()['id']);
        $url=route('articles.replies', ['slug' => $slug]);
        return $article->Collection($listado,$url);
    }


}
