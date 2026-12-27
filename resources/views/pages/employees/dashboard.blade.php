@extends('layouts.app')

@section('content')
    @php($da = config('clinic.currency'))

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @if ($role === 'receptionist')
            <x-clinic.dashboard.stat label="Pending requests" :value="$pendingCount" :href="route('requests.index')" />
            <x-clinic.dashboard.stat label="Treatments to bill" :value="$unbilledCount" :href="route('billing')" />
            <x-clinic.dashboard.stat label="Still to be paid" :value="number_format($owed).' '.$da" :href="route('billing')" />
            <x-clinic.dashboard.stat label="Received today" :value="number_format($receivedToday).' '.$da" />
        @elseif ($role === 'admin')
            <x-clinic.dashboard.stat label="Patients" :value="$patientCount" :href="route('patients')" />
            <x-clinic.dashboard.stat label="Pending requests" :value="$pendingCount" :href="route('requests.index')" />
            <x-clinic.dashboard.stat label="Still to be paid" :value="number_format($owed).' '.$da" :href="route('billing')" />
            <x-clinic.dashboard.stat label="Income this month" :value="number_format($monthIncome).' '.$da" />
        @endif
    </div>

    <div class="mt-4 grid items-start gap-4 xl:grid-cols-2">
        @if ($role === 'dentist')
            <x-clinic.dashboard.next-patient :appointment="$next" />
        @endif

        <x-clinic.dashboard.today :appointments="$today" :show-dentist="$role !== 'dentist'" />

        @if ($role === 'dentist')
            <x-clinic.dashboard.open-treatments :treatments="$openTreatments" />
        @elseif (in_array($role, ['admin', 'receptionist']))
            <x-clinic.dashboard.unpaid :invoices="$unpaid" />
        @endif
    </div>

    <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @if ($role === 'receptionist')
            <x-clinic.dashboard.soon title="Calls and reminders" text="Who to call about tomorrow’s visits." />
            <x-clinic.dashboard.soon title="Waiting room" text="Who has arrived and who is next." />
        @elseif ($role === 'dentist')
            <x-clinic.dashboard.soon title="Prescriptions" text="Write and print prescriptions." />
            <x-clinic.dashboard.soon title="Lab work" text="Follow crowns and braces sent to the lab." />
        @elseif ($role === 'admin')
            <x-clinic.dashboard.soon title="Services, dentists and hours" text="Manage what can be booked, and when." />
            <x-clinic.dashboard.soon title="Low stock" text="Items that need reordering." />
            <x-clinic.dashboard.soon title="Reports" text="Visits and income over time." />
        @endif
    </div>
@endsection
