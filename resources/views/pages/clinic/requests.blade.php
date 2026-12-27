@extends('layouts.app')

@section('content')
    <x-clinic.flash />
    <h1 class="mb-4 text-xl font-semibold text-gray-800 dark:text-white/90">Booking requests</h1>

    <div class="grid gap-4 lg:grid-cols-2">
        @forelse ($requests as $booking)
            <x-ui.card>
                <div>
                    <x-ui.card.title>{{ $booking->first_name }} {{ $booking->last_name }}</x-ui.card.title>
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        Call <a class="text-brand-500" href="tel:{{ $booking->phone_number }}">{{ $booking->phone_number }}</a>
                        · {{ $booking->service->name }} ({{ $booking->service->duration }} min)<br>
                        Wants {{ $booking->preferred_date->format('D d M Y') }} with {{ $booking->requestedDentist?->name ?? 'the first available dentist' }}
                        @if ($booking->notes) <br>“{{ $booking->notes }}” @endif
                    </p>
                </div>

                <form method="POST" action="{{ route('requests.approve', $booking) }}" class="grid gap-3 sm:grid-cols-2">
                    @csrf
                    <x-clinic.field label="Dentist">
                        <x-ui.native-select name="dentist_id" required>
                            @foreach ($dentists as $dentist)
                                <option value="{{ $dentist->id }}" @selected($dentist->id === $booking->requested_dentist_id)>{{ $dentist->name }}</option>
                            @endforeach
                        </x-ui.native-select>
                    </x-clinic.field>
                    <x-clinic.field label="Day and time">
                        <x-ui.input type="datetime-local" name="starts_at" value="{{ $booking->preferred_date->format('Y-m-d') }}T09:00" required />
                    </x-clinic.field>
                    <x-clinic.field label="Patient record" class="sm:col-span-2">
                        <x-ui.native-select name="patient_id">
                            <option value="">Create a new patient</option>
                            @foreach ($matches->get($booking->phone_number, []) as $patient)
                                <option value="{{ $patient->id }}">Existing: {{ $patient->full_name }} (same phone, please confirm)</option>
                            @endforeach
                        </x-ui.native-select>
                    </x-clinic.field>
                    <x-ui.button type="submit" class="sm:col-span-2">Approve after calling</x-ui.button>
                </form>

                <form method="POST" action="{{ route('requests.reject', $booking) }}" class="flex gap-2">
                    @csrf
                    <x-ui.input name="reject_reason" placeholder="Reason for rejecting" required />
                    <x-ui.button type="submit" variant="destructive" size="lg">Reject</x-ui.button>
                </form>
            </x-ui.card>
        @empty
            <p class="text-sm text-gray-500 dark:text-gray-400">No pending requests.</p>
        @endforelse
    </div>
    <div class="mt-4">{{ $requests->links() }}</div>
@endsection
