<?php

namespace App\Livewire;

use App\Models\Territory;
use Livewire\Component;

class GeoTerritorySelector extends Component
{
    public $name = 'territory_id';
    public $required = false;
    public $community_id = null;
    public $province_id = null;
    public $municipality_id = null;
    public $custom_territory_id = null;

    public function mount($name = 'territory_id', $selected = null, $required = false)
    {
        $this->name = $name;
        $this->required = (bool) $required;
        $this->loadSelection($selected);
    }

    private function loadSelection($selected): void
    {
        $this->community_id = null;
        $this->province_id = null;
        $this->municipality_id = null;
        $this->custom_territory_id = null;
        if (!$selected) return;
        $territory = Territory::with('parent.parent')->find($selected);
        if (!$territory) return;
        if (in_array($territory->kind, ['autonomous_community', 'autonomous_city'], true)) {
            $this->community_id = $territory->id;
        } elseif ($territory->kind === 'province') {
            $this->province_id = $territory->id;
            $this->community_id = $territory->parent_id;
        } elseif ($territory->kind === 'municipality') {
            $this->municipality_id = $territory->id;
            $this->province_id = $territory->parent_id;
            $this->community_id = $territory->parent?->parent_id;
        } else {
            $this->custom_territory_id = $territory->id;
        }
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
        $this->community_id = null;
        $this->province_id = null;
        $this->municipality_id = null;
        $this->custom_territory_id = null;
        $this->dispatchSelection();
    }

    public function selectedTerritoryId()
    {
        return $this->municipality_id ?: ($this->province_id ?: ($this->community_id ?: $this->custom_territory_id));
    }

    private function dispatchSelection(): void
    {
        $this->dispatch('territorySelected', $this->selectedTerritoryId());
    }

    public function render()
    {
        $communities = Territory::whereIn('kind', ['autonomous_community', 'autonomous_city'])
            ->whereNull('parent_id')
            ->orderBy('name')
            ->get();
        $provinces = $this->community_id
            ? Territory::where('parent_id', $this->community_id)->where('kind', 'province')->orderBy('name')->get()
            : collect();
        $municipalities = $this->province_id
            ? Territory::where('parent_id', $this->province_id)->orderBy('name')->get()
            : collect();
        $custom = $this->custom_territory_id ? Territory::find($this->custom_territory_id) : null;

        return view('livewire.geo-territory-selector', [
            'communities' => $communities,
            'provinces' => $provinces,
            'municipalities' => $municipalities,
            'custom' => $custom,
            'selectedId' => $this->selectedTerritoryId(),
        ]);
    }
}
