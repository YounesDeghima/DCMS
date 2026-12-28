@extends('layouts.app')

@section('content')
    <x-clinic.flash />
    <x-ui.card class="max-w-2xl">
        <x-ui.card.title class="mb-0">{{ $appointment->patient->full_name }}</x-ui.card.title>
        <p class="text-sm text-gray-500">Booked for {{ $appointment->starts_at->format('D d M Y H:i') }}</p>

        <form method="POST" action="{{ route('appointments.save', $appointment) }}" class="grid gap-3 sm:grid-cols-2">
            @csrf @method('PUT')
            <x-clinic.field label="Dentist">
                <x-ui.native-select name="dentist_id">
                    @foreach ($dentists as $dentist)
                        <option value="{{ $dentist->id }}" @selected($dentist->id == old('dentist_id', $appointment->dentist_id))>{{ $dentist->name }}</option>
                    @endforeach
                </x-ui.native-select>
            </x-clinic.field>
            <x-clinic.field label="Service">
                <x-ui.native-select name="service_id">
                    @foreach ($services as $service)
                        <option value="{{ $service->id }}" @selected($service->id == old('service_id', $appointment->service_id))>{{ $service->name }} ({{ $service->duration }} min)</option>
                    @endforeach
                </x-ui.native-select>
            </x-clinic.field>
            <x-clinic.field label="Status">
                <x-ui.native-select name="status">
                    @foreach (['pending', 'confirmed', 'checked_in', 'completed', 'cancelled', 'no_show'] as $status)
                        <option value="{{ $status }}" @selected($status === old('status', $appointment->status))>{{ ucfirst(str_replace('_', ' ', $status)) }}</option>
                    @endforeach
                </x-ui.native-select>
            </x-clinic.field>
            <x-clinic.field label="Notes">
                <x-ui.input name="notes" maxlength="255" value="{{ old('notes', $appointment->notes) }}" />
            </x-clinic.field>
            <details class="sm:col-span-2">
                <summary class="cursor-pointer text-brand-500">Change day and time</summary>
                <x-clinic.slot-picker class="mt-3" dentist-field="dentist_id" name="starts_at" date-name="new_date" :ignore="$appointment->id" :required="false" />
            </details>
            <x-ui.button type="submit" class="sm:col-span-2">Save changes</x-ui.button>
        </form>
    </x-ui.card>
@endsection
