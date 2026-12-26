<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('dashboard');
});

Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
])->group(function () {
    Route::get('/dashboard', function () {
        return view('dashboard');
    })->name('dashboard');
});

use App\Http\Controllers\EventoController;

Route::get('/agenda', [EventoController::class, 'index'])->name('eventos.index');
Route::middleware('auth')->group(function () {
    Route::get('/agenda/create', [EventoController::class, 'create'])->name('eventos.create');
    Route::post('/agenda', [EventoController::class, 'store'])->name('eventos.store');
});
Route::get('/agenda/{slug}', [EventoController::class, 'show'])->name('eventos.show');

use App\Http\Controllers\DenunciaController;
Route::middleware('auth')->group(function () {
    Route::get('/denuncias/create', [DenunciaController::class, 'create'])->name('denuncias.create');
    Route::post('/denuncias', [DenunciaController::class, 'store'])->name('denuncias.store');
});
Route::resource('denuncias', DenunciaController::class)->except(['create', 'store']);

use App\Http\Controllers\NotaController;
Route::prefix('notas')->group(function () {
    Route::get('/', [NotaController::class, 'index'])->name('notas.index');
    Route::middleware('auth')->group(function () {
        Route::get('/create', [NotaController::class, 'create'])->name('notas.create');
        Route::post('/', [NotaController::class, 'store'])->name('notas.store');
    });
    Route::get('/{slug}/replies', [NotaController::class, 'replies'])->name('notas.replies');
    Route::get('/{slug}', [NotaController::class, 'show'])->name('notas.show');
});

use App\Http\Controllers\CampaignController;
Route::get('/campaigns/@{slug}', [CampaignController::class, 'show'])->where('slug', '.*')->name('campaigns.show');
Route::middleware('auth')->group(function () {
    Route::resource('campaigns', CampaignController::class)->except(['index', 'show']);
});
Route::resource('campaigns', CampaignController::class)->only(['index', 'show']);

use App\Http\Controllers\ArticleController;
Route::prefix('articles')->group(function () {
    Route::get('/', [ArticleController::class, 'index'])->name('articles.index'); // Mostrar lista de posts
    Route::middleware('auth')->group(function () {
        Route::get('/create', [ArticleController::class, 'create'])->name('articles.create');
        Route::get('/edit/{slug}', [ArticleController::class, 'edit'])->name('articles.edit');
        Route::post('/', [ArticleController::class, 'store'])->name('articles.store');
        Route::put('/{slug}', [ArticleController::class, 'update'])->name('articles.update');
    });
    Route::get('/{slug}/replies', [ArticleController::class, 'replies'])->name('articles.replies');
    Route::get('/{slug}', [ArticleController::class, 'show'])->name('articles.show');
});

use App\Http\Controllers\EventController;
Route::prefix('/events')->group(function () {
    Route::get('/', [EventController::class, 'index'])->name('events.index');
    Route::middleware('auth')->group(function () {
        Route::get('/create', [EventController::class, 'create'])->name('events.create');
        Route::get('/edit/{slug}', [EventController::class, 'edit'])->name('events.edit');
        Route::post('/', [EventController::class, 'store'])->name('events.store');
        Route::put('/{slug}', [EventController::class, 'update'])->name('events.update');
    });
    Route::get('/{slug}/replies', [EventController::class, 'replies'])->name('events.replies');
    Route::get('/{slug}', [EventController::class, 'show'])->name('events.show');
});

use App\Http\Controllers\AnnounceController;
Route::prefix('announces')->group(function () {
    Route::get('/{slug}', [AnnounceController::class, 'show'])->name('announces.show');
});

use App\Http\Controllers\TareaController;

Route::middleware(['auth'])->group(function () {
    Route::get('/tareas', [TareaController::class, 'index'])->name('tareas.index');
    Route::post('/tareas/{tarea}/votar', [TareaController::class, 'votar'])->name('tareas.votar');
    Route::post('/tareas/{tarea}/quitar-voto', [TareaController::class, 'quitarVoto'])->name('tareas.quitarVoto');
});


