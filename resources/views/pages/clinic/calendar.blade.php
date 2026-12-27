@extends('layouts.app')

@section('content')
    <x-ui.card>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <x-ui.card.title class="mb-0">{{ $month->format('F Y') }}</x-ui.card.title>
            <div class="flex gap-4 text-sm text-brand-500">
                <a href="{{ route('calendar', ['month' => $month->copy()->subMonthNoOverflow()->format('Y-m')]) }}">Previous</a>
                <a href="{{ route('calendar') }}">This month</a>
                <a href="{{ route('calendar', ['month' => $month->copy()->addMonthNoOverflow()->format('Y-m')]) }}">Next</a>
            </div>
        </div>

        <div class="overflow-x-auto">
            <div class="grid min-w-[700px] grid-cols-7 gap-1 text-sm">
                @foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $name)
                    <div class="p-2 font-medium text-gray-500">{{ $name }}</div>
                @endforeach
                @for ($day = $from->copy(); $day <= $to; $day->addDay())
                    <div @class(['min-h-24 rounded-lg border p-2', 'border-brand-500' => $day->isToday(), 'border-gray-200 dark:border-gray-800' => ! $day->isToday(), 'opacity-40' => ! $day->isSameMonth($month)])>
                        <a class="font-medium text-gray-700 dark:text-gray-300" href="{{ route('schedule', ['date' => $day->toDateString()]) }}">{{ $day->day }}</a>
                        @foreach ($days->get($day->toDateString(), []) as $a)
                            <a class="block truncate text-xs text-brand-500" href="{{ route('patients.show', $a->patient) }}">{{ $a->starts_at->format('H:i') }} {{ $a->patient->full_name }}</a>
                        @endforeach
                    </div>
                @endfor
            </div>
        </div>
    </x-ui.card>
@endsection
