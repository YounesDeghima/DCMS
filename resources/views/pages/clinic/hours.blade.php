@extends('layouts.app')

@section('content')
    <x-clinic.flash />

    <div class="grid items-start gap-4 xl:grid-cols-2">
        <x-ui.card>
            <x-ui.card.title class="mb-0">My weekly hours</x-ui.card.title>
            <p class="text-sm text-gray-500 dark:text-gray-400">Leave a day empty if you don’t work. Use the second shift for after a break.</p>
            <form method="POST" action="{{ route('hours.update') }}" class="flex flex-col gap-4">
                @csrf @method('PUT')
                @foreach (config('clinic.open_days') as $day)
                    <fieldset class="flex flex-col gap-2 border-b border-gray-100 pb-3 dark:border-gray-800">
                        <legend class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ ucfirst($day) }}</legend>
                        @foreach ([0 => 'First shift', 1 => 'Second shift'] as $i => $label)
                            @php($shift = $shifts->get($day, collect())->values()->get($i))
                            <div class="flex items-center gap-2 text-sm text-gray-500">
                                <span class="w-24 shrink-0">{{ $label }}</span>
                                <x-ui.input type="time" name="hours[{{ $day }}][{{ $i }}][start]" value="{{ old('_token') ? old('hours.'.$day.'.'.$i.'.start') : substr($shift->start_time ?? '', 0, 5) }}" aria-label="{{ ucfirst($day) }} {{ $label }} start" />
                                <span>to</span>
                                <x-ui.input type="time" name="hours[{{ $day }}][{{ $i }}][end]" value="{{ old('_token') ? old('hours.'.$day.'.'.$i.'.end') : substr($shift->end_time ?? '', 0, 5) }}" aria-label="{{ ucfirst($day) }} {{ $label }} end" />
                            </div>
                        @endforeach
                    </fieldset>
                @endforeach
                <x-ui.button type="submit" class="self-start">Save hours</x-ui.button>
            </form>
        </x-ui.card>

        <x-ui.card>
            <x-ui.card.title class="mb-0">Days off</x-ui.card.title>
            <form method="POST" action="{{ route('hours.off.store') }}" class="grid gap-3 sm:grid-cols-2">
                @csrf
                <x-clinic.field label="From"><x-ui.input type="date" name="starts_at" min="{{ today()->toDateString() }}" required /></x-clinic.field>
                <x-clinic.field label="Until (included)"><x-ui.input type="date" name="ends_at" min="{{ today()->toDateString() }}" required /></x-clinic.field>
                <x-clinic.field label="Reason (optional)" class="sm:col-span-2"><x-ui.input name="reason" maxlength="255" /></x-clinic.field>
                <x-ui.button type="submit" class="sm:col-span-2">Add days off</x-ui.button>
            </form>

            @forelse ($timeOff as $off)
                <form method="POST" action="{{ route('hours.off.destroy') }}" class="flex items-center justify-between gap-2 text-sm text-gray-700 dark:text-gray-300">
                    @csrf @method('DELETE')
                    <input type="hidden" name="starts_at" value="{{ $off->starts_at->toDateString() }}">
                    <input type="hidden" name="ends_at" value="{{ $off->ends_at->toDateString() }}">
                    <span>{{ $off->starts_at->format('d M') }} – {{ $off->ends_at->format('d M Y') }} {{ $off->reason }}</span>
                    <x-ui.button type="submit" variant="outline" size="xs">Remove</x-ui.button>
                </form>
            @empty
                <p class="text-sm text-gray-500">No days off planned.</p>
            @endforelse
        </x-ui.card>
    </div>
@endsection
