<?php

namespace Database\Seeders;

use App\Services\TerritoryImporter;
use Illuminate\Database\Seeder;

class TerritorySeeder extends Seeder
{
    public function run(): void
    {
        app(TerritoryImporter::class)->importSpain();
    }
}
