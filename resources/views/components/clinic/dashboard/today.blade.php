@props(['appointments', 'showDentist' => true])
<x-ui.card>
    <div class="flex items-center justify-between">
        <x-ui.card.title class="mb-0">Today’s appointments ({{ $appointments->count() }})</x-ui.card.title>
        <a href="{{ route('schedule') }}" class="text-sm text-brand-500">Open schedule</a>
    </div>
    <x-ui.table>
        <x-slot:head><th>Time</th><th>Patient</th><th>For</th>@if ($showDentist)<th>Dentist</th>@endif<th>Status</th></x-slot:head>
        @forelse ($appointments as $a)
            <tr>
                <td>{{ $a->starts_at->format('H:i') }}</td>
                <td><a class="text-brand-500" href="{{ route('patients.show', $a->patient) }}">{{ $a->patient->full_name }}</a></td>
                <td>{{ $a->service->name }}</td>
                @if ($showDentist)<td>{{ $a->dentist->name }}</td>@endif
                <td><x-clinic.status :status="$a->status" /></td>
            </tr>
        @empty
            <tr><td colspan="5">No appointments today.</td></tr>
        @endforelse
    </x-ui.table>
</x-ui.card>
