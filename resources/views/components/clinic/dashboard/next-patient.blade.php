@props(['appointment'])
<x-ui.card class="gap-2">
    <x-ui.card.title class="mb-0">Next patient</x-ui.card.title>
    @if ($appointment)
        <a class="font-medium text-brand-500" href="{{ route('patients.show', $appointment->patient) }}">{{ $appointment->patient->full_name }}</a>
        <div class="text-sm text-gray-700 dark:text-gray-300">
            <p>{{ $appointment->starts_at->format('H:i') }} · {{ $appointment->service->name }}</p>
            <p>Allergies: {{ $appointment->patient->allergies ?: 'none recorded' }}</p>
            <p>Notes: {{ $appointment->patient->medical_notes ?: 'none recorded' }}</p>
        </div>
    @else
        <p class="text-sm text-gray-500">No more patients today.</p>
    @endif
</x-ui.card>
