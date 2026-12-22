<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Territory extends Model
{
    use HasFactory;

    protected $fillable = [
        'slug', 'name', 'kind', 'parent_id', 'country_code',
        'geometry', 'centroid_lat', 'centroid_lng', 'bbox', 'radius_km',
        'uri', 'origin_domain', 'visibility', 'created_by', 'population',
        'geoname_id', 'location_source', 'source_url', 'license', 'attribution',
    ];

    protected $casts = [
        'geometry' => 'array',
        'bbox' => 'array',
        'centroid_lat' => 'float',
        'centroid_lng' => 'float',
        'population' => 'integer',
        'geoname_id' => 'integer',
        'radius_km' => 'integer',
    ];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($territory) {
            if (!$territory->slug) {
                $base = \Illuminate\Support\Str::slug($territory->name ?: 'territorio');
                $slug = $base;
                $i = 2;
                while (static::where('slug', $slug)->exists()) {
                    $slug = $base . '-' . $i++;
                }
                $territory->slug = $slug;
            }
            if (!$territory->origin_domain) {
                $host = parse_url(config('app.url'), PHP_URL_HOST);
                $territory->origin_domain = $host ?: null;
            }
            if (!$territory->isLocated()) {
                throw new \InvalidArgumentException('Un territorio debe tener un polígono o un círculo (punto y radio).');
            }
            if ($territory->hasPolygon()) {
                $territory->bbox = static::bboxFromGeometry($territory->geometry);
            }
        });
    }

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function getUriAttribute($value): string
    {
        if ($value) return $value;
        return rtrim(config('app.url'), '/') . '/territories/' . $this->slug;
    }

    public function getFullNameAttribute(): string
    {
        if ($this->parent) {
            return $this->parent->name . ' / ' . $this->name;
        }
        return $this->name;
    }

    public function getActivity(): array
    {
        $activity = [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => $this->uri,
            'type' => 'Place',
            'name' => $this->name,
            'url' => $this->uri,
            'kind' => $this->kind,
            'attributedTo' => rtrim(config('app.url'), '/'),
        ];
        if ($this->parent) $activity['parent'] = $this->parent->uri;
        if ($this->geoname_id) $activity['geonameId'] = $this->geoname_id;
        if ($this->country_code) $activity['addressCountry'] = $this->country_code;
        if ($this->geometry) $activity['geometry'] = $this->geometry;
        if ($this->bbox) $activity['bbox'] = $this->bbox;
        if ($this->location_source) $activity['locationSource'] = $this->location_source;
        if ($this->source_url) $activity['sourceUrl'] = $this->source_url;
        if ($this->license) $activity['license'] = $this->license;
        if ($this->attribution) $activity['attribution'] = $this->attribution;
        if ($this->radius_km && $this->centroid_lat !== null && $this->centroid_lng !== null) {
            $activity['latitude'] = $this->centroid_lat;
            $activity['longitude'] = $this->centroid_lng;
            $activity['radius'] = $this->radius_km * 1000;
        }
        return $activity;
    }

    public function hasPolygon(): bool
    {
        $geometry = $this->geometry;
        if (is_string($geometry)) $geometry = json_decode($geometry, true);
        return is_array($geometry)
            && in_array($geometry['type'] ?? null, ['Polygon', 'MultiPolygon'], true)
            && !empty($geometry['coordinates']);
    }

    public function hasCircle(): bool
    {
        return $this->centroid_lat !== null
            && $this->centroid_lng !== null
            && (float) $this->radius_km > 0;
    }

    public function isLocated(): bool
    {
        return $this->hasPolygon() || $this->hasCircle();
    }

    public function locationType(): string
    {
        if ($this->hasPolygon()) return 'polygon';
        if ($this->hasCircle()) return 'circle';
        return 'none';
    }

    public function locationTypeLabel(): string
    {
        return match ($this->locationType()) {
            'polygon' => 'Polígono',
            'circle' => 'Círculo',
            default => 'Sin ubicación',
        };
    }

    public function scopeLocated($query)
    {
        return $query->where(function ($q) {
            $q->whereNotNull('geometry')
              ->orWhere(function ($q2) {
                  $q2->whereNotNull('centroid_lat')
                     ->whereNotNull('centroid_lng')
                     ->where('radius_km', '>', 0);
              });
        });
    }

    public static function bboxFromGeometry(?array $geometry): ?array
    {
        if (!$geometry || !in_array($geometry['type'] ?? null, ['Polygon', 'MultiPolygon'], true)) {
            return null;
        }
        $minLng = $minLat = INF;
        $maxLng = $maxLat = -INF;
        $walk = function ($item) use (&$walk, &$minLng, &$minLat, &$maxLng, &$maxLat) {
            if (!is_array($item)) return;
            if (count($item) >= 2 && is_numeric($item[0]) && is_numeric($item[1])) {
                $lng = (float) $item[0];
                $lat = (float) $item[1];
                $minLng = min($minLng, $lng);
                $maxLng = max($maxLng, $lng);
                $minLat = min($minLat, $lat);
                $maxLat = max($maxLat, $lat);
                return;
            }
            foreach ($item as $child) {
                $walk($child);
            }
        };
        $walk($geometry['coordinates'] ?? []);
        if (!is_finite($minLng) || !is_finite($minLat)) return null;
        return [$minLng, $minLat, $maxLng, $maxLat];
    }

    public function containsPoint(float $lat, float $lng): bool
    {
        $geometry = $this->geometry;
        if (is_string($geometry)) $geometry = json_decode($geometry, true);
        if (is_array($geometry)) {
            $type = $geometry['type'] ?? null;
            $coords = $geometry['coordinates'] ?? null;
            if ($type === 'Polygon' && is_array($coords)) {
                return $this->pointInPolygon($lat, $lng, $coords[0] ?? []);
            }
            if ($type === 'MultiPolygon' && is_array($coords)) {
                foreach ($coords as $polygon) {
                    if ($this->pointInPolygon($lat, $lng, $polygon[0] ?? [])) return true;
                }
                return false;
            }
        }
        if ($this->centroid_lat !== null && $this->centroid_lng !== null && $this->radius_km) {
            return $this->haversineKm($lat, $lng, (float)$this->centroid_lat, (float)$this->centroid_lng) <= $this->radius_km;
        }
        if (is_array($this->bbox) && count($this->bbox) === 4) {
            [$minLng, $minLat, $maxLng, $maxLat] = $this->bbox;
            return $lng >= $minLng && $lng <= $maxLng && $lat >= $minLat && $lat <= $maxLat;
        }
        return false;
    }

    private function pointInPolygon(float $lat, float $lng, array $ring): bool
    {
        if (count($ring) < 3) return false;
        $inside = false;
        $count = count($ring);
        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            $xi = (float)($ring[$i][0] ?? 0);
            $yi = (float)($ring[$i][1] ?? 0);
            $xj = (float)($ring[$j][0] ?? 0);
            $yj = (float)($ring[$j][1] ?? 0);
            if ((($yi > $lat) !== ($yj > $lat))
                && ($lng < ($xj - $xi) * ($lat - $yi) / (($yj - $yi) ?: 1e-12) + $xi)) {
                $inside = !$inside;
            }
        }
        return $inside;
    }

    private function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earth = 6371;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        return $earth * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    public static function forPoint(float $lat, float $lng)
    {
        return static::located()->get()->filter(fn ($t) => $t->containsPoint($lat, $lng))->values();
    }

    public function descendantIds(): array
    {
        $ids = [$this->id];
        foreach ($this->children as $child) {
            $ids = array_merge($ids, $child->descendantIds());
        }
        return array_values(array_unique($ids));
    }
}
