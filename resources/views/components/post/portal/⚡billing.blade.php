<?php

use App\Livewire\Concerns\PicksPatient;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    use PicksPatient;

    #[Computed]
    public function invoices()
    {
        return $this->patient?->invoices()->with(['payments', 'treatments.service'])
            ->where('status', '!=', 'void')
            ->orderByDesc('issued_at')->get() ?? collect();
    }
};
?>

@php($da = config('clinic.currency'))
<div class="space-y-4 text-gray-700 dark:text-gray-300">
    <h1 class="text-2xl font-semibold text-gray-800 dark:text-white/90">Billing</h1>

    @if ($this->patient)
        <x-clinic.person-tabs :patients="$this->patients" :active="$this->patient->id" />
    @endif

    <x-ui.card>
        <p class="text-sm text-gray-500">Left to pay</p>
        <p class="text-2xl font-semibold text-gray-800 dark:text-white/90">{{ number_format($this->invoices->whereIn('status', ['unpaid', 'partial'])->sum('balance'), 2) }} {{ $da }}</p>
    </x-ui.card>

    <x-ui.card>
        <x-ui.table>
            <x-slot:head><th>Invoice</th><th>Date</th><th>Treatments</th><th>Total</th><th>Left</th><th>Payments</th><th>Status</th></x-slot:head>
            @forelse ($this->invoices as $invoice)
                <tr wire:key="invoice-{{ $invoice->id }}">
                    <td>#{{ $invoice->id }}</td>
                    <td class="whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($invoice->issued_at)->format('d M Y') }}</td>
                    <td>{{ $invoice->treatments->map(fn ($t) => $t->service?->name)->join(', ') }}</td>
                    <td class="whitespace-nowrap">{{ number_format($invoice->total, 2) }} {{ $da }}</td>
                    <td class="whitespace-nowrap">{{ number_format($invoice->balance, 2) }} {{ $da }}</td>
                    <td class="whitespace-nowrap">
                        @forelse ($invoice->payments as $payment)
                            <p>{{ $payment->paid_at?->format('d M Y') }}: {{ number_format($payment->amount, 2) }} {{ $da }}</p>
                        @empty
                            None yet
                        @endforelse
                    </td>
                    <td><x-clinic.status :status="$invoice->status" /></td>
                </tr>
            @empty
                <tr><td colspan="7">No invoices yet.</td></tr>
            @endforelse
        </x-ui.table>
    </x-ui.card>
</div>
