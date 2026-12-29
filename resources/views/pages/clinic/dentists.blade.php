@extends('layouts.app')

@section('content')
    <x-clinic.flash />

    @php
        $input = 'h-11 rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';

        $rows = $dentists->map(fn ($dentist) => [
            'dentist' => $dentist,
            'name' => mb_strtolower($dentist->name),
            'specialty' => $dentist->specialty,
            'days' => $dentist->workingHours->pluck('weekday')->unique()->values()->all(),
        ]);
    @endphp

    <div x-data="{
            search: '',
            specialty: '',
            day: '',
            rows: @js($rows->map(fn ($r) => ['name' => $r['name'], 'specialty' => $r['specialty'], 'days' => $r['days']])->values()),
            matches(row) {
                return row.name.includes(this.search.trim().toLowerCase())
                    && (this.specialty === '' || row.specialty === this.specialty)
                    && (this.day === '' || row.days.map(String).includes(this.day));
            },
        }">
        <x-ui.card>
            <x-ui.card.title class="mb-0">Dentists</x-ui.card.title>

            <div class="flex flex-wrap gap-3">
                <input type="search" x-model="search" placeholder="Search name" aria-label="Name" class="{{ $input }}">

                <select x-model="specialty" aria-label="Specialty" class="{{ $input }}">
                    <option value="">All specialties</option>
                    @foreach (config('clinic.specialties') as $specialty)
                        <option value="{{ $specialty }}">{{ ucfirst(str_replace('_', ' ', $specialty)) }}</option>
                    @endforeach
                </select>

                <select x-model="day" aria-label="Working day" class="{{ $input }}">
                    <option value="">Any day</option>
                    @foreach ($rows->pluck('days')->flatten()->unique() as $day)
                        <option value="{{ $day }}">{{ ucfirst($day) }}</option>
                    @endforeach
                </select>

                <x-ui.button type="button" variant="outline" @click="search = ''; specialty = ''; day = ''">Clear</x-ui.button>
            </div>

            <x-ui.table>
                <x-slot:head><th>Name</th><th>Specialty</th><th>Working days</th></x-slot:head>
                @forelse ($rows as $row)
                    <tr x-show="matches(rows[{{ $loop->index }}])">
                        <td><a class="font-medium text-brand-500" href="{{ route('dentists.show', $row['dentist']) }}">{{ $row['dentist']->name }}</a></td>
                        <td>{{ str_replace('_', ' ', $row['specialty']) }}</td>
                        <td>{{ collect($row['days'])->map(fn ($d) => ucfirst(substr($d, 0, 3)))->join(', ') ?: 'No hours set' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3">No dentist profiles yet.</td></tr>
                @endforelse
                @if ($rows->isNotEmpty())
                    <tr x-show="!rows.some(row => matches(row))" style="display: none;">
                        <td colspan="3">No dentists match.</td>
                    </tr>
                @endif
            </x-ui.table>
        </x-ui.card>
    </div>

    @foreach ($withoutProfile as $user)
        <x-ui.card class="mt-4">
            <p class="text-sm text-gray-700 dark:text-gray-300">{{ $user->first_name }} {{ $user->last_name }} has the dentist role but no profile, so cannot be booked.</p>
            <livewire:post.dentist-create :user-id="$user->id" :key="'create-'.$user->id" />
        </x-ui.card>
    @endforeach
@endsection
