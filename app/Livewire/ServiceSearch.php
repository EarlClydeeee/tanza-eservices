<?php

namespace App\Livewire;

use App\Models\Service;
use Livewire\Attributes\Url;
use Livewire\Component;

class ServiceSearch extends Component
{
    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'group')]
    public string $category = '';

    public function clear(): void
    {
        $this->reset();
    }

    public function render()
    {
        $groups = Service::with('office')->search(mb_substr($this->search, 0, 80))
            ->when(isset(Service::CATEGORIES[$this->category]), fn ($q) => $q->where('category', $this->category))
            ->orderBy('id')->get()->groupBy('category');

        return view('livewire.service-search', ['groups' => $groups]);
    }
}
