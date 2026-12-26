<?php

namespace App\Services\Geo;

use App\Models\Territory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class WorldCountriesImporter
{
    public const STATUS_CACHE_KEY = 'territories.import.countries.status';
    private const DATASET_URL = 'https://raw.githubusercontent.com/nvkelso/natural-earth-vector/master/geojson/ne_50m_admin_0_countries.geojson';
    private const SOURCE_URL = 'https://www.naturalearthdata.com/';
    private const LICENSE = 'Public domain (Natural Earth)';

    public function import(?callable $onProgress = null): array
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(0);

        $counts = [
            'countries' => 0,
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
            'duplicates' => 0,
        ];

        if ($onProgress) $onProgress('Descargando países de Natural Earth...');
        $path = $this->downloadDataset();
        $data = json_decode(file_get_contents($path), true);
        if (!is_array($data) || !isset($data['features']) || !is_array($data['features'])) {
            throw new \RuntimeException('GeoJSON inválido de Natural Earth');
        }

        $candidates = [];
        foreach ($data['features'] as $feature) {
            $props = $feature['properties'] ?? [];
            $code = strtoupper(trim((string) ($props['ISO_A2_EH'] ?? '')));
            if (!preg_match('/^[A-Z]{2}$/', $code)) {
                $code = strtoupper(trim((string) ($props['ISO_A2'] ?? '')));
            }
            if (!preg_match('/^[A-Z]{2}$/', $code)) {
                $counts['skipped']++;
                continue;
            }

            $geometry = $feature['geometry'] ?? null;
            if (!is_array($geometry) || !in_array($geometry['type'] ?? null, ['Polygon', 'MultiPolygon'], true)
                || empty($geometry['coordinates']) || !is_array($geometry['coordinates'])) {
                $counts['skipped']++;
                continue;
            }

            $name = trim((string) ($props['NAME_ES'] ?? ''));
            if ($name === '') $name = trim((string) ($props['NAME'] ?? ''));
            if ($name === '') $name = $code;

            $type = (string) ($props['TYPE'] ?? '');
            $priority = in_array($type, ['Sovereign country', 'Country'], true) ? 0 : (str_contains($type, 'Dependency') ? 1 : 2);

            $candidates[] = [
                'code' => $code,
                'name' => $name,
                'geometry' => $geometry,
                'priority' => $priority,
                'population' => (int) ($props['POP_EST'] ?? 0),
            ];
        }

        usort($candidates, function (array $a, array $b) {
            return [$a['priority'], -$a['population'], $a['name']]
                <=> [$b['priority'], -$b['population'], $b['name']];
        });

        $existingByCode = Territory::where('kind', 'country')
            ->whereNotNull('country_code')
            ->pluck('id', 'country_code')
            ->all();

        $seen = [];
        $total = count($candidates);
        $processed = 0;
        foreach ($candidates as $candidate) {
            $code = $candidate['code'];
            $slug = strtolower($code);
            $processed++;
            if ($onProgress && ($processed % 25 === 0 || $processed === $total)) {
                $onProgress("Países procesados: $processed/$total");
            }

            if (isset($seen[$code])) {
                $counts['duplicates']++;
                continue;
            }
            $seen[$code] = true;

            if (isset($existingByCode[$code]) || Territory::where('slug', $slug)->exists()) {
                $counts['skipped']++;
                continue;
            }

            try {
                $territory = new Territory();
                $territory->fill([
                    'slug' => $slug,
                    'name' => $candidate['name'],
                    'kind' => 'country',
                    'parent_id' => null,
                    'country_code' => $code,
                    'geometry' => $candidate['geometry'],
                    'bbox' => Territory::bboxFromGeometry($candidate['geometry']),
                    'location_source' => 'Natural Earth 1:50m',
                    'source_url' => self::SOURCE_URL,
                    'license' => self::LICENSE,
                    'attribution' => 'Natural Earth',
                    'visibility' => 'public',
                ]);
                $territory->save();
                $existingByCode[$code] = $territory->id;
                $counts['countries']++;
                $counts['created']++;
            } catch (\Throwable $e) {
                Log::warning('WorldCountriesImporter: no se pudo importar ' . $code . ': ' . $e->getMessage());
                $counts['skipped']++;
            }
        }

        if ($onProgress) $onProgress('Importación de países completada');
        return $counts;
    }

    private function downloadDataset(): string
    {
        $dir = storage_path('app/territories/naturalearth');
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException('No se puede crear el directorio de caché: ' . $dir);
        }
        $path = $dir . '/ne_50m_admin_0_countries.geojson';
        if (is_file($path) && filesize($path) > 100000) {
            return $path;
        }

        $tmp = $path . '.part';
        @unlink($tmp);
        $response = Http::withOptions([
            'sink' => $tmp,
            'timeout' => 180,
            'connect_timeout' => 30,
        ])->get(self::DATASET_URL);
        if ($response->failed() || !is_file($tmp) || filesize($tmp) < 100000) {
            @unlink($tmp);
            throw new \RuntimeException('No se pudo descargar Natural Earth (HTTP ' . $response->status() . ')');
        }
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new \RuntimeException('No se pudo guardar ' . $path);
        }
        return $path;
    }
}
