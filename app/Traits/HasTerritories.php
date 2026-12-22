<?php

namespace App\Traits;

use App\Models\Territory;

trait HasTerritories
{
    public function territories()
    {
        return $this->morphToMany(
            Territory::class,
            'subject',
            'territory_subjects',
            'subject_id',
            'territory_id'
        )->withPivot(['relation', 'is_primary', 'source'])
         ->withTimestamps();
    }

    public function primaryTerritory(): ?Territory
    {
        return $this->territories()
            ->orderByDesc('territory_subjects.is_primary')
            ->first();
    }

    public function syncTerritories($ids, string $relation = 'coverage', $primaryId = null, string $source = 'selected'): void
    {
        $ids = array_values(array_filter((array) $ids));
        if (empty($ids)) {
            $this->territories()->sync([]);
            return;
        }
        if ($primaryId === null || !in_array($primaryId, $ids)) {
            $primaryId = $ids[0];
        }
        $sync = [];
        foreach ($ids as $id) {
            $sync[$id] = [
                'relation' => $relation,
                'is_primary' => ((string) $id === (string) $primaryId),
                'source' => $source,
            ];
        }
        $this->territories()->sync($sync);
    }

    public function syncTerritoriesFromPoint(float $lat, float $lng, array $selectedIds = [], string $relation = 'coverage'): void
    {
        $selectedIds = array_values(array_filter($selectedIds));
        $matchingIds = Territory::forPoint($lat, $lng)->pluck('id')->all();
        $ids = array_values(array_unique(array_merge($selectedIds, $matchingIds)));
        $primaryId = $selectedIds[0] ?? ($matchingIds[0] ?? null);
        $source = empty($matchingIds) ? 'selected' : 'geometry';
        $this->syncTerritories($ids, $relation, $primaryId, $source);
    }
}
