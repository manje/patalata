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

    public function syncTerritories($ids, string $relation = 'coverage', $primaryId = null): void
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
                'source' => 'selected',
            ];
        }
        $this->territories()->sync($sync);
    }
}
