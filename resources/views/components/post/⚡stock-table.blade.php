<?php

use App\Models\InventoryItem;
use App\Models\StockMovement;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public ?int $itemId = null;
    #[Locked]
    public string $change = '+';
    public $quantity = '';
    public string $reason = '';

    public function boot(): void
    {
        abort_unless(in_array(Auth::user()?->role, ['admin', 'dentist', 'receptionist', 'assistant'], true), 403);
    }

    #[Computed]
    public function items()
    {
        return InventoryItem::query()
            ->withSum(['stockMovements as stock_in' => fn ($q) => $q->where('change', '+')], 'quantity')
            ->withSum(['stockMovements as stock_out' => fn ($q) => $q->where('change', '-')], 'quantity')
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function movements()
    {
        return StockMovement::with(['inventoryItem', 'user'])->latest('id')->limit(10)->get();
    }

    public function open(int $itemId, string $change): void
    {
        abort_unless(in_array($change, ['+', '-'], true), 422);
        $this->reset('quantity', 'reason');
        $this->resetValidation();
        $this->itemId = InventoryItem::findOrFail($itemId)->id;
        $this->change = $change;
    }

    public function close(): void
    {
        $this->reset('itemId', 'quantity', 'reason');
    }

    public function save(): void
    {
        $data = $this->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($data) {
            // Lock the item so two people can't remove the same units at once
            $item = InventoryItem::lockForUpdate()->findOrFail($this->itemId);

            if ($this->change === '-' && $data['quantity'] > $item->currentStock()) {
                throw ValidationException::withMessages(['quantity' => 'There is not enough in stock.']);
            }

            $item->stockMovements()->create($data + ['change' => $this->change, 'user_id' => Auth::id()]);
        });

        $this->close();
        unset($this->items, $this->movements);
    }
};
?>

<div x-data="{ search: '' }"
     class="rounded-2xl border border-gray-200 bg-white p-5 lg:p-6 dark:border-gray-800 dark:bg-white/3">

    <div class="mb-4 sm:w-64">
        <x-ui.input type="search" x-model="search" placeholder="Search items" aria-label="Search items" />
    </div>

    @if ($itemId)
        @php($selected = $this->items->firstWhere('id', $itemId))
        <div class="fixed inset-0 z-[999999] flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm dark:bg-black/75"
             wire:keydown.escape.window="close">
            <div role="dialog" aria-modal="true" aria-labelledby="stock-form-title" x-trap.noscroll="true"
                 class="w-full max-w-md rounded-2xl border border-gray-200 bg-white p-6 shadow-2xl dark:border-gray-600 dark:bg-gray-800">
                <h3 id="stock-form-title" class="mb-4 text-lg font-semibold text-gray-800 dark:text-white/90">
                    {{ $change === '+' ? 'Add to' : 'Remove from' }} {{ $selected?->name }}
                </h3>

                <form wire:submit="save" class="space-y-5">
                    <x-ui.field class="gap-1.5">
                        <x-ui.field.label for="quantity">Quantity ({{ $selected?->unit }})</x-ui.field.label>
                        <x-ui.input type="number" min="1" id="quantity" wire:model="quantity" />
                        @error('quantity') <p class="text-sm text-red-500">{{ $message }}</p> @enderror
                    </x-ui.field>

                    <x-ui.field class="gap-1.5">
                        <x-ui.field.label for="reason">Reason</x-ui.field.label>
                        <x-ui.input type="text" id="reason" wire:model="reason"
                                    placeholder="{{ $change === '+' ? 'New delivery' : 'Used in treatment' }}" />
                        @error('reason') <p class="text-sm text-red-500">{{ $message }}</p> @enderror
                    </x-ui.field>

                    <div class="flex justify-end gap-3">
                        <x-ui.button type="button" variant="outline" wire:click="close">Cancel</x-ui.button>
                        <x-ui.button type="submit" wire:loading.attr="disabled">
                            {{ $change === '+' ? 'Add units' : 'Remove units' }}
                        </x-ui.button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="border-b border-gray-100 text-xs text-gray-500 dark:border-white/5 dark:text-gray-400">
            <tr>
                @foreach (['Item', 'In stock', 'Actions'] as $heading)
                    <th class="px-4 py-3 text-start font-medium">{{ $heading }}</th>
                @endforeach
            </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 text-gray-600 dark:divide-white/5 dark:text-gray-400">
            @forelse ($this->items as $item)
                @php($stock = (int) $item->stock_in - (int) $item->stock_out)
                <tr wire:key="stock-{{ $item->id }}"
                    x-show="@js(mb_strtolower($item->name)).includes(search.trim().toLowerCase())">
                    <td class="px-4 py-3 font-medium text-gray-800 dark:text-white/90">{{ $item->name }}</td>
                    <td class="px-4 py-3 {{ $stock < $item->min_quantity ? 'text-red-500' : '' }}">
                        {{ $stock }} {{ $item->unit }}{{ $stock < $item->min_quantity ? ', low stock' : '' }}
                    </td>
                    <td class="px-4 py-3 whitespace-nowrap">
                        <button type="button" wire:click="open({{ $item->id }}, '+')" class="me-4 font-medium text-brand-500">Add</button>
                        <button type="button" wire:click="open({{ $item->id }}, '-')" @disabled($stock <= 0)
                        class="font-medium text-red-500 disabled:opacity-40">Remove</button>
                    </td>
                </tr>
            @empty
                <tr><td colspan="3" class="px-4 py-8 text-center">No items yet. Add one on the Inventory page.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <h3 class="mt-8 mb-3 text-base font-semibold text-gray-800 dark:text-white/90">Recent changes</h3>
    <ul class="divide-y divide-gray-100 text-sm text-gray-600 dark:divide-white/5 dark:text-gray-400">
        @forelse ($this->movements as $movement)
            <li wire:key="movement-{{ $movement->id }}" class="flex flex-wrap justify-between gap-2 py-2">
                <span>{{ $movement->change }}{{ $movement->quantity }} {{ $movement->inventoryItem->name }}: {{ $movement->reason }}</span>
                <span>
                    {{ $movement->user?->first_name ?? 'Deleted user' }}
                    @if ($movement->changed_at)
                        on {{ \Illuminate\Support\Carbon::parse($movement->changed_at)->format('d M Y, H:i') }}
                    @endif
                </span>
            </li>
        @empty
            <li class="py-2">No changes yet.</li>
        @endforelse
    </ul>
</div>
