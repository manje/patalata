<?php

namespace App\Services;

use App\Models\Territory;
use Illuminate\Support\Facades\DB;

class TerritoryImporter
{
    public function importSpain(): array
    {
        $path = database_path('data/spain_territories.json');
        if (!is_file($path)) {
            throw new \RuntimeException('No se encuentra el paquete de territorios: ' . $path);
        }
        $data = json_decode(file_get_contents($path), true);
        if (!is_array($data)) {
            throw new \RuntimeException('El paquete de territorios no es JSON válido');
        }

        $counts = ['countries' => 0, 'communities' => 0, 'provinces' => 0, 'municipalities' => 0];

        DB::transaction(function () use ($data, &$counts) {
            $countryData = $data['country'];
            $country = Territory::firstOrCreate(
                ['slug' => $countryData['slug']],
                [
                    'name' => $countryData['name'],
                    'kind' => 'country',
                    'external_code' => $countryData['external_code'] ?? 'ES',
                    'country_code' => $countryData['country_code'] ?? 'ES',
                ]
            );
            if ($country->country_code !== ($countryData['country_code'] ?? 'ES')) {
                $country->country_code = $countryData['country_code'] ?? 'ES';
                $country->save();
            }
            if ($country->wasRecentlyCreated) $counts['countries']++;

            $communities = [];
            foreach (($data['communities'] ?? []) as $row) {
                $community = Territory::firstOrCreate(
                    ['slug' => $row['slug']],
                    [
                        'name' => $row['name'],
                        'kind' => $row['kind'] ?? 'autonomous_community',
                        'country_code' => $row['country_code'] ?? 'ES',
                        'external_code' => $row['external_code'] ?? null,
                        'parent_id' => $country->id,
                    ]
                );
                if ($community->parent_id !== $country->id) {
                    $community->parent_id = $country->id;
                    $community->save();
                }
                if ($community->wasRecentlyCreated) $counts['communities']++;
                $communities[$row['slug']] = $community;
            }

            $provinces = [];
            foreach (($data['provinces'] ?? []) as $row) {
                $parent = $communities[$row['parent_slug'] ?? ''] ?? $country;
                $province = Territory::firstOrCreate(
                    ['slug' => $row['slug']],
                    [
                        'name' => $row['name'],
                        'kind' => 'province',
                        'country_code' => $row['country_code'] ?? 'ES',
                        'external_code' => $row['external_code'] ?? null,
                        'parent_id' => $parent->id,
                    ]
                );
                if ($province->parent_id !== $parent->id) {
                    $province->parent_id = $parent->id;
                    $province->save();
                }
                if ($province->wasRecentlyCreated) $counts['provinces']++;
                $provinces[$row['slug']] = $province;
            }

            foreach (($data['municipalities'] ?? []) as $row) {
                $parent = $provinces[$row['parent_slug'] ?? ''] ?? null;
                $municipality = Territory::firstOrCreate(
                    ['slug' => $row['slug']],
                    [
                        'name' => $row['name'],
                        'kind' => 'municipality',
                        'country_code' => $row['country_code'] ?? 'ES',
                        'external_code' => $row['external_code'] ?? null,
                        'parent_id' => $parent?->id,
                    ]
                );
                if ($parent && $municipality->parent_id !== $parent->id) {
                    $municipality->parent_id = $parent->id;
                    $municipality->save();
                }
                if ($municipality->wasRecentlyCreated) $counts['municipalities']++;
            }
        });

        return $counts;
    }
}
