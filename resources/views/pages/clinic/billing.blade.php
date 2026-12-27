@extends('layouts.app')

@section('content')
    <x-clinic.flash />
    @php($da = config('clinic.currency'))

    <h1 class="mb-4 text-xl font-semibold text-gray-800 dark:text-white/90">Ready to bill</h1>
    <div class="grid gap-4 lg:grid-cols-2">
        @forelse ($unbilled as $patient)
            <x-ui.card>
                <x-ui.card.title class="mb-0"><a href="{{ route('patients.show', $patient) }}">{{ $patient->full_name }}</a></x-ui.card.title>
                <form method="POST" action="{{ route('invoices.store', $patient) }}" class="flex flex-col gap-2 text-sm text-gray-700 dark:text-gray-300"
                      x-data="{ total: {{ $patient->treatments->sum('price') }} }">
                    @csrf
                    @foreach ($patient->treatments as $treatment)
                        <label class="flex items-center gap-2">
                            <input type="checkbox" name="treatments[]" value="{{ $treatment->id }}" checked
                                   x-on:change="total += $event.target.checked ? {{ $treatment->price }} : -{{ $treatment->price }}">
                            <span class="flex-1">{{ $treatment->service?->name }} @if ($treatment->is_urgent) (urgent) @endif</span>
                            <span>{{ number_format($treatment->price) }} {{ $da }}</span>
                        </label>
                    @endforeach
                    <p class="font-semibold">Total: <span x-text="total.toLocaleString('en')">{{ number_format($patient->treatments->sum('price')) }}</span> {{ $da }}</p>
                    <x-ui.button type="submit">Create invoice</x-ui.button>
                </form>
            </x-ui.card>
        @empty
            <p class="text-sm text-gray-500">Nothing to bill.</p>
        @endforelse
    </div>

    <x-ui.card class="mt-6">
        <x-ui.card.title class="mb-0">Invoices</x-ui.card.title>
        <x-ui.table>
            <x-slot:head><th>#</th><th>Patient</th><th>Treatments</th><th>Total</th><th>Left</th><th>Status</th><th>Payment</th></x-slot:head>
            @foreach ($invoices as $invoice)
                <tr>
                    <td>{{ $invoice->id }}</td>
                    <td><a class="text-brand-500" href="{{ route('patients.show', $invoice->patient) }}">{{ $invoice->patient->full_name }}</a></td>
                    <td>{{ $invoice->treatments->map(fn ($t) => $t->service?->name)->join(', ') }}</td>
                    <td>{{ number_format($invoice->total) }} {{ $da }}</td>
                    <td>{{ $invoice->status === 'void' ? '—' : number_format($invoice->balance).' '.$da }}</td>
                    <td><x-clinic.status :status="$invoice->status" /></td>
                    <td>
                        @if (in_array($invoice->status, ['unpaid', 'partial']))
                            <form method="POST" action="{{ route('invoices.pay', $invoice) }}" class="flex gap-2">
                                @csrf
                                <x-ui.input type="number" name="amount" min="1" max="{{ $invoice->balance }}" step="0.01" value="{{ $invoice->balance }}" class="w-28" aria-label="Amount" required />
                                <x-ui.native-select name="method" class="w-28" aria-label="Method"><option value="cash">Cash</option><option value="card">Card</option><option value="transfer">Transfer</option></x-ui.native-select>
                                <x-ui.button type="submit" size="lg">Pay</x-ui.button>
                            </form>
                            @if ($invoice->payments->isEmpty())
                                <form method="POST" action="{{ route('invoices.void', $invoice) }}" class="mt-1">@csrf <x-ui.button type="submit" variant="link">Void</x-ui.button></form>
                            @endif
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        {{ $invoices->links() }}
    </x-ui.card>
@endsection
