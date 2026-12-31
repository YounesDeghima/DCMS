<?php

use App\Livewire\Concerns\WithDataTable;
use App\Models\Dentist;
use App\Models\Patient;
use App\Models\Service;
use App\Services\Billing;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component {
    use WithDataTable;

    const PAGE = 'billPage';

    public ?string $message = null;

    #[Locked]
    public ?int $editingId = null;
    public array $items = [];
    public array $removed = [];

    public string $gender = 'all';
    public string $dentist = 'all';
    public string $dateFrom = '';
    public string $dateTo = '';
    public int $filterReset = 0; // rebuilds the date pickers on "Clear filters"

    public function boot(): void
    {
        abort_unless(in_array(auth()->user()?->role, ['admin', 'receptionist'], true), 403);
    }
    #[Computed]
    public function patients()
    {
        $from = $this->validDate($this->dateFrom);
        $to = $this->validDate($this->dateTo);

        if ($from && $to && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        $dentist = $this->dentist;

        // Used for the rows, the count and the total, so they always agree
        $unbilled = fn ($q) => $q->whereNull('invoice_id')
            ->when($dentist !== 'all', fn ($q) => $q->where('dentist_id', $dentist))
            ->when($from, fn ($q) => $q->whereDate('preformed_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('preformed_at', '<=', $to));

        $query = Patient::query()
            ->whereHas('treatments', $unbilled)
            ->with(['treatments' => fn ($q) => $unbilled($q)->with(['service', 'dentist'])->orderBy('preformed_at')])
            ->withCount(['treatments as unbilled_count' => $unbilled])
            ->withSum(['treatments as unbilled_total' => $unbilled], 'price')
            ->withMax(['treatments as last_treated_at' => $unbilled], 'preformed_at');

        $query
            ->when($this->gender !== 'all', fn ($q) => $q->where('gender', $this->gender))
            ->when(trim($this->search) !== '', function ($q) {
                // Every typed word must match at least one column
                foreach (preg_split('/\s+/', trim($this->search)) as $word) {
                    $q->where(fn ($sub) => $sub
                        ->where('first_name', 'like', "%{$word}%")
                        ->orWhere('last_name', 'like', "%{$word}%")
                        ->orWhere('phone_number', 'like', "%{$word}%")
                        ->orWhere('email', 'like', "%{$word}%"));
                }
            });

        match ($this->sortColumn) {
            'count' => $query->orderBy('unbilled_count', $this->direction()),
            'total' => $query->orderBy('unbilled_total', $this->direction()),
            'date' => $query->orderBy('last_treated_at', $this->direction()),
            default => $query->orderBy('last_name', $this->direction())->orderBy('first_name', $this->direction()),
        };

        return $this->paginateSafely($query->orderBy('id'));
    }

    private function validDate(string $value): ?string
    {
        // Ignores half-typed dates
        $date = \DateTime::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }

    public function setSort(string $value): void
    {
        [$column, $direction] = array_pad(explode('_', $value, 2), 2, 'asc');

        if (! in_array($column, ['name', 'count', 'total', 'date'], true) || ! in_array($direction, ['asc', 'desc'], true)) {
            return;
        }

        $this->sortColumn = $column;
        $this->sortDirection = $direction;
        $this->resetPage(self::PAGE);
    }

    public function updatedGender(): void
    {
        $this->resetPage(self::PAGE);
    }

    public function updatedDentist(): void
    {
        $this->resetPage(self::PAGE);
    }

    public function updatedDateFrom(): void
    {
        $this->resetPage(self::PAGE);
    }

    public function updatedDateTo(): void
    {
        $this->resetPage(self::PAGE);
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'gender', 'dentist', 'dateFrom', 'dateTo');
        $this->filterReset++;
        $this->resetPage(self::PAGE);
    }

    public function createInvoice(int $patientId, array $treatmentIds, Billing $billing): void
    {
        $this->resetValidation();

        if ($treatmentIds === []) {
            $this->addError("bill.$patientId", 'Select at least one treatment.');

            return;
        }

        $billing->createInvoice(Patient::findOrFail($patientId), array_map('intval', $treatmentIds));

        $this->message = 'Invoice created.';
        unset($this->patients);
        $this->dispatch('invoice-created');
    }

    #[Computed]
    public function services()
    {
        return Service::orderBy('name')->pluck('name', 'id');
    }

    #[Computed]
    public function dentists()
    {
        return Dentist::all()->mapWithKeys(fn ($d) => [$d->id => $this->dentistName($d)])->sort();
    }

    public function dentistName(?Dentist $dentist): string
    {
        if (! $dentist) {
            return '—';
        }

        return trim("{$dentist->first_name} {$dentist->last_name}")
            ?: ($dentist->name ?: ($dentist->user?->name ?: "Dentist #{$dentist->id}"));
    }

    public function editBill(int $patientId): void
    {
        $this->resetValidation();

        $this->items = Patient::findOrFail($patientId)->treatments()->whereNull('invoice_id')->get()
            ->mapWithKeys(fn ($t) => [$t->id => [
                'service_id' => $t->service_id,
                'price' => $t->price,
                'is_urgent' => (bool) $t->is_urgent,
                'preformed_at' => $t->preformed_at?->format('Y-m-d') ?? '',
            ]])->all();

        $this->removed = [];
        $this->editingId = $patientId;
    }

    public function removeItem(int $id): void
    {
        unset($this->items[$id]);
        $this->removed[] = $id;
    }

    public function closeBill(): void
    {
        $this->reset('editingId', 'items', 'removed');
        $this->resetValidation();
    }

    public function saveBill(): void
    {
        $this->validate([
            'items.*.service_id' => ['required', 'exists:services,id'],
            'items.*.price' => ['required', 'numeric', 'min:0'],
            'items.*.is_urgent' => ['boolean'],
            'items.*.preformed_at' => ['nullable', 'date_format:Y-m-d'],
        ]);

        DB::transaction(function () {
            // Only this patient's treatments that aren't invoiced yet
            $treatments = Patient::findOrFail($this->editingId)->treatments()->whereNull('invoice_id')->get();

            foreach ($treatments as $treatment) {
                if (in_array($treatment->id, $this->removed)) {
                    $treatment->delete();
                } elseif (isset($this->items[$treatment->id])) {
                    $item = $this->items[$treatment->id];
                    $treatment->forceFill([
                        'service_id' => $item['service_id'],
                        'price' => $item['price'],
                        'is_urgent' => (bool) $item['is_urgent'],
                    ]);

                    // An empty field keeps the old date; a new date keeps the old time
                    $date = $item['preformed_at'] ?? '';

                    if ($date !== '' && $date !== $treatment->preformed_at?->format('Y-m-d')) {
                        $time = $treatment->preformed_at?->format('H:i:s') ?? '00:00:00';
                        $treatment->preformed_at = "{$date} {$time}";
                    }

                    $treatment->save();
                }
            }
        });

        $this->closeBill();
        $this->message = 'Bill updated.';
        unset($this->patients);
    }

    #[On('invoice-voided')]
    public function refresh(): void
    {
        unset($this->patients);
    }
};
?>

@php($da = config('clinic.currency'))

<div class="rounded-2xl border border-gray-200 bg-white p-5 lg:p-6 dark:border-gray-800 dark:bg-white/3">
    @php($control = 'h-11 rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs focus:border-brand-300 focus:ring-3 focus:ring-brand-500/10 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-white/90')

    <h1 class="mb-4 text-xl font-semibold text-gray-800 dark:text-white/90">Ready to bill</h1>

    <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end">
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search name, phone or email"
               aria-label="Search patients to bill" class="{{ $control }} sm:w-64">

        <select wire:model.live="gender" aria-label="Filter by gender" class="{{ $control }} sm:w-40">
            <option value="all">All genders</option>
            <option value="Male">Male</option>
            <option value="Female">Female</option>
        </select>

        <select wire:model.live="dentist" aria-label="Filter by dentist" class="{{ $control }} sm:w-48">
            <option value="all">All dentists</option>
            @foreach ($this->dentists as $dentistId => $name)
                <option value="{{ $dentistId }}">{{ $name }}</option>
            @endforeach
        </select>

        {{-- The key makes the select follow sorting done from the table headers --}}
        <select wire:key="sort-{{ $sortColumn }}-{{ $sortDirection }}" x-on:change="$wire.setSort($event.target.value)"
                aria-label="Sort patients to bill" class="{{ $control }} sm:w-56">
            @foreach ([
                'name_asc' => 'Name (A to Z)', 'name_desc' => 'Name (Z to A)',
                'count_desc' => 'Treatments (most first)', 'count_asc' => 'Treatments (fewest first)',
                'total_desc' => 'Total (highest first)', 'total_asc' => 'Total (lowest first)',
                'date_desc' => 'Date (newest first)', 'date_asc' => 'Date (oldest first)',
            ] as $value => $text)
                <option value="{{ $value }}" @selected($value === "{$sortColumn}_{$sortDirection}")>{{ $text }}</option>
            @endforeach
        </select>

        <div wire:key="dates-{{ $filterReset }}" class="flex flex-col gap-3 sm:flex-row">
            <div class="sm:w-44">
                <x-main.forms.form-elements.default-inputs.date-picker-input label="Treated from" id="bill-date-from" wire:model.live.debounce.500ms="dateFrom" />
            </div>
            <div class="sm:w-44">
                <x-main.forms.form-elements.default-inputs.date-picker-input label="Treated to" id="bill-date-to" wire:model.live.debounce.500ms="dateTo" />
            </div>
        </div>

        @if ($search !== '' || $gender !== 'all' || $dentist !== 'all' || $dateFrom !== '' || $dateTo !== '')
            <x-ui.button type="button" variant="outline" wire:click="clearFilters">Clear filters</x-ui.button>
        @endif
    </div>

    @if ($message)
        <p role="status" class="mb-3 text-sm text-green-600">{{ $message }}</p>
    @endif

    <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="border-b border-gray-100 text-xs text-gray-500 dark:border-white/5 dark:text-gray-400">
            <tr>
                <x-post.sort-th column="name" :current="$sortColumn" :direction="$sortDirection">Patient</x-post.sort-th>
                <x-post.sort-th column="count" :current="$sortColumn" :direction="$sortDirection">Treatments</x-post.sort-th>
                <x-post.sort-th column="date" :current="$sortColumn" :direction="$sortDirection">Date</x-post.sort-th>
                <th class="px-4 py-3 text-start font-medium">Dentist</th>
                <x-post.sort-th column="total" :current="$sortColumn" :direction="$sortDirection">Total</x-post.sort-th>
                <th class="px-4 py-3 text-start font-medium">Actions</th>
            </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 text-gray-600 dark:divide-white/5 dark:text-gray-400">
            @forelse ($this->patients as $patient)
                <tr wire:key="bill-{{ $patient->id }}-{{ md5($patient->treatments->toJson()) }}"
                    x-on:click="if (! $event.target.closest('a, button, input, label')) $wire.editBill({{ $patient->id }})"
                    class="cursor-pointer hover:bg-gray-50 dark:hover:bg-white/5"
                    x-data="{
                        selected: @js($patient->treatments->map(fn ($t) => (string) $t->id)->values()),
                        prices: @js($patient->treatments->mapWithKeys(fn ($t) => [$t->id => (float) $t->price])),
                        get total() { return this.selected.reduce((sum, id) => sum + this.prices[id], 0) },
                    }">
                    <td class="px-4 py-3 font-medium text-gray-800 dark:text-white/90">
                        <a href="{{ route('patients.show', $patient) }}">{{ $patient->full_name }}</a>
                    </td>
                    {{-- One block per appointment; treatments without one stay on their own --}}
                    @php($visits = $patient->treatments->groupBy(fn ($t) => $t->appointment_id ?? "none-{$t->id}"))
                    @php($block = 'border-t border-gray-200 py-2 first:border-t-0 first:pt-0 last:pb-0 dark:border-gray-700')
                    <td class="px-4 py-3 align-top">
                        @foreach ($visits as $visit)
                            <div class="{{ $block }}">
                                @foreach ($visit as $treatment)
                                    <label class="flex h-6 items-center gap-2 whitespace-nowrap">
                                        <input type="checkbox" value="{{ $treatment->id }}" x-model="selected">
                                        <span class="flex-1">{{ $treatment->service?->name }} @if ($treatment->is_urgent) (urgent) @endif @if ($treatment->billing_note) <small class="ms-1 text-amber-600">{{ $treatment->billing_note }}</small> @endif</span>
                                        <span>{{ number_format($treatment->price) }} {{ $da }}</span>
                                    </label>
                                @endforeach
                            </div>
                        @endforeach
                    </td>
                    <td class="px-4 py-3 align-top whitespace-nowrap">
                        @foreach ($visits as $visit)
                            <div class="{{ $block }}">
                                @php($previous = null)
                                @foreach ($visit as $treatment)
                                    @php($date = $treatment->preformed_at?->format('Y-m-d') ?? '—')
                                    <div class="flex h-6 items-center">{{ $date !== $previous ? $date : '' }}</div>
                                    @php($previous = $date)
                                @endforeach
                            </div>
                        @endforeach
                    </td>
                    <td class="px-4 py-3 align-top whitespace-nowrap">
                        @foreach ($visits as $visit)
                            <div class="{{ $block }}">
                                @php($previous = null)
                                @foreach ($visit as $treatment)
                                    @php($doctor = $this->dentistName($treatment->dentist))
                                    <div class="flex h-6 items-center">{{ $doctor !== $previous ? $doctor : '' }}</div>
                                    @php($previous = $doctor)
                                @endforeach
                            </div>
                        @endforeach
                    </td>
                    <td class="px-4 py-3 font-semibold whitespace-nowrap"><span x-text="total.toLocaleString('en')"></span> {{ $da }}</td>
                    <td class="px-4 py-3">
                        <button type="button" wire:click="editBill({{ $patient->id }})" class="me-3 font-medium text-brand-500">Edit</button>
                        <x-ui.button type="button" x-on:click="$wire.createInvoice({{ $patient->id }}, selected)"
                                     x-bind:disabled="selected.length === 0" wire:loading.attr="disabled">Create invoice</x-ui.button>
                        @error("bill.{$patient->id}") <p class="text-red-500">{{ $message }}</p> @enderror
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-8 text-center">{{ $search !== '' || $gender !== 'all' || $dentist !== 'all' || $dateFrom !== '' || $dateTo !== '' ? 'No matching treatments to bill.' : 'Nothing to bill.' }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $this->patients->links() }}</div>

    @if ($editingId)
        @php($field = 'rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90')
        <div class="fixed inset-0 z-[999999] flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm"
             wire:keydown.escape.window="closeBill">
            <form wire:submit="saveBill" role="dialog" aria-modal="true" aria-labelledby="bill-title" x-trap.noscroll="true"
                  class="max-h-full w-full max-w-4xl space-y-3 overflow-y-auto rounded-2xl bg-white p-6 text-sm text-gray-700 shadow-2xl dark:bg-gray-800 dark:text-gray-300">
                <h3 id="bill-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">Edit bill</h3>

                @forelse ($items as $id => $item)
                    <div wire:key="item-{{ $id }}" class="flex flex-wrap items-center gap-3">
                        <select wire:model="items.{{ $id }}.service_id" aria-label="Service" class="{{ $field }} flex-1">
                            @foreach ($this->services as $serviceId => $name)
                                <option value="{{ $serviceId }}">{{ $name }}</option>
                            @endforeach
                        </select>
                        <input type="number" min="0" step="0.01" wire:model="items.{{ $id }}.price" aria-label="Price" class="{{ $field }} w-32">
                        <div class="w-40">
                            <x-main.forms.form-elements.default-inputs.date-picker-input wire:model="items.{{ $id }}.preformed_at" aria-label="Treatment date" />
                        </div>
                        <label class="flex items-center gap-1">
                            <input type="checkbox" wire:model="items.{{ $id }}.is_urgent"> Urgent
                        </label>
                        <button type="button" wire:click="removeItem({{ $id }})" class="font-medium text-red-500">Remove</button>
                        @error("items.$id.*") <p class="w-full text-red-500">{{ $message }}</p> @enderror
                    </div>
                @empty
                    <p>All treatments removed. Save to delete them, or cancel.</p>
                @endforelse

                <p class="font-semibold">
                    Total: <span x-text="Object.values($wire.items).reduce((sum, i) => sum + Number(i.price || 0), 0).toLocaleString('en')"></span> {{ $da }}
                </p>

                <div class="flex justify-end gap-3">
                    <x-ui.button type="button" variant="outline" wire:click="closeBill">Cancel</x-ui.button>
                    <x-ui.button type="submit">Save changes</x-ui.button>
                </div>
            </form>
        </div>
    @endif
</div>
