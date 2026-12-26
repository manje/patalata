<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Block;
use App\Models\ModerationRule;
use App\Models\Territory;
use App\Models\User;
use App\Jobs\ImportSpainTerritoriesJob;
use App\Jobs\ImportWorldCountriesJob;
use App\Services\Geo\SpainTerritoryImporter;
use App\Services\Geo\WorldCountriesImporter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
        $roots = Territory::whereNull('parent_id')->withCount('children')->orderBy('name')->get();
        $total = Territory::count();
        return view('admin.territories.index', compact('roots', 'total'));
    }

    public function territoryChildren(Territory $territory)
    {
        $this->autorizarAdmin();
        $children = $territory->children()
            ->withCount('children')
            ->orderBy('name')
            ->get()
            ->map(function (Territory $child) {
                return [
                    'id' => $child->id,
                    'name' => $child->name,
                    'slug' => $child->slug,
                    'kind' => $child->kind,
                    'location' => $child->locationTypeLabel(),
                    'location_type' => $child->locationType(),
                    'location_source' => $child->location_source,
                    'license' => $child->license,
                    'geoname_id' => $child->geoname_id,
                    'has_children' => $child->children_count > 0,
                    'children_url' => route('admin.territories.children', $child),
                    'edit_url' => route('admin.territories.edit', $child),
                    'delete_url' => route('admin.territories.destroy', $child),
                ];
            });

        return response()->json(['children' => $children]);
    }

    public function territoryCreate()
    {
        $this->autorizarAdmin();
        $territory = new Territory();
        $territories = Territory::orderBy('name')->get();
        $countries = $this->countryOptions();
        return view('admin.territories.create', compact('territory', 'territories', 'countries'));
    }

    public function territoryStore(Request $request)
    {
        $this->autorizarAdmin();
        $data = $this->validateTerritory($request, null);
        Territory::create($data);
        return redirect()->route('admin.territories.index')->with('status', 'Territorio creado');
    }

    public function territoryImportSpain()
    {
        $this->autorizarAdmin();
        $status = Cache::get(SpainTerritoryImporter::STATUS_CACHE_KEY);
        if (is_array($status) && ($status['status'] ?? null) === 'running') {
            return redirect()->route('admin.territories.index')->with('status', 'Ya hay una importación de España en curso.');
        }
        ImportSpainTerritoriesJob::dispatch();
        return redirect()->route('admin.territories.index')->with('status', 'Importación de España encolada. Puede tardar unos minutos.');
    }

    public function territoryImportCountries()
    {
        $this->autorizarAdmin();
        $status = Cache::get(WorldCountriesImporter::STATUS_CACHE_KEY);
        if (is_array($status) && ($status['status'] ?? null) === 'running') {
            return redirect()->route('admin.territories.index')->with('status', 'Ya hay una importación de países en curso.');
        }
        ImportWorldCountriesJob::dispatch();
        return redirect()->route('admin.territories.index')->with('status', 'Importación de países encolada. Puede tardar unos minutos.');
    }

    public function territoryEdit(Territory $territory)
    {
        $this->autorizarAdmin();
        $territories = Territory::where('id', '!=', $territory->id)->orderBy('name')->get();
        $countries = $this->countryOptions();
        return view('admin.territories.edit', compact('territory', 'territories', 'countries'));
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
        $allowedKinds = ['country', 'region', 'city', 'custom'];
        if ($territory && $territory->kind && !in_array($territory->kind, $allowedKinds, true)) {
            $allowedKinds[] = $territory->kind;
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'slug' => ['required', 'string', 'max:255', 'alpha_dash', Rule::unique('territories', 'slug')->ignore($territory?->id)],
            'kind' => ['required', Rule::in($allowedKinds)],
            'parent_id' => 'nullable|exists:territories,id',
            'geoname_id' => ['nullable', 'integer', 'min:1', Rule::unique('territories', 'geoname_id')->ignore($territory?->id)],
            'country_code' => 'nullable|string|max:2',
            'geometry' => 'nullable|string',
            'centroid_lat' => 'nullable|numeric|between:-90,90',
            'centroid_lng' => 'nullable|numeric|between:-180,180',
            'radius_km' => 'nullable|integer|min:0|max:100000',
            'location_source' => 'nullable|string|max:255',
            'source_url' => 'nullable|string|max:2048',
            'license' => 'nullable|string|max:255',
            'attribution' => 'nullable|string|max:1000',
            'visibility' => 'nullable|in:public,private',
        ]);
        $validator->after(function ($v) use ($request) {
            if (!$request->filled('geometry')) return;
            $geometry = json_decode($request->geometry, true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($geometry)) {
                $v->errors()->add('geometry', 'El GeoJSON no es válido');
                return;
            }
            if (!in_array($geometry['type'] ?? null, ['Polygon', 'MultiPolygon'], true)
                || empty($geometry['coordinates'])
                || !is_array($geometry['coordinates'])) {
                $v->errors()->add('geometry', 'La geometría debe ser un GeoJSON Polygon o MultiPolygon válido');
            }
        });

        $data = $validator->validate();

        $geometry = null;
        if ($request->filled('geometry')) {
            $geometry = json_decode($request->geometry, true);
        }
        $data['geometry'] = $geometry;

        $hasPolygon = is_array($geometry)
            && in_array($geometry['type'] ?? null, ['Polygon', 'MultiPolygon'], true)
            && !empty($geometry['coordinates']);
        $hasCircle = ($data['centroid_lat'] ?? null) !== null
            && ($data['centroid_lng'] ?? null) !== null
            && !empty($data['radius_km'])
            && (int) $data['radius_km'] > 0;

        if (!$hasPolygon && !$hasCircle) {
            throw ValidationException::withMessages([
                'geometry' => 'Debe indicar un polígono GeoJSON válido o un círculo con latitud, longitud y radio mayor que 0.',
            ]);
        }
        if ($hasPolygon && $hasCircle) {
            throw ValidationException::withMessages([
                'geometry' => 'Elige una única ubicación: un polígono o un círculo, no ambos.',
            ]);
        }

        $data['bbox'] = $hasPolygon ? Territory::bboxFromGeometry($geometry) : null;
        if (empty($data['location_source'])) $data['location_source'] = 'manual';
        $data['visibility'] = $data['visibility'] ?? 'public';
        if (empty($data['parent_id'])) $data['parent_id'] = null;
        if (empty($data['radius_km'])) $data['radius_km'] = null;
        return $data;
    }

    private function countryOptions(): array
    {
        $countries = config('countries', []);
        if (!is_array($countries) || empty($countries)) {
            $path = config_path('countries.php');
            if (is_file($path)) {
                $loaded = require $path;
                if (is_array($loaded)) $countries = $loaded;
            }
        }
        return is_array($countries) ? $countries : [];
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
