@extends('layouts.app')

@section('content')
    <x-clinic.flash />
    @php($front = auth()->user()->role !== 'dentist')

    <x-ui.card>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <x-ui.card.title class="mb-0">{{ $title }} · {{ $date->format('D d M Y') }}</x-ui.card.title>
            <form class="flex gap-2">
                <x-ui.input type="date" name="date" value="{{ $date->toDateString() }}" aria-label="Day" />
                <x-ui.button type="submit" variant="outline" size="lg">Show</x-ui.button>
            </form>
        </div>

        <x-ui.table>
            <x-slot:head><th>Time</th><th>Patient</th><th>For</th><th>Dentist</th><th>Status</th><th>Actions</th></x-slot:head>
            @forelse ($appointments as $appointment)
                <tr>
                    <td dir="ltr">{{ $appointment->starts_at->format('H:i') }}–{{ $appointment->ends_at->format('H:i') }}</td>
                    <td><a class="font-medium text-brand-500" href="{{ route('patients.show', $appointment->patient) }}">{{ $appointment->patient->full_name }}</a></td>
                    <td>{{ $appointment->service->name }}</td>
                    <td>{{ $appointment->dentist->name }}</td>
                    <td><x-clinic.status :status="$appointment->status" /></td>
                    <td>
                        @if (in_array($appointment->status, ['confirmed', 'checked_in', 'pending']))
                            <div class="flex flex-wrap gap-2">
                                <form method="POST" action="{{ route('appointments.update', $appointment) }}" class="flex gap-2">
                                    @csrf @method('PATCH')
                                    @if ($front && $appointment->status !== 'checked_in')
                                        <x-ui.button type="submit" name="status" value="checked_in" size="xs">Check in</x-ui.button>
                                        <x-ui.button type="submit" name="status" value="no_show" size="xs" variant="outline">No show</x-ui.button>
                                        <x-ui.button type="submit" name="status" value="cancelled" size="xs" variant="outline">Cancel</x-ui.button>
                                    @endif
                                    <x-ui.button type="submit" name="status" value="completed" size="xs" variant="outline">Complete</x-ui.button>
                                </form>
                                @if ($front)
                                    <details>
                                        <summary class="cursor-pointer text-brand-500">Reschedule</summary>
                                        <form method="POST" action="{{ route('appointments.update', $appointment) }}" class="mt-2 flex gap-2">
                                            @csrf @method('PATCH')
                                            <x-ui.input type="datetime-local" name="starts_at" aria-label="New time" required />
                                            <x-ui.button type="submit" size="sm">Save</x-ui.button>
                                        </form>
                                    </details>
                                @endif
                            </div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6">No appointments on this day.</td></tr>
            @endforelse
        </x-ui.table>
    </x-ui.card>
@endsection
