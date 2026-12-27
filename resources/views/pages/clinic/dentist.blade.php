@extends('layouts.app')

@section('content')
    <x-clinic.flash />

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-gray-800 dark:text-white/90">{{ $dentist->name }}</h1>
            <p class="text-sm text-gray-500">{{ str_replace('_', ' ', $dentist->specialty) }} · {{ $dentist->user->phone_number }} · {{ $dentist->user->email }}</p>
        </div>
        <div class="flex gap-2">
            <x-ui.button as="a" size="sm" variant="{{ $period === 'month' ? 'default' : 'outline' }}" href="{{ route('dentists.show', [$dentist, 'period' => 'month']) }}">This month</x-ui.button>
            <x-ui.button as="a" size="sm" variant="{{ $period === 'all' ? 'default' : 'outline' }}" href="{{ route('dentists.show', $dentist) }}">All time</x-ui.button>
        </div>
    </div>

    <div class="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($stats as $label => $value)
            <x-clinic.dashboard.stat :label="$label" :value="$value" />
        @endforeach
    </div>

    @include('pages.clinic.dentist-hours-form')

    <x-ui.card class="mt-4">
        <x-ui.card.title class="mb-0">Next appointments</x-ui.card.title>
        <x-ui.table>
            <x-slot:head><th>When</th><th>Patient</th><th>For</th></x-slot:head>
            @forelse ($upcoming as $a)
                <tr><td>{{ $a->starts_at->format('D d M H:i') }}</td><td><a class="text-brand-500" href="{{ route('patients.show', $a->patient) }}">{{ $a->patient->full_name }}</a></td><td>{{ $a->service->name }}</td></tr>
            @empty
                <tr><td colspan="3">Nothing booked.</td></tr>
            @endforelse
        </x-ui.table>
    </x-ui.card>
@endsection
