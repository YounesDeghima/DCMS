<?php

namespace App\Livewire\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\WithPagination;

trait WithDataTable
{
    use WithPagination;

    public string $search = '';
    public string $sortColumn = '';
    public string $sortDirection = 'asc';

    // Who can use billing. Change to match your route middleware.
    public function bootWithDataTable(): void
    {
        abort_unless(in_array(Auth::user()?->role, ['admin', 'receptionist'], true), 403);
    }

    public function sortBy(string $column): void
    {
        $this->sortDirection = $this->sortColumn === $column && $this->sortDirection === 'asc' ? 'desc' : 'asc';
        $this->sortColumn = $column;
        $this->resetPage(static::PAGE);
    }

    public function updatedSearch(): void
    {
        $this->resetPage(static::PAGE);
    }

    protected function direction(): string
    {
        return $this->sortDirection === 'desc' ? 'desc' : 'asc';
    }

    protected function searchName(Builder $query): void
    {
        foreach (preg_split('/\s+/', trim($this->search), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $query->where(fn ($q) => $q->where('first_name', 'like', "%{$word}%")
                ->orWhere('last_name', 'like', "%{$word}%"));
        }
    }

    protected function paginateSafely(Builder $query)
    {
        $page = $query->paginate(15, pageName: static::PAGE);

        if ($page->isEmpty() && $page->currentPage() > 1) {
            $this->setPage($page->lastPage(), static::PAGE);
            $page = $query->paginate(15, pageName: static::PAGE);
        }

        return $page;
    }
}
