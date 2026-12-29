@props(['treatments'])
<x-ui.card>
    <x-ui.card.title class="mb-0">My unfinished treatments ({{ $treatments->count() }})</x-ui.card.title>
    <x-ui.table>
        <x-slot:head><th>Patient</th><th>Treatment</th></x-slot:head>
        @forelse ($treatments as $t)
            <tr><td><a class="text-brand-500" href="{{ route('patients.show', $t->patient) }}">{{ $t->patient->full_name }}</a></td><td>{{ $t->service?->name }}</td></tr>
        @empty
            <tr><td colspan="2">All treatments are finished.</td></tr>
        @endforelse
    </x-ui.table>
</x-ui.card>
