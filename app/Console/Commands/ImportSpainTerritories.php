<?php

namespace App\Console\Commands;

use App\Services\Geo\SpainTerritoryImporter;
use Illuminate\Console\Command;

class ImportSpainTerritories extends Command
{
    protected $signature = 'territories:import-spain';
    protected $description = 'Importa comunidades, provincias y municipios de España desde GeoBoundaries';

    public function handle(SpainTerritoryImporter $importer): int
    {
        $this->info('Importando territorios de España desde GeoBoundaries...');
        try {
            $counts = $importer->import(function (string $message) {
                $this->line($message);
            });
            $this->info(sprintf(
                'Importacion completada: %d pais, %d comunidades, %d provincias, %d municipios; creados %d, actualizados %d, omitidos %d.',
                $counts['countries'] ?? 0,
                $counts['regions'] ?? 0,
                $counts['subregions'] ?? 0,
                $counts['cities'] ?? 0,
                $counts['created'] ?? 0,
                $counts['updated'] ?? 0,
                $counts['skipped'] ?? 0
            ));
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }
    }
}
