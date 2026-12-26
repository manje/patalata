<?php

namespace App\Console\Commands;

use App\Services\Geo\WorldCountriesImporter;
use Illuminate\Console\Command;

class ImportWorldCountries extends Command
{
    protected $signature = 'territories:import-countries';
    protected $description = 'Importa los países del mundo desde Natural Earth (evitando duplicados)';

    public function handle(WorldCountriesImporter $importer): int
    {
        $this->info('Importando países desde Natural Earth...');
        try {
            $counts = $importer->import(function (string $message) {
                $this->line($message);
            });
            $this->info(sprintf(
                'Importacion completada: %d paises nuevos, %d omitidos por existir, %d duplicados en el dataset.',
                $counts['created'] ?? 0,
                $counts['skipped'] ?? 0,
                $counts['duplicates'] ?? 0
            ));
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }
    }
}
