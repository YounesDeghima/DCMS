@extends('layouts.app')

@section('content')
    <x-clinic.flash />
    <div class="grid gap-4 lg:grid-cols-2">
        <x-ui.card>
            <x-ui.card.title class="mb-0">My appointments</x-ui.card.title>
            <x-ui.table>
                <x-slot:head><th>When</th><th>For</th><th>Dentist</th><th>Status</th></x-slot:head>
                @forelse ($appointments as $a)
                    <tr><td>{{ $a->starts_at->format('d M Y H:i') }}</td><td>{{ $a->service->name }}</td><td>{{ $a->dentist->name }}</td><td><x-clinic.status :status="$a->status" /></td></tr>
                @empty
                    <tr><td colspan="4">No appointments yet.</td></tr>
                @endforelse
            </x-ui.table>
        </x-ui.card>
        <x-ui.card>
            <x-ui.card.title class="mb-0">My invoices</x-ui.card.title>
            <x-ui.table>
                <x-slot:head><th>Date</th><th>Total</th><th>Left to pay</th><th>Status</th></x-slot:head>
                @forelse ($invoices as $invoice)
                    <tr><td>{{ $invoice->issued_at?->format('d M Y') }}</td><td>{{ number_format($invoice->total) }} DA</td><td>{{ number_format($invoice->balance) }} DA</td><td><x-clinic.status :status="$invoice->status" /></td></tr>
                @empty
                    <tr><td colspan="4">No invoices yet.</td></tr>
                @endforelse
            </x-ui.table>
        </x-ui.card>
    </div>
    @if ($me = auth()->user()->patient)
        <div class="mt-4"><livewire:post.patient-notes :patient="$me" /></div>
    @endif
@endsection
