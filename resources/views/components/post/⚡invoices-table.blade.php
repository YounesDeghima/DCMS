<?php

use App\Livewire\Concerns\WithDataTable;
use App\Models\Invoice;
use App\Models\Patient;
use App\Services\Billing;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component {
    use WithDataTable;

    const PAGE = 'invoicePage';

    public string $status = 'all';
    public ?string $notice = null;

    public function boot(): void
    {
        abort_unless(in_array(auth()->user()?->role, ['admin', 'receptionist'], true), 403);
    }

    public function mount(): void
    {
        $this->sortColumn = 'id';
        $this->sortDirection = 'desc';
    }

    public function updatedStatus(): void
    {
        $this->resetPage(self::PAGE);
    }

    #[Computed]
    public function invoices()
    {
        $query = Invoice::query()
            ->with(['patient', 'payments', 'treatments.service'])
            ->when($this->status !== 'all', fn ($q) => $q->where('status', $this->status))
            ->when(trim($this->search) !== '', fn ($q) => $q->whereHas('patient', fn ($p) => $this->searchName($p)))
        ->orderBy('issued_at','desc');

        $direction = $this->direction();

        match ($this->sortColumn) {
            'patient' => $query->orderBy(Patient::select('last_name')->whereColumn('patients.id', 'invoices.patient_id'), $direction),
            'issued_at'=>$query->orderBy('issued_at',$direction),
            'total' => $query->orderBy('total', $direction),
            'left' => $query->orderByRaw("total - (select coalesce(sum(amount), 0) from payments where payments.invoice_id = invoices.id) $direction"),
            'status' => $query->orderBy('status', $direction),
            default => $query->orderBy('id', $direction),
        };

        return $this->paginateSafely($query->orderByDesc('id'));
    }

    public function pay(int $invoiceId, $amount, string $method, Billing $billing): void
    {
        $this->resetValidation();
        $invoice = Invoice::findOrFail($invoiceId);
        abort_unless(in_array($invoice->status, ['unpaid', 'partial'], true), 403);

        $validator = Validator::make(compact('amount', 'method'), [
            'amount' => ['required', 'numeric', 'min:1', 'max:'.$invoice->balance],
            'method' => ['required', 'in:cash,card,transfer'],
        ]);

        if ($validator->fails()) {
            $this->addError("pay.$invoiceId", $validator->errors()->first());

            return;
        }

        $billing->pay($invoice, (float) $amount, $method, Auth::id());

        $this->notice = 'Payment recorded.';
        unset($this->invoices);
    }

    public function void(int $invoiceId, Billing $billing): void
    {
        $invoice = Invoice::findOrFail($invoiceId);
        abort_unless(in_array($invoice->status, ['unpaid', 'partial'], true) && ! $invoice->payments()->exists(), 403);

        $billing->void($invoice);

        $this->notice = 'Invoice voided.';
        unset($this->invoices);
        $this->dispatch('invoice-voided');
    }

    #[On('invoice-created')]
    public function refresh(): void
    {
        unset($this->invoices);
    }
};
?>

@php
    $da = config('clinic.currency');
    $input = 'rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';
@endphp

<div class="rounded-2xl border border-gray-200 bg-white p-5 lg:p-6 dark:border-gray-800 dark:bg-white/3">
    <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <h2 class="text-lg font-semibold text-gray-800 dark:text-white/90">Invoices</h2>
        <div class="flex flex-col gap-3 sm:flex-row">
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search patient" aria-label="Search invoices" class="{{ $input }}">
            <select wire:model.live="status" aria-label="Filter by status" class="{{ $input }}">
                <option value="all">All statuses</option>
                <option value="unpaid">Unpaid</option>
                <option value="partial">Partial</option>
                <option value="paid">Paid</option>
                <option value="void">Void</option>
            </select>
        </div>
    </div>

    @if ($notice)
        <p role="status" class="mb-3 text-sm text-green-600">{{ $notice }}</p>
    @endif

    <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="border-b border-gray-100 text-xs text-gray-500 dark:border-white/5 dark:text-gray-400">
            <tr>
                <x-post.sort-th column="id" :current="$sortColumn" :direction="$sortDirection">#</x-post.sort-th>
                <x-post.sort-th column="issued_at" :current="$sortColumn" :direction="$sortDirection">Date</x-post.sort-th>
                <x-post.sort-th column="patient" :current="$sortColumn" :direction="$sortDirection">Patient</x-post.sort-th>
                <th class="px-4 py-3 text-start font-medium">Treatments</th>
                <x-post.sort-th column="total" :current="$sortColumn" :direction="$sortDirection">Total</x-post.sort-th>
                <x-post.sort-th column="left" :current="$sortColumn" :direction="$sortDirection">Left</x-post.sort-th>
                <x-post.sort-th column="status" :current="$sortColumn" :direction="$sortDirection">Status</x-post.sort-th>
                <th class="px-4 py-3 text-start font-medium">Payment</th>
            </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 text-gray-600 dark:divide-white/5 dark:text-gray-400">
            @forelse ($this->invoices as $invoice)
                <tr wire:key="invoice-{{ $invoice->id }}-{{ $invoice->status }}-{{ $invoice->balance }}">
                    <td class="px-4 py-3">{{ $invoice->id }}</td>
                    <td class="px-4 py-3">{{ $invoice->issued_at}}</td>
                    <td class="px-4 py-3"><a class="text-brand-500" href="{{ route('patients.show', $invoice->patient) }}">{{ $invoice->patient->full_name }}</a></td>
                    <td class="px-4 py-3">{{ $invoice->treatments->map(fn ($t) => $t->service?->name)->join(', ') }}</td>
                    <td class="px-4 py-3 whitespace-nowrap">{{ number_format($invoice->total) }} {{ $da }}</td>
                    <td class="px-4 py-3 whitespace-nowrap">{{ $invoice->status === 'void' ? '—' : number_format($invoice->balance).' '.$da }}</td>
                    <td class="px-4 py-3"><x-clinic.status :status="$invoice->status" /></td>

                    <td class="px-4 py-3">
                        <a class="text-brand-500" href="{{ route('invoices.print', $invoice) }}" target="_blank">Print</a>
                        @if (in_array($invoice->status, ['unpaid', 'partial']))
                            <form class="flex gap-2" x-data="{ amount: @js((float) $invoice->balance), method: 'cash' }"
                                  x-on:submit.prevent="$wire.pay({{ $invoice->id }}, amount, method)">
                                <input type="number" x-model="amount" min="1" max="{{ $invoice->balance }}" step="0.01" aria-label="Amount" required class="{{ $input }} w-28">
                                <select x-model="method" aria-label="Method" class="{{ $input }}">
                                    <option value="cash">Cash</option>
                                    <option value="card">Card</option>
                                    <option value="transfer">Transfer</option>
                                </select>
                                <x-ui.button type="submit" wire:loading.attr="disabled">Pay</x-ui.button>
                            </form>
                            @error("pay.{$invoice->id}") <p class="text-red-500">{{ $message }}</p> @enderror
                            @if ($invoice->payments->isEmpty())
                                <x-ui.button type="button" variant="link" wire:click="void({{ $invoice->id }})" wire:confirm="Void this invoice?">Void</x-ui.button>
                            @endif
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="px-4 py-8 text-center">No invoices found.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $this->invoices->links() }}</div>
</div>
