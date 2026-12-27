@extends('layouts.app')

@section('content')
    <x-clinic.flash />

    <x-ui.card>
        <x-ui.card.title class="mb-0">Dentists</x-ui.card.title>
        <x-ui.table>
            <x-slot:head><th>Name</th><th>Specialty</th><th>Working days</th></x-slot:head>
            @forelse ($dentists as $dentist)
                <tr>
                    <td><a class="font-medium text-brand-500" href="{{ route('dentists.show', $dentist) }}">{{ $dentist->name }}</a></td>
                    <td>{{ str_replace('_', ' ', $dentist->specialty) }}</td>
                    <td>{{ $dentist->workingHours->pluck('weekday')->unique()->map(fn ($d) => ucfirst(substr($d, 0, 3)))->join(', ') ?: 'No hours set' }}</td>
                </tr>
            @empty
                <tr><td colspan="3">No dentist profiles yet.</td></tr>
            @endforelse
        </x-ui.table>
    </x-ui.card>

    @foreach ($withoutProfile as $user)
        <x-ui.card class="mt-4">
            <p class="text-sm text-gray-700 dark:text-gray-300">{{ $user->first_name }} {{ $user->last_name }} has the dentist role but no profile, so cannot be booked.</p>
            <form method="POST" action="{{ route('dentists.store') }}" class="flex flex-wrap gap-2">
                @csrf
                <input type="hidden" name="user_id" value="{{ $user->id }}">
                <x-ui.native-select name="specialty" class="max-w-xs" aria-label="Specialty">
                    @foreach (config('clinic.specialties') as $specialty) <option value="{{ $specialty }}">{{ str_replace('_', ' ', $specialty) }}</option> @endforeach
                </x-ui.native-select>
                <x-ui.button type="submit" size="lg">Create profile</x-ui.button>
            </form>
        </x-ui.card>
    @endforeach
@endsection
