@extends('layouts.app')

@section('content')
    <x-clinic.flash />
    @php($role = auth()->user()->role)
    @php($medical = in_array($role, ['admin', 'dentist']))
    @php($front = in_array($role, ['admin', 'receptionist']))

    @php($next = $patient->appointments->where('starts_at', '>', now())->whereIn('status', ['confirmed', 'checked_in'])->sortBy('starts_at')->first())
    @php($last = $patient->appointments->firstWhere('status', 'completed'))
    <div x-data="{ tab: $persist('overview').as('patient-tab-{{ $patient->id }}') }" class="space-y-4 text-gray-700 dark:text-gray-300">
    <x-ui.card>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <x-ui.card.title class="mb-0">{{ $patient->full_name }}</x-ui.card.title>
                <p class="text-sm text-gray-500">{{ $patient->phone_number }}{{ $patient->birth_date ? ' · '.$patient->birth_date->age.' years' : '' }}</p>
            </div>
            @if ($role === 'dentist')
                <a href="{{ route('dentist.patient', $patient) }}" class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white">Open work screen</a>
            @endif
        </div>
        @if ($medical && $patient->allergies)
            <p class="rounded-lg bg-red-50 p-3 text-sm font-medium text-red-600 dark:bg-red-500/10">Allergies: {{ $patient->allergies }}</p>
        @endif
        <div class="flex flex-wrap gap-2 text-sm">
            @foreach (['overview' => 'Overview', 'visits' => 'Visits and treatments'] + ($medical ? ['teeth' => 'Teeth', 'notes' => 'Notes and prescriptions', 'files' => 'Files and photos'] : []) as $key => $label)
                <button type="button" @click="tab = '{{ $key }}'" :class="tab === '{{ $key }}' && 'bg-brand-500 text-white'" class="rounded-lg px-3 py-1.5 font-medium">{{ $label }}</button>
            @endforeach
        </div>
    </x-ui.card>

    <div x-show="tab === 'overview'" class="space-y-4">
        <div class="grid gap-4 md:grid-cols-3">
            @foreach (['Next appointment' => $next ? $next->starts_at->format('d M Y H:i').' · '.$next->service->name : 'None booked', 'Last visit' => $last ? $last->starts_at->format('d M Y').' · '.$last->service->name : 'No finished visit', 'Unfinished treatments' => $patient->treatments->where('status', 'in_progress')->map(fn ($x) => $x->service?->name)->join(', ') ?: 'None'] as $label => $value)
                <x-ui.card><p class="text-sm text-gray-500">{{ $label }}</p><p class="font-medium">{{ $value }}</p></x-ui.card>
            @endforeach
        </div>
    <div class="grid gap-4 lg:grid-cols-2">
        <x-ui.card>
            <x-ui.card.title class="mb-0">{{ $patient->full_name }}</x-ui.card.title>
            <p class="text-sm text-gray-500 dark:text-gray-400">
                {{ $patient->phone_number }}<br>
                Born {{ $patient->birth_date?->format('d M Y') ?? 'not recorded yet' }} · {{ $patient->gender ?? 'gender not recorded' }}<br>
                {{ $patient->address ?: 'No address yet' }}
            </p>
            <a class="text-sm text-brand-500" href="{{ route('patients') }}">Complete details in Patients</a>

            @if ($front && ! $patient->user)
                <form method="POST" action="{{ route('patients.account', $patient) }}" class="flex gap-2">
                    @csrf
                    <x-ui.input type="email" name="email" value="{{ $patient->email }}" placeholder="Email for the account" required />
                    <x-ui.button type="submit" size="lg">Create account</x-ui.button>
                </form>
            @elseif ($patient->user)
                <p class="text-sm text-gray-500">Has an account: {{ $patient->user->email }}</p>
            @endif

            @if ($front)
                <form method="POST" action="{{ route('visits.store', $patient) }}" class="grid gap-3 sm:grid-cols-2">
                    @csrf
                    <x-clinic.field label="Service">
                        <x-ui.native-select name="service_id">
                            @foreach ($services as $service) <option value="{{ $service->id }}">{{ $service->name }}</option> @endforeach
                        </x-ui.native-select>
                    </x-clinic.field>
                    <x-clinic.field label="Dentist">
                        <x-ui.native-select name="dentist_id">
                            @foreach ($dentists as $dentist) <option value="{{ $dentist->id }}">{{ $dentist->name }}</option> @endforeach
                        </x-ui.native-select>
                    </x-clinic.field>
                    <x-clinic.slot-picker class="sm:col-span-2" dentist-field="dentist_id" name="starts_at" />
                    <x-ui.button type="submit" size="lg" class="sm:col-span-2">Book visit</x-ui.button>
                </form>
            @endif
        </x-ui.card>

        @if ($medical)
            <x-ui.card>
                <x-ui.card.title class="mb-0">Medical record</x-ui.card.title>
                <form method="POST" action="{{ route('patients.medical', $patient) }}" class="flex flex-col gap-3">
                    @csrf @method('PUT')
                    <x-clinic.field label="Allergies"><x-ui.textarea name="allergies" maxlength="255">{{ $patient->allergies }}</x-ui.textarea></x-clinic.field>
                    <x-clinic.field label="Notes"><x-ui.textarea name="medical_notes" maxlength="255">{{ $patient->medical_notes }}</x-ui.textarea></x-clinic.field>
                    <x-ui.button type="submit" class="self-start">Save</x-ui.button>
                </form>

            </x-ui.card>
        @endif
    </div>

    </div>

    <div x-show="tab === 'visits'" x-cloak class="space-y-4">
    <x-ui.card >
        <x-ui.card.title class="mb-0">Treatments</x-ui.card.title>
        <x-ui.table>
            <x-slot:head><th>Treatment</th><th>Visits</th><th>Price</th><th>Status</th><th></th></x-slot:head>
            @forelse ($patient->treatments as $treatment)
                <tr>
                    <td>{{ $treatment->service?->name }} @if ($treatment->is_urgent) <x-ui.badge size="sm" color="error">Urgent</x-ui.badge> @endif
                        @if ($medical && $treatment->notes) <br><span class="text-gray-500">{{ $treatment->notes }}</span> @endif</td>
                    <td>{{ $treatment->visits->map(fn ($v) => $v->starts_at->format('d M'))->join(', ') }}</td>
                    <td>{{ number_format($treatment->price) }} {{ config('clinic.currency') }}</td>
                    <td><x-clinic.status :status="$treatment->status" /></td>
                    <td>
                        @if ($medical && $treatment->status !== 'done')
                            <form method="POST" action="{{ route('treatments.update', $treatment) }}" class="flex gap-2">
                                @csrf @method('PATCH')
                                <x-ui.native-select name="appointment_id" aria-label="Visit">
                                    <option value="">Add a visit…</option>
                                    @foreach ($openVisits as $visit) <option value="{{ $visit->id }}">{{ $visit->starts_at->format('d M H:i') }}</option> @endforeach
                                </x-ui.native-select>
                                <x-ui.button type="submit" variant="outline" size="lg">Save</x-ui.button>
                                <x-ui.button type="submit" name="status" value="done" size="lg">Done</x-ui.button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5">No treatments yet.</td></tr>
            @endforelse
        </x-ui.table>

        @if ($medical && $openVisits->isNotEmpty())
            <form method="POST" action="{{ route('treatments.store', $patient) }}" class="grid items-end gap-3 md:grid-cols-5">
                @csrf
                <x-clinic.field label="Visit">
                    <x-ui.native-select name="appointment_id">
                        @foreach ($openVisits as $visit) <option value="{{ $visit->id }}">{{ $visit->starts_at->format('d M H:i') }}</option> @endforeach
                    </x-ui.native-select>
                </x-clinic.field>
                <x-clinic.field label="Treatment">
                    <x-ui.native-select name="service_id">
                        @foreach ($services as $service) <option value="{{ $service->id }}">{{ $service->name }} ({{ number_format($service->price) }})</option> @endforeach
                    </x-ui.native-select>
                </x-clinic.field>
                <x-clinic.field label="Notes"><x-ui.input name="notes" maxlength="255" /></x-clinic.field>
                <label class="flex h-11 items-center gap-2 text-sm text-gray-700 dark:text-gray-300"><input type="checkbox" name="is_urgent" value="1"> Urgent (not booked)</label>
                <x-ui.button type="submit" size="lg">Add treatment</x-ui.button>
            </form>
        @endif
    </x-ui.card>

    <x-ui.card >
        <x-ui.card.title class="mb-0">Visits</x-ui.card.title>
        <x-ui.table>
            <x-slot:head><th>When</th><th>For</th><th>Dentist</th><th>Status</th></x-slot:head>
            @foreach ($patient->appointments as $appointment)
                <tr><td>{{ $appointment->starts_at->format('d M Y H:i') }}</td><td>{{ $appointment->service->name }}</td><td>{{ $appointment->dentist->name }}</td><td><x-clinic.status :status="$appointment->status" /></td></tr>
            @endforeach
        </x-ui.table>
    </x-ui.card>
    </div>

    @if ($medical)
        <div x-show="tab === 'teeth'" x-cloak><livewire:post.tooth-chart :patient="$patient" /></div>
        <div x-show="tab === 'notes'" x-cloak><livewire:post.patient-notes :patient="$patient" /></div>
        <div x-show="tab === 'files'" x-cloak><livewire:post.patient-files :patient="$patient" /></div>
    @endif
    </div>
@endsection
