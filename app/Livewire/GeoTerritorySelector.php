<?php

namespace App\Livewire;

use App\Models\Territory;
use Livewire\Component;

class GeoTerritorySelector extends Component
{
    public $name = 'territory_id';
    public $required = false;
    public $country_id = null;
    public $community_id = null;
    public $province_id = null;
    public $municipality_id = null;
    public $custom_territory_id = null;

    public function mount($name = 'territory_id', $selected = null, $required = false)
    {
        $this->name = $name;
        $this->required = (bool) $required;
        $this->loadSelection($selected);
        if (!$selected && !$this->country_id) {
            $defaultCode = config('app.default_country');
            if ($defaultCode) {
                $country = Territory::where('kind', 'country')->where('country_code', $defaultCode)->first();
                if ($country) $this->country_id = $country->id;
            }
        }
    }

    private function loadSelection($selected): void
    {
        $this->resetSelection();
        if (!$selected) return;
        $territory = Territory::with('parent')->find($selected);
        if (!$territory) return;

        $chain = [];
        $current = $territory;
        $guard = 0;
        while ($current && $guard++ < 8) {
            array_unshift($chain, $current);
            $current = $current->parent;
        }

        if (count($chain) > 4 || ($chain[0]->kind ?? null) !== 'country') {
            $this->custom_territory_id = $territory->id;
            return;
        }
        if (isset($chain[0])) $this->country_id = $chain[0]->id;
        if (isset($chain[1])) $this->community_id = $chain[1]->id;
        if (isset($chain[2])) $this->province_id = $chain[2]->id;
        if (isset($chain[3])) $this->municipality_id = $chain[3]->id;
    }

    private function resetSelection(): void
    {
        $this->country_id = null;
        $this->community_id = null;
        $this->province_id = null;
        $this->municipality_id = null;
        $this->custom_territory_id = null;
    }

    public function updatedCountryId()
    {
        $this->community_id = null;
        $this->province_id = null;
        $this->municipality_id = null;
        $this->custom_territory_id = null;
        $this->dispatchSelection();
    }

    public function updatedCommunityId()
    {
        $this->province_id = null;
        $this->municipality_id = null;
        $this->custom_territory_id = null;
        $this->dispatchSelection();
    }

    public function updatedProvinceId()
    {
        $this->municipality_id = null;
        $this->custom_territory_id = null;
        $this->dispatchSelection();
    }

    public function updatedMunicipalityId()
    {
        $this->custom_territory_id = null;
        $this->dispatchSelection();
    }

    public function clearTerritory()
    {
        $this->resetSelection();
        $this->dispatchSelection();
    }

    public function selectedTerritoryId()
    {
        return $this->municipality_id
            ?: ($this->province_id
            ?: ($this->community_id
            ?: ($this->country_id ?: $this->custom_territory_id)));
    }

    private function dispatchSelection(): void
    {
        $this->dispatch('territorySelected', $this->selectedTerritoryId());
    }

    public function render()
    {
        $countries = Territory::where('kind', 'country')->orderBy('name')->get();
        $communities = $this->country_id
            ? Territory::where('parent_id', $this->country_id)->orderBy('name')->get()
            : collect();
        $provinces = $this->community_id
            ? Territory::where('parent_id', $this->community_id)->orderBy('name')->get()
            : collect();
        $municipalities = $this->province_id
            ? Territory::where('parent_id', $this->province_id)->orderBy('name')->get()
            : collect();
        $custom = $this->custom_territory_id ? Territory::find($this->custom_territory_id) : null;

        return view('livewire.geo-territory-selector', [
            'countries' => $countries,
            'communities' => $communities,
            'provinces' => $provinces,
            'municipalities' => $municipalities,
            'custom' => $custom,
            'selectedId' => $this->selectedTerritoryId(),
        ]);
    }
}
