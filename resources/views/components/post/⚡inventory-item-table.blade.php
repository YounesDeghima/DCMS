<?php

use App\Models\InventoryItem;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public bool $showForm = false;
    public string $name = '';
    public string $unit = '';
    public $min_quantity = '';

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

    public function create(): void
    {
        $this->reset('name', 'unit', 'min_quantity');
        $this->resetValidation();
        $this->showForm = true;
    }

    public function save(): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:255', 'unique:inventory_items,name'],
            'unit' => ['required', 'string', 'max:255'],
            'min_quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
        ]);

        InventoryItem::create($data);

        $this->showForm = false;
        unset($this->items);
    }
};
?>

<div x-data="{ search: '' }"
     class="rounded-2xl border border-gray-200 bg-white p-5 lg:p-6 dark:border-gray-800 dark:bg-white/3">

    <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="sm:w-64">
            <x-ui.input type="search" x-model="search" placeholder="Search items" aria-label="Search items" />
        </div>
        <x-ui.button type="button" wire:click="create">Add item</x-ui.button>
    </div>

    @if ($showForm)
        <div class="fixed inset-0 z-[999999] flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm dark:bg-black/75"
             wire:keydown.escape.window="$set('showForm', false)">
            <div role="dialog" aria-modal="true" aria-labelledby="item-form-title" x-trap.noscroll="true"
                 class="max-h-full w-full max-w-md overflow-y-auto rounded-2xl border border-gray-200 bg-white p-6 shadow-2xl dark:border-gray-600 dark:bg-gray-800">
                <h3 id="item-form-title" class="mb-4 text-lg font-semibold text-gray-800 dark:text-white/90">Add item</h3>

                <form wire:submit="save" class="space-y-5">
                    @foreach ([
                        'name' => ['Item name', 'text', 'Latex gloves'],
                        'unit' => ['Unit', 'text', 'box'],
                        'min_quantity' => ['Minimum quantity', 'number', '10'],
                    ] as $field => [$label, $type, $placeholder])
                        <x-ui.field class="gap-1.5">
                            <x-ui.field.label for="{{ $field }}">{{ $label }}</x-ui.field.label>
                            <x-ui.input type="{{ $type }}" id="{{ $field }}" wire:model="{{ $field }}" placeholder="{{ $placeholder }}" />
                            @error($field) <p class="text-sm text-red-500">{{ $message }}</p> @enderror
                        </x-ui.field>
                    @endforeach

                    <div class="flex justify-end gap-3">
                        <x-ui.button type="button" variant="outline" wire:click="$set('showForm', false)">Cancel</x-ui.button>
                        <x-ui.button type="submit">Save item</x-ui.button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="border-b border-gray-100 text-xs text-gray-500 dark:border-white/5 dark:text-gray-400">
            <tr>
                @foreach (['Item', 'Unit', 'In stock', 'Minimum', 'Status'] as $heading)
                    <th class="px-4 py-3 text-start font-medium">{{ $heading }}</th>
                @endforeach
            </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 text-gray-600 dark:divide-white/5 dark:text-gray-400">
            @forelse ($this->items as $item)
                @php($stock = (int) $item->stock_in - (int) $item->stock_out)
                <tr wire:key="item-{{ $item->id }}"
                    x-show="@js(mb_strtolower($item->name)).includes(search.trim().toLowerCase())">
                    <td class="px-4 py-3 font-medium text-gray-800 dark:text-white/90">{{ $item->name }}</td>
                    <td class="px-4 py-3">{{ $item->unit }}</td>
                    <td class="px-4 py-3">{{ $stock }}</td>
                    <td class="px-4 py-3">{{ $item->min_quantity }}</td>
                    <td class="px-4 py-3">
                        <x-ui.badge size="sm" :color="$stock < $item->min_quantity ? 'error' : 'success'">
                            {{ $stock < $item->min_quantity ? 'Low stock' : 'OK' }}
                        </x-ui.badge>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-4 py-8 text-center">No items yet. Use “Add item” to create one.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
