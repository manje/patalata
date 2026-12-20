<?php

namespace App\Livewire\Profile;

use Livewire\Component;
use App\Models\Territory;

class Categories extends Component
{
    public $territory_id;
    public $locale;
    public $categories = [];
    public $territories = [];

    protected $listeners = [
        'changeCategory' => 'changeCategory',
        'territorySelected' => 'territorySelected',
    ];

    public function territorySelected($territory_id)
    {
        $this->territory_id = $territory_id ?: null;
    }

    public function changeCategory($category_id, $value = "mal")
    {
        if ($value)
            $this->categories[] = $category_id;
        else
            $this->categories = array_values(array_diff($this->categories, [$category_id]));
    }

    public function mount()
    {
        $this->territory_id = auth()->user()->primaryTerritory()?->id;
        $this->locale = auth()->user()->locale ?: config('app.locale');
        $this->territories = Territory::with('parent')->orderBy('parent_id')->orderBy('name')->get();
        $this->categories = auth()->user()->categories->pluck('id')->toArray();
    }

    public function updateMunAndInt()
    {
        $user = auth()->user();
        $user->categories()->sync($this->categories);
        $user->syncTerritories($this->territory_id ? [$this->territory_id] : [], 'home', $this->territory_id);
        $user->locale = $this->locale ?: config('app.locale');
        $user->save();
        app()->setLocale($user->locale);
        $this->dispatch('saved');
        $this->dispatch('refresh-navigation-menu');
    }

    public function render()
    {
        return view('livewire.profile.categories');
    }
}
