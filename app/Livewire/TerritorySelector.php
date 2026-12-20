<?php

namespace App\Livewire;

use App\Models\Territory;
use Livewire\Component;

class TerritorySelector extends Component
{
    public $name = 'territory_id';
    public $selected = null;
    public $search = '';
    public $required = false;

    public function mount($name = 'territory_id', $selected = null, $required = false)
    {
        $this->name = $name;
        $this->selected = $selected ?: null;
        $this->required = (bool) $required;
    }

    public function clearTerritory()
    {
        $this->selected = null;
    }

    public function render()
    {
        $query = Territory::with('parent')->orderBy('parent_id')->orderBy('kind')->orderBy('name');
        if (trim($this->search) !== '') {
            $query->where('name', 'like', '%' . trim($this->search) . '%');
        }
        $territories = $query->get();
        $selectedTerritory = $this->selected ? Territory::with('parent')->find($this->selected) : null;
        if ($selectedTerritory && !$territories->contains('id', $selectedTerritory->id)) {
            $territories->prepend($selectedTerritory);
        }

        return view('livewire.territory-selector', [
            'territories' => $territories,
            'selectedTerritory' => $selectedTerritory,
        ]);
    }
}
