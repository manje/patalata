<?php

namespace Database\Seeders;

use App\Models\Municipio;
use App\Models\Territory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TerritorySeeder extends Seeder
{
    public function run(): void
    {
        $communities = [
            'andalucia' => ['Andalucía', ['04','11','14','18','21','23','29','41']],
            'aragon' => ['Aragón', ['22','44','50']],
            'asturias' => ['Principado de Asturias', ['33']],
            'baleares' => ['Illes Balears', ['07']],
            'canarias' => ['Canarias', ['35','38']],
            'cantabria' => ['Cantabria', ['39']],
            'castilla_leon' => ['Castilla y León', ['05','09','24','34','37','40','42','47','49']],
            'castilla_la_mancha' => ['Castilla-La Mancha', ['02','13','16','19','45']],
            'cataluna' => ['Cataluña', ['08','17','25','43']],
            'comunidad_valenciana' => ['Comunitat Valenciana', ['03','12','46']],
            'extremadura' => ['Extremadura', ['06','10']],
            'galicia' => ['Galicia', ['15','27','32','36']],
            'madrid' => ['Comunidad de Madrid', ['28']],
            'murcia' => ['Región de Murcia', ['30']],
            'navarra' => ['Comunidad Foral de Navarra', ['31']],
            'pais_vasco' => ['País Vasco', ['01','20','48']],
            'la_rioja' => ['La Rioja', ['26']],
            'ceuta' => ['Ceuta', ['51'], 'autonomous_city'],
            'melilla' => ['Melilla', ['52'], 'autonomous_city'],
        ];

        $communityModels = [];
        $provinceToCommunity = [];
        foreach ($communities as $key => $data) {
            $name = $data[0];
            $codes = $data[1];
            $kind = $data[2] ?? 'autonomous_community';
            $community = Territory::firstOrCreate(
                ['slug' => 'es-ccaa-' . $key],
                [
                    'name' => $name,
                    'kind' => $kind,
                    'country_code' => 'ES',
                ]
            );
            $communityModels[$key] = $community;
            foreach ($codes as $code) {
                $provinceToCommunity[$code] = $community;
            }
        }

        $provinces = [];
        foreach (Municipio::getProvincias() as $code => $name) {
            $slug = 'es-prov-' . $code;
            $community = $provinceToCommunity[$code] ?? null;
            $province = Territory::firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'kind' => 'province',
                    'parent_id' => $community?->id,
                    'external_code' => $code,
                    'country_code' => 'ES',
                ]
            );
            if ($community && $province->parent_id !== $community->id) {
                $province->parent_id = $community->id;
                $province->save();
            }
            $provinces[$code] = $province;
        }

        if (Schema::hasTable('municipios')) {
            foreach (DB::table('municipios')->orderBy('cpro')->orderBy('cmun')->get() as $row) {
                $parent = $provinces[$row->cpro] ?? null;
                $municipality = Territory::firstOrCreate(
                    ['slug' => 'es-mun-' . $row->cpro . $row->cmun],
                    [
                        'name' => $row->nombre,
                        'kind' => 'municipality',
                        'parent_id' => $parent?->id,
                        'external_code' => $row->cpro . $row->cmun,
                        'country_code' => 'ES',
                    ]
                );
                if ($parent && $municipality->parent_id !== $parent->id) {
                    $municipality->parent_id = $parent->id;
                    $municipality->save();
                }
            }
        }
    }
}
