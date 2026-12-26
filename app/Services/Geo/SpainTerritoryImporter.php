<?php

namespace App\Services\Geo;

use App\Models\Territory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SpainTerritoryImporter
{
    public const STATUS_CACHE_KEY = 'territories.import.spain.status';
    private const BASE_URL = 'https://www.geoboundaries.org/api/current/gbOpen/ESP/';
    private const LEVELS = ['ADM0', 'ADM1', 'ADM2', 'ADM3'];

    public function import(?callable $onProgress = null): array
    {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(0);

        $levels = [];
        foreach (self::LEVELS as $level) {
            if ($onProgress) $onProgress("Descargando $level...");
            $levels[$level] = $this->loadLevel($level);
        }

        $counts = [
            'countries' => 0,
            'regions' => 0,
            'subregions' => 0,
            'cities' => 0,
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
        ];

        $usedSlugs = [];
        $countryFeature = $levels['ADM0']['features'][0] ?? null;
        if (!$countryFeature) {
            throw new \RuntimeException('GeoBoundaries ADM0 de España no contiene features');
        }
        $countryGeometry = $this->validGeometry($countryFeature['geometry'] ?? null);
        if (!$countryGeometry) {
            throw new \RuntimeException('La geometría ADM0 de España no es válida');
        }
        if ($onProgress) $onProgress('Importando España (ADM0)...');
        $country = $this->upsertTerritory(
            'es',
            'España',
            'country',
            null,
            $countryGeometry,
            $levels['ADM0']['meta'],
            $counts
        );
        $counts['countries']++;

        $regions = [];
        if ($onProgress) $onProgress('Importando comunidades autónomas (ADM1)...');
        $regionSlugs = [];
        foreach ($levels['ADM1']['features'] as $index => $feature) {
            $name = trim((string) ($feature['properties']['shapeName'] ?? ''));
            if ($name === '') $name = 'Región ' . ($index + 1);
            $geometry = $this->validGeometry($feature['geometry'] ?? null);
            if (!$geometry) { $counts['skipped']++; continue; }
            $slug = $this->uniqueSlug('es-region-' . Str::slug($name), $usedSlugs);
            $territory = $this->upsertTerritory(
                $slug,
                $name,
                'region',
                $country->id,
                $geometry,
                $levels['ADM1']['meta'],
                $counts
            );
            $counts['regions']++;
            $regions[] = [
                'id' => $territory->id,
                'name' => $name,
                'geometry' => $geometry,
                'bbox' => Territory::bboxFromGeometry($geometry),
            ];
        }

        $subregions = [];
        if ($onProgress) $onProgress('Importando provincias (ADM2)...');
        $provinceSlugs = [];
        foreach ($levels['ADM2']['features'] as $index => $feature) {
            $name = trim((string) ($feature['properties']['shapeName'] ?? ''));
            if ($name === '') $name = 'Provincia ' . ($index + 1);
            $geometry = $this->validGeometry($feature['geometry'] ?? null);
            if (!$geometry) { $counts['skipped']++; continue; }
            $parentId = $this->findParentId($geometry, $regions);
            $slug = $this->uniqueSlug('es-subregion-' . Str::slug($name), $usedSlugs);
            $territory = $this->upsertTerritory(
                $slug,
                $name,
                'region',
                $parentId,
                $geometry,
                $levels['ADM2']['meta'],
                $counts
            );
            $counts['subregions']++;
            $provinceSlugs[$territory->id] = $slug;
            $subregions[] = [
                'id' => $territory->id,
                'name' => $name,
                'geometry' => $geometry,
                'bbox' => Territory::bboxFromGeometry($geometry),
            ];
        }

        if ($onProgress) $onProgress('Importando municipios (ADM3)...');
        $totalCities = count($levels['ADM3']['features']);
        $processed = 0;
        foreach ($levels['ADM3']['features'] as $index => $feature) {
            $name = trim((string) ($feature['properties']['shapeName'] ?? ''));
            if ($name === '') $name = 'Municipio ' . ($index + 1);
            $geometry = $this->validGeometry($feature['geometry'] ?? null);
            if (!$geometry) { $counts['skipped']++; continue; }
            $parentId = $this->findParentId($geometry, $subregions);
            $parentName = '';
            if ($parentId) {
                foreach ($subregions as $subregion) {
                    if ($subregion['id'] === $parentId) { $parentName = $subregion['name']; break; }
                }
            }
            $baseSlug = 'es-city-' . Str::slug($parentName ?: 'espana') . '-' . Str::slug($name);
            $slug = $this->uniqueSlug($baseSlug, $usedSlugs);
            $this->upsertTerritory(
                $slug,
                $name,
                'city',
                $parentId,
                $geometry,
                $levels['ADM3']['meta'],
                $counts
            );
            $counts['cities']++;
            $processed++;
            if ($onProgress && ($processed % 500 === 0 || $processed === $totalCities)) {
                $onProgress("Municipios importados: $processed/$totalCities");
            }
        }

        if ($onProgress) $onProgress('Importación de España completada');
        return $counts;
    }

    private function loadLevel(string $level): array
    {
        $dir = storage_path('app/territories/geoboundaries/esp');
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException('No se puede crear el directorio de caché: ' . $dir);
        }
        $geoPath = $dir . '/' . $level . '.geojson';
        $metaPath = $dir . '/' . $level . '.meta.json';

        $meta = null;
        try {
            $meta = $this->fetchJson(self::BASE_URL . $level);
        } catch (\Throwable $e) {
            if (is_file($metaPath)) {
                $meta = json_decode(file_get_contents($metaPath), true);
            } else {
                throw $e;
            }
        }
        if (!is_array($meta)) {
            throw new \RuntimeException('Metadatos inválidos para ' . $level);
        }

        $url = $meta['simplifiedGeometryGeoJSON'] ?? $meta['gjDownloadURL'] ?? null;
        if (!$url) {
            throw new \RuntimeException('GeoBoundaries no ha devuelto URL para ' . $level);
        }

        $cachedMeta = is_file($metaPath) ? json_decode(file_get_contents($metaPath), true) : null;
        $cacheValid = is_array($cachedMeta)
            && ($cachedMeta['boundaryID'] ?? null) === ($meta['boundaryID'] ?? null)
            && is_file($geoPath)
            && filesize($geoPath) > 1000;

        if (!$cacheValid) {
            $this->downloadFile($url, $geoPath);
            file_put_contents($metaPath, json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            $meta = $meta;
        } else {
            $meta = $cachedMeta;
        }

        $data = json_decode(file_get_contents($geoPath), true);
        if (!is_array($data) || !isset($data['features']) || !is_array($data['features'])) {
            throw new \RuntimeException('GeoJSON inválido para ' . $level);
        }
        return ['features' => $data['features'], 'meta' => $meta];
    }

    private function fetchJson(string $url): array
    {
        $response = Http::timeout(45)->acceptJson()->get($url);
        if ($response->failed()) {
            throw new \RuntimeException('Error HTTP ' . $response->status() . ' al consultar ' . $url);
        }
        $data = $response->json();
        if (!is_array($data)) {
            throw new \RuntimeException('Respuesta JSON inválida de ' . $url);
        }
        return $data;
    }

    private function downloadFile(string $url, string $destination): void
    {
        $tmp = $destination . '.part';
        @unlink($tmp);
        $response = Http::withOptions([
            'sink' => $tmp,
            'timeout' => 300,
            'connect_timeout' => 30,
        ])->get($url);
        if ($response->failed() || !is_file($tmp) || filesize($tmp) < 1000) {
            @unlink($tmp);
            throw new \RuntimeException('No se pudo descargar ' . $url . ' (HTTP ' . $response->status() . ')');
        }
        if (!@rename($tmp, $destination)) {
            @unlink($tmp);
            throw new \RuntimeException('No se pudo guardar ' . $destination);
        }
    }

    private function validGeometry($geometry): ?array
    {
        if (!is_array($geometry)) return null;
        $type = $geometry['type'] ?? null;
        if (!in_array($type, ['Polygon', 'MultiPolygon'], true)) return null;
        if (empty($geometry['coordinates']) || !is_array($geometry['coordinates'])) return null;
        return ['type' => $type, 'coordinates' => $geometry['coordinates']];
    }

    private function uniqueSlug(string $base, array &$usedSlugs): string
    {
        $base = trim($base, '-') ?: 'territorio';
        $slug = $base;
        $i = 2;
        while (isset($usedSlugs[$slug])) {
            $slug = $base . '-' . $i;
            $i++;
        }
        $usedSlugs[$slug] = true;
        return $slug;
    }

    private function upsertTerritory(
        string $slug,
        string $name,
        string $kind,
        ?int $parentId,
        array $geometry,
        array $meta,
        array &$counts
    ): Territory {
        $bbox = Territory::bboxFromGeometry($geometry);
        $attributes = [
            'name' => $name,
            'kind' => $kind,
            'parent_id' => $parentId,
            'country_code' => 'ES',
            'geometry' => $geometry,
            'bbox' => $bbox,
            'location_source' => 'GeoBoundaries',
            'source_url' => $meta['boundarySourceURL'] ?? null,
            'license' => $meta['boundaryLicense'] ?? null,
            'attribution' => trim('GeoBoundaries' . (!empty($meta['boundarySource']) ? ' · ' . $meta['boundarySource'] : '')),
            'visibility' => 'public',
        ];

        $territory = Territory::firstOrNew(['slug' => $slug]);
        $created = !$territory->exists;
        $territory->fill($attributes);
        $territory->save();
        if ($created) $counts['created']++; else $counts['updated']++;
        return $territory;
    }

    private function findParentId(array $geometry, array $candidates): ?int
    {
        $points = $this->candidatePoints($geometry);
        foreach ($points as $point) {
            [$lat, $lng] = $point;
            foreach ($candidates as $candidate) {
                $bbox = $candidate['bbox'];
                if ($lng < $bbox[0] || $lng > $bbox[2] || $lat < $bbox[1] || $lat > $bbox[3]) continue;
                if ($this->geometryContains($candidate['geometry'], $lat, $lng)) {
                    return $candidate['id'];
                }
            }
        }

        $bestId = null;
        $bestDistance = INF;
        $reference = $points[0] ?? [0, 0];
        foreach ($candidates as $candidate) {
            $bbox = $candidate['bbox'];
            $clat = ($bbox[1] + $bbox[3]) / 2;
            $clng = ($bbox[0] + $bbox[2]) / 2;
            $distance = (($clat - $reference[0]) ** 2) + (($clng - $reference[1]) ** 2);
            if ($distance < $bestDistance) {
                $bestDistance = $distance;
                $bestId = $candidate['id'];
            }
        }
        if ($bestId !== null) {
            Log::warning('SpainTerritoryImporter: asignando padre por proximidad', [
                'parent_id' => $bestId,
            ]);
        }
        return $bestId;
    }

    private function candidatePoints(array $geometry): array
    {
        $points = [];
        $bbox = Territory::bboxFromGeometry($geometry);
        if ($bbox) {
            $points[] = [($bbox[1] + $bbox[3]) / 2, ($bbox[0] + $bbox[2]) / 2];
        }

        $rings = [];
        if (($geometry['type'] ?? '') === 'Polygon') {
            $rings = $geometry['coordinates'] ?? [];
        } elseif (($geometry['type'] ?? '') === 'MultiPolygon') {
            foreach (($geometry['coordinates'] ?? []) as $polygon) {
                foreach ($polygon as $ring) $rings[] = $ring;
            }
        }
        foreach ($rings as $ring) {
            if (!is_array($ring) || empty($ring)) continue;
            $sx = 0; $sy = 0; $n = 0;
            foreach ($ring as $point) {
                if (is_array($point) && isset($point[0], $point[1]) && is_numeric($point[0]) && is_numeric($point[1])) {
                    $sx += (float) $point[0];
                    $sy += (float) $point[1];
                    $n++;
                }
            }
            if ($n > 0) {
                $points[] = [$sy / $n, $sx / $n];
            }
            $first = $ring[0] ?? null;
            if (is_array($first) && isset($first[0], $first[1]) && is_numeric($first[0]) && is_numeric($first[1])) {
                $points[] = [(float) $first[1], (float) $first[0]];
            }
        }
        return $points;
    }

    private function geometryContains(array $geometry, float $lat, float $lng): bool
    {
        if (($geometry['type'] ?? '') === 'Polygon') {
            return $this->pointInRing($lat, $lng, $geometry['coordinates'][0] ?? []);
        }
        if (($geometry['type'] ?? '') === 'MultiPolygon') {
            foreach (($geometry['coordinates'] ?? []) as $polygon) {
                if ($this->pointInRing($lat, $lng, $polygon[0] ?? [])) return true;
            }
        }
        return false;
    }

    private function pointInRing(float $lat, float $lng, array $ring): bool
    {
        $inside = false;
        $count = count($ring);
        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            $xi = (float) ($ring[$i][0] ?? 0);
            $yi = (float) ($ring[$i][1] ?? 0);
            $xj = (float) ($ring[$j][0] ?? 0);
            $yj = (float) ($ring[$j][1] ?? 0);
            if ((($yi > $lat) !== ($yj > $lat))
                && ($lng < ($xj - $xi) * ($lat - $yi) / (($yj - $yi) ?: 1e-12) + $xi)) {
                $inside = !$inside;
            }
        }
        return $inside;
    }
}
