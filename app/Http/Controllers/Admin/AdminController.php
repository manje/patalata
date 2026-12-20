<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Block;
use App\Models\ModerationRule;
use App\Models\Territory;
use App\Models\User;
use App\Services\TerritoryImporter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    private function autorizarAdmin(): void
    {
        abort_unless(Auth::check() && Auth::user()->isAdmin(), 403, 'No autorizado');
    }

    public function index()
    {
        $this->autorizarAdmin();
        return view('admin.index', [
            'territoriesCount' => Territory::count(),
            'moderationCount' => ModerationRule::count(),
            'usersCount' => User::count(),
        ]);
    }

    public function territories()
    {
        $this->autorizarAdmin();
        $territories = Territory::with('parent')->orderBy('parent_id')->orderBy('name')->paginate(50);
        return view('admin.territories.index', compact('territories'));
    }

    public function territoryCreate()
    {
        $this->autorizarAdmin();
        $territory = new Territory();
        $territories = Territory::orderBy('name')->get();
        return view('admin.territories.create', compact('territory', 'territories'));
    }

    public function territoryStore(Request $request)
    {
        $this->autorizarAdmin();
        $data = $this->validateTerritory($request, null);
        Territory::create($data);
        return redirect()->route('admin.territories.index')->with('status', 'Territorio creado');
    }

    public function territoryImportSpain(TerritoryImporter $importer)
    {
        $this->autorizarAdmin();
        try {
            $counts = $importer->importSpain();
            $msg = sprintf(
                'Paquete de España importado: %d países, %d comunidades, %d provincias y %d municipios nuevos.',
                $counts['countries'], $counts['communities'], $counts['provinces'], $counts['municipalities']
            );
            return redirect()->route('admin.territories.index')->with('status', $msg);
        } catch (\Throwable $e) {
            return back()->withErrors(['import' => $e->getMessage()]);
        }
    }

    public function territoryImportWorld(TerritoryImporter $importer)
    {
        $this->autorizarAdmin();
        try {
            $counts = $importer->importWorld();
            $msg = sprintf(
                'Paquete mundial importado: %d países, %d regiones y %d ciudades nuevas.',
                $counts['countries'], $counts['regions'], $counts['cities']
            );
            return redirect()->route('admin.territories.index')->with('status', $msg);
        } catch (\Throwable $e) {
            return back()->withErrors(['import' => $e->getMessage()]);
        }
    }

    public function territoryEdit(Territory $territory)
    {
        $this->autorizarAdmin();
        $territories = Territory::where('id', '!=', $territory->id)->orderBy('name')->get();
        return view('admin.territories.edit', compact('territory', 'territories'));
    }

    public function territoryUpdate(Request $request, Territory $territory)
    {
        $this->autorizarAdmin();
        $data = $this->validateTerritory($request, $territory);
        if (!empty($data['parent_id']) && in_array((int) $data['parent_id'], $territory->descendantIds(), true)) {
            return back()->withErrors(['parent_id' => 'No puedes asignar un descendiente como padre'])->withInput();
        }
        $territory->update($data);
        return redirect()->route('admin.territories.index')->with('status', 'Territorio actualizado');
    }

    public function territoryDestroy(Territory $territory)
    {
        $this->autorizarAdmin();
        $territory->delete();
        return redirect()->route('admin.territories.index')->with('status', 'Territorio eliminado');
    }

    private function validateTerritory(Request $request, ?Territory $territory): array
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'slug' => ['nullable', 'string', 'max:255', 'alpha_dash', Rule::unique('territories', 'slug')->ignore($territory?->id)],
            'kind' => 'required|in:country,region,autonomous_community,autonomous_city,province,municipality,city,district,neighborhood,custom',
            'parent_id' => 'nullable|exists:territories,id',
            'external_code' => 'nullable|string|max:255',
            'country_code' => 'nullable|string|max:2',
            'geometry' => 'nullable|string',
            'centroid_lat' => 'nullable|numeric|between:-90,90',
            'centroid_lng' => 'nullable|numeric|between:-180,180',
            'radius_km' => 'nullable|integer|min:0|max:100000',
            'visibility' => 'nullable|in:public,private',
        ]);
        $validator->after(function ($v) use ($request) {
            if ($request->filled('geometry')) {
                json_decode($request->geometry, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    $v->errors()->add('geometry', 'El GeoJSON no es válido');
                }
            }
        });
        $data = $validator->validate();
        if ($request->filled('geometry')) {
            $data['geometry'] = json_decode($request->geometry, true);
        } else {
            $data['geometry'] = null;
        }
        $data['visibility'] = $data['visibility'] ?? 'public';
        if (empty($data['parent_id'])) $data['parent_id'] = null;
        return $data;
    }

    public function blocks()
    {
        $this->autorizarAdmin();
        $blocks = Block::latest()->paginate(50);
        return view('admin.blocks.index', compact('blocks'));
    }

    public function blockStore(Request $request)
    {
        $this->autorizarAdmin();
        $data = $request->validate([
            'actor' => 'required|string|max:2048',
            'object' => 'required|string|max:2048',
        ]);
        Block::firstOrCreate($data);
        return redirect()->route('admin.blocks.index')->with('status', 'Bloqueo guardado');
    }

    public function blockDestroy(Block $block)
    {
        $this->autorizarAdmin();
        $block->delete();
        return redirect()->route('admin.blocks.index')->with('status', 'Bloqueo eliminado');
    }

    public function moderation()
    {
        $this->autorizarAdmin();
        $rules = ModerationRule::latest()->paginate(50);
        return view('admin.moderation.index', compact('rules'));
    }

    public function moderationStore(Request $request)
    {
        $this->autorizarAdmin();
        $data = $request->validate([
            'action' => 'required|in:block,mute',
            'target_type' => 'required|in:profile,post,instance',
            'target' => 'required|string|max:2048',
            'reason' => 'nullable|string|max:1000',
        ]);
        $target = trim($data['target']);
        if ($data['target_type'] === 'instance') {
            $target = ModerationRule::hostOf($target) ?: strtolower(trim($target, '/'));
        }
        $rule = ModerationRule::firstOrCreate(
            [
                'action' => $data['action'],
                'target_type' => $data['target_type'],
                'target' => $target,
            ],
            [
                'reason' => $data['reason'] ?? null,
                'created_by' => Auth::id(),
            ]
        );
        if (!$rule->wasRecentlyCreated && !empty($data['reason'])) {
            $rule->reason = $data['reason'];
            $rule->save();
        }
        return redirect()->route('admin.moderation.index')->with('status', 'Regla de moderación guardada');
    }

    public function moderationDestroy(ModerationRule $rule)
    {
        $this->autorizarAdmin();
        $rule->delete();
        return redirect()->route('admin.moderation.index')->with('status', 'Regla de moderación eliminada');
    }

    public function users()
    {
        $this->autorizarAdmin();
        $users = User::orderBy('name')->get();
        $roles = User::ROLES;
        return view('admin.users.index', compact('users', 'roles'));
    }

    public function userRoleUpdate(Request $request, User $user)
    {
        $this->autorizarAdmin();
        $data = $request->validate(['role' => 'required|in:' . implode(',', User::ROLES)]);
        if ($user->role === User::ROLE_ADMIN && $data['role'] !== User::ROLE_ADMIN) {
            $admins = User::where('role', User::ROLE_ADMIN)->count();
            if ($admins <= 1) {
                return back()->withErrors(['role' => 'No puedes quitar el último administrador']);
            }
        }
        $user->role = $data['role'];
        $user->save();
        return redirect()->route('admin.users.index')->with('status', 'Rol actualizado');
    }
}
