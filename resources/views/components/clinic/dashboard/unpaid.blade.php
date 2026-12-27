@props(['invoices'])
<x-ui.card>
    <div class="flex items-center justify-between">
        <x-ui.card.title class="mb-0">Oldest unpaid invoices</x-ui.card.title>
        <a href="{{ route('billing') }}" class="text-sm text-brand-500">Open billing</a>
    </div>
    <x-ui.table>
        <x-slot:head><th>Patient</th><th>Left to pay</th><th>Status</th></x-slot:head>
        @forelse ($invoices->take(5) as $invoice)
            <tr>
                <td><a class="text-brand-500" href="{{ route('patients.show', $invoice->patient) }}">{{ $invoice->patient->full_name }}</a></td>
                <td>{{ number_format($invoice->balance) }} {{ config('clinic.currency') }}</td>
                <td><x-clinic.status :status="$invoice->status" /></td>
            </tr>
        @empty
            <tr><td colspan="3">Nothing unpaid.</td></tr>
        @endforelse
    </x-ui.table>
</x-ui.card>
