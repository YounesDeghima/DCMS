@extends('layouts.app')

@section('content')
    <div class="grid items-start gap-4 xl:grid-cols-2">
        <x-ui.card>
            <x-ui.card.title class="mb-0">My weekly hours</x-ui.card.title>
            <p class="text-sm text-gray-500">Ask the admin if something needs to change.</p>
            <x-ui.table>
                <x-slot:head><th>Day</th><th>Hours</th></x-slot:head>
                @foreach (config('clinic.open_days') as $day)
                    <tr>
                        <td>{{ ucfirst($day) }}</td>
                        <td>{{ $shifts->get($day, collect())->map(fn ($s) => substr($s->start_time, 0, 5).'–'.substr($s->end_time, 0, 5))->join(', ') ?: 'Not working' }}</td>
                    </tr>
                @endforeach
            </x-ui.table>
        </x-ui.card>
        <x-ui.card>
            <x-ui.card.title class="mb-0">My days off</x-ui.card.title>
            @forelse ($timeOff as $off)
                <p class="text-sm text-gray-700 dark:text-gray-300">{{ $off->starts_at->format('d M') }} – {{ $off->ends_at->format('d M Y') }} {{ $off->reason }}</p>
            @empty
                <p class="text-sm text-gray-500">No days off planned.</p>
            @endforelse
        </x-ui.card>
    </div>
@endsection