use App\Http\Controllers\ActivityPubUserController;
use App\Http\Controllers\TerritoryController;

Route::get('/territories/{slug}', [TerritoryController::class, 'show'])
    ->name('territories.show');

Route::get('/ap/users/{slug}', [ActivityPubUserController::class, 'getActor'])
    ->name('activitypub.actor')
    ->middleware('throttle:1000,1');

Route::post('/ap/users/{slug}/inbox', [ActivityPubUserController::class, 'inbox'])
    ->name('activitypub.inbox')
    ->middleware('throttle:300,1');

Route::get('/ap/users/{slug}/outbox', [ActivityPubUserController::class, 'outbox'])
    ->name('activitypub.outbox')
    ->middleware('throttle:100,1'); 
Route::get('/ap/users/{slug}/following', [ActivityPubUserController::class, 'following'])
    ->name('activitypub.following')
    ->middleware('throttle:100,1'); 
Route::get('/ap/users/{slug}/followers', [ActivityPubUserController::class, 'followers'])
    ->name('activitypub.followers')
    ->middleware('throttle:100,1'); 
Route::get('/ap/users/{slug}/moderators', [ActivityPubUserController::class, 'moderators'])
    ->name('activitypub.moderators')
    ->middleware('throttle:100,1'); 



Use App\Http\Controllers\FediversoController;

Route::middleware(['auth'])->group(function () {
    Route::get('/fedi', [FediversoController::class, 'index'])->name('fediverso.index');
    Route::get('/fedi/invitaciones', function () {
        return view('fediverso.invitaciones');
    })->name('fediverso.invitaciones');
    Route::get('/@{slug}', [FediversoController::class, 'profile'])->where('slug', '.*')->name('fediverso.profile');
    Route::get('/capaign/@{slug}', [CampaignController::class, 'show'])->where('slug', '.*')->name('campaign.show');
});

Route::get('/.well-known/webfinger', [ActivityPubUserController::class, 'webFinger'])->name('activitypub.webfinger');

use App\Http\Controllers\Admin\AdminController;
Route::middleware('auth')->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminController::class, 'index'])->name('index');

    Route::get('/territories', [AdminController::class, 'territories'])->name('territories.index');
    Route::get('/territories/{territory}/children', [AdminController::class, 'territoryChildren'])->name('territories.children');
    Route::get('/territories/create', [AdminController::class, 'territoryCreate'])->name('territories.create');
    Route::post('/territories/import-spain', [AdminController::class, 'territoryImportSpain'])->name('territories.import-spain');
    Route::post('/territories/import-countries', [AdminController::class, 'territoryImportCountries'])->name('territories.import-countries');
    Route::post('/territories', [AdminController::class, 'territoryStore'])->name('territories.store');
    Route::get('/territories/{territory}/edit', [AdminController::class, 'territoryEdit'])->name('territories.edit');
    Route::put('/territories/{territory}', [AdminController::class, 'territoryUpdate'])->name('territories.update');
    Route::delete('/territories/{territory}', [AdminController::class, 'territoryDestroy'])->name('territories.destroy');

    Route::get('/moderation', [AdminController::class, 'moderation'])->name('moderation.index');
    Route::post('/moderation', [AdminController::class, 'moderationStore'])->name('moderation.store');
    Route::delete('/moderation/{rule}', [AdminController::class, 'moderationDestroy'])->name('moderation.destroy');

    Route::get('/blocks', [AdminController::class, 'blocks'])->name('blocks.index');
    Route::post('/blocks', [AdminController::class, 'blockStore'])->name('blocks.store');
    Route::delete('/blocks/{block}', [AdminController::class, 'blockDestroy'])->name('blocks.destroy');

    Route::get('/users', [AdminController::class, 'users'])->name('users.index');
    Route::put('/users/{user}/role', [AdminController::class, 'userRoleUpdate'])->name('users.role');
});
