<?php

namespace App\Jobs;

use App\Services\Geo\SpainTerritoryImporter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ImportSpainTerritoriesJob implements ShouldQueue
{
    use Queueable;

    public $timeout = 1800;
    public $tries = 1;

    public function handle(SpainTerritoryImporter $importer): void
    {
        $key = SpainTerritoryImporter::STATUS_CACHE_KEY;
        $startedAt = now()->toIso8601String();
        Cache::put($key, [
            'status' => 'running',
            'started_at' => $startedAt,
            'updated_at' => $startedAt,
            'message' => 'Iniciando importación de España...',
        ], now()->addHours(6));

        try {
            $counts = $importer->import(function (string $message) use ($key, $startedAt) {
                Cache::put($key, [
                    'status' => 'running',
                    'started_at' => $startedAt,
                    'updated_at' => now()->toIso8601String(),
                    'message' => $message,
                ], now()->addHours(6));
            });

            Cache::put($key, [
                'status' => 'done',
                'started_at' => $startedAt,
                'finished_at' => now()->toIso8601String(),
                'message' => 'Importación de España completada',
                'counts' => $counts,
            ], now()->addDay());
        } catch (\Throwable $e) {
            Cache::put($key, [
                'status' => 'error',
                'started_at' => $startedAt,
                'finished_at' => now()->toIso8601String(),
                'message' => $e->getMessage(),
            ], now()->addDay());
            Log::error('ImportSpainTerritoriesJob: ' . $e->getMessage(), ['exception' => $e]);
            throw $e;
        }
    }
}
