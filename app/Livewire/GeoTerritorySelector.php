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
        $this->country_id = null;
        $this->community_id = null;
        $this->province_id = null;
        $this->municipality_id = null;
        $this->custom_territory_id = null;
        if (!$selected) return;
        $territory = Territory::with(['parent.parent.parent'])->find($selected);
        if (!$territory) return;

        if ($territory->kind === 'country') {
            $this->country_id = $territory->id;
        } elseif (in_array($territory->kind, ['autonomous_community', 'autonomous_city', 'region'], true)) {
            $this->community_id = $territory->id;
            $this->country_id = $territory->parent_id;
        } elseif ($territory->kind === 'province') {
            $this->province_id = $territory->id;
            $this->community_id = $territory->parent_id;
            $this->country_id = $territory->parent?->parent_id;
        } elseif ($territory->kind === 'city') {
            $parent = $territory->parent;
            if ($parent && $parent->kind === 'region') {
                $this->community_id = $parent->id;
                $this->country_id = $parent->parent_id;
            } else {
                $this->country_id = $territory->parent_id;
            }
            $this->province_id = $territory->id;
        } elseif ($territory->kind === 'municipality') {
            $this->municipality_id = $territory->id;
            $this->province_id = $territory->parent_id;
            $this->community_id = $territory->parent?->parent_id;
            $this->country_id = $territory->parent?->parent?->parent_id;
        } else {
            $this->custom_territory_id = $territory->id;
        }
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
        $this->country_id = null;
        $this->community_id = null;
        $this->province_id = null;
        $this->municipality_id = null;
        $this->custom_territory_id = null;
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
            ? Territory::whereIn('kind', ['autonomous_community', 'autonomous_city', 'region'])
                ->where('parent_id', $this->country_id)->orderBy('name')->get()
            : collect();
        $secondParentId = $this->community_id ?: $this->country_id;
        $provinces = $secondParentId
            ? Territory::where('parent_id', $secondParentId)
                ->whereIn('kind', ['province', 'city'])
                ->orderByDesc('population')->orderBy('name')->get()
            : collect();
        $municipalities = $this->province_id
            ? Territory::where('parent_id', $this->province_id)->where('kind', 'municipality')->orderBy('name')->get()
            : collect();
        $custom = $this->custom_territory_id ? Territory::find($this->custom_territory_id) : null;

        $communityLabel = $communities->contains('kind', 'region') ? 'Región' : 'Comunidad autónoma';
        $provinceLabel = $provinces->contains('kind', 'city') ? 'Ciudad (opcional)' : 'Provincia (opcional)';

        return view('livewire.geo-territory-selector', [
            'countries' => $countries,
            'communities' => $communities,
            'provinces' => $provinces,
            'municipalities' => $municipalities,
            'custom' => $custom,
            'selectedId' => $this->selectedTerritoryId(),
            'communityLabel' => $communityLabel,
            'provinceLabel' => $provinceLabel,
        ]);
    }
}
