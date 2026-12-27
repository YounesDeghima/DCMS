<?php

use App\Models\InventoryItem;
use App\Models\StockMovement;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component {
    use WithPagination;

    public string $item = '';
    public string $type = '';
    public string $from = '';
    public string $to = '';

    public function boot(): void
    {
        abort_unless(in_array(Auth::user()?->role, ['admin', 'receptionist'], true), 403);
    }

    // Go back to page 1 when a filter changes
    public function updated(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('item', 'type', 'from', 'to');
        $this->resetPage();
    }

    #[Computed]
    public function items()
    {
        return InventoryItem::orderBy('name')->get();
    }

    #[Computed]
    public function movements()
    {
        return StockMovement::with(['inventoryItem', 'user'])
            ->when($this->item, fn ($q) => $q->where('inventory_item_id', $this->item))
            ->when($this->type, fn ($q) => $q->where('change', $this->type))
            ->when($this->from, fn ($q) => $q->whereDate('changed_at', '>=', $this->from))
            ->when($this->to, fn ($q) => $q->whereDate('changed_at', '<=', $this->to))
            ->latest('id')
            ->paginate(20);
    }
};
?>

@php
    $input = 'h-11 rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';
@endphp

<div class="rounded-2xl border border-gray-200 bg-white p-5 lg:p-6 dark:border-gray-800 dark:bg-white/3">

    <div class="mb-4 flex flex-wrap items-end gap-3 text-sm text-gray-600 dark:text-gray-400">
        <label class="flex flex-col gap-1">Item
            <select wire:model.live="item" class="{{ $input }}">
                <option value="">All items</option>
                @foreach ($this->items as $option)
                    <option value="{{ $option->id }}">{{ $option->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex flex-col gap-1">Change
            <select wire:model.live="type" class="{{ $input }}">
                <option value="">Added and removed</option>
                <option value="+">Added</option>
                <option value="-">Removed</option>
            </select>
        </label>
        <label class="flex flex-col gap-1">From
            <input type="date" wire:model.live="from" class="{{ $input }}">
        </label>
        <label class="flex flex-col gap-1">To
            <input type="date" wire:model.live="to" class="{{ $input }}">
        </label>
        <x-ui.button type="button" variant="outline" wire:click="clearFilters">Clear filters</x-ui.button>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="border-b border-gray-100 text-xs text-gray-500 dark:border-white/5 dark:text-gray-400">
            <tr>
                @foreach (['Date', 'Item', 'Change', 'Reason', 'Staff member'] as $heading)
                    <th class="px-4 py-3 text-start font-medium">{{ $heading }}</th>
                @endforeach
            </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 text-gray-600 dark:divide-white/5 dark:text-gray-400">
            @forelse ($this->movements as $movement)
                <tr wire:key="log-{{ $movement->id }}">
                    <td class="px-4 py-3 whitespace-nowrap">
                        {{ $movement->changed_at ? \Illuminate\Support\Carbon::parse($movement->changed_at)->format('d M Y, H:i') : 'Unknown' }}
                    </td>
                    <td class="px-4 py-3 font-medium text-gray-800 dark:text-white/90">{{ $movement->inventoryItem->name }}</td>
                    <td class="px-4 py-3 whitespace-nowrap {{ $movement->change === '+' ? 'text-green-600' : 'text-red-500' }}">
                        {{ $movement->change }}{{ $movement->quantity }} {{ $movement->inventoryItem->unit }}
                    </td>
                    <td class="px-4 py-3">{{ $movement->reason }}</td>
                    <td class="px-4 py-3">
                        {{ $movement->user ? $movement->user->first_name . ' ' . $movement->user->last_name : 'Deleted user' }}
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-4 py-8 text-center">No stock changes match these filters.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $this->movements->links() }}</div>
</div>
