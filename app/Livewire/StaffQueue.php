<?php

namespace App\Livewire;

use App\Enums\RequestStatus;
use App\Models\ServiceRequest;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class StaffQueue extends Component
{
    use WithPagination;

    #[Url]
    public string $status = '';

    #[Url(as: 'q')]
    public string $search = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function show(string $status): void
    {
        $this->status = $status;
        $this->resetPage();
    }

    public function render()
    {
        $status = RequestStatus::tryFrom($this->status);
        $search = trim(mb_substr($this->search, 0, 80));
        $like = '%'.addcslashes($search, '%_\\').'%';
        $requests = ServiceRequest::visibleTo(auth()->user())->with('user')
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('reference', 'ilike', $like)->orWhereHas('user', fn ($u) => $u->where('name', 'ilike', $like))))
            ->orderByRaw('closed_at IS NOT NULL')->orderBy('due_on')->orderBy('id')->paginate(25);

        return view('livewire.staff-queue', ['requests' => $requests]);
    }
}
