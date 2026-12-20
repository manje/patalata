<?php

namespace App\Console\Commands;

use App\Services\TerritoryImporter;
use Illuminate\Console\Command;

class ImportWorldTerritories extends Command
{
    protected $signature = 'territories:import-world {--spain : Importar tambien el paquete detallado de Espana}';
    protected $description = 'Importa el paquete mundial de paises, regiones y ciudades de mas de 500.000 habitantes';

    public function handle(TerritoryImporter $importer): int
    {
        $counts = $importer->importWorld();
        $this->info(sprintf(
            'Paquete mundial importado: %d paises, %d regiones y %d ciudades nuevos.',
            $counts['countries'], $counts['regions'], $counts['cities']
        ));
        if ($this->option('spain')) {
            $s = $importer->importSpain();
            $this->info(sprintf(
                'Paquete de Espana importado: %d paises, %d comunidades, %d provincias y %d municipios nuevos.',
                $s['countries'], $s['communities'], $s['provinces'], $s['municipalities']
            ));
        }
        return self::SUCCESS;
    }
}
