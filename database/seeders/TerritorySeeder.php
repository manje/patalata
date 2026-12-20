<?php

namespace Database\Seeders;

use App\Models\Territory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class TerritorySeeder extends Seeder
{
    public function run(): void
    {
        $provinces = [];
        foreach (\App\Models\Municipio::getProvincias() as $code => $name) {
            $slug = 'es-prov-' . $code;
            $province = Territory::firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'kind' => 'province',
                    'external_code' => $code,
                    'country_code' => 'ES',
                ]
            );
            $provinces[$code] = $province;
        }

        if (Schema::hasTable('municipios')) {
            foreach (DB::table('municipios')->orderBy('cpro')->orderBy('cmun')->get() as $row) {
                $parent = $provinces[$row->cpro] ?? null;
                Territory::firstOrCreate(
                    ['slug' => 'es-mun-' . $row->cpro . $row->cmun],
                    [
                        'name' => $row->nombre,
                        'kind' => 'municipality',
                        'parent_id' => $parent?->id,
                        'external_code' => $row->cpro . $row->cmun,
                        'country_code' => 'ES',
                    ]
                );
            }
        }
    }
}
