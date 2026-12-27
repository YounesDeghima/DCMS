@extends('layouts.app')

@section('content')
    <x-clinic.flash />
    @php($role = auth()->user()->role)
    @php($medical = in_array($role, ['admin', 'dentist']))
    @php($front = in_array($role, ['admin', 'receptionist']))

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
                    <x-clinic.field label="Day and time"><x-ui.input type="datetime-local" name="starts_at" required /></x-clinic.field>
                    <x-ui.button type="submit" size="lg" class="self-end">Book visit</x-ui.button>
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

                <p class="text-sm font-medium text-gray-700 dark:text-gray-300">Radiographs and files</p>
                @forelse ($patient->files as $file)
                    <a class="text-sm text-brand-500" href="{{ route('files.download', $file) }}">{{ $file->name }}</a>
                @empty
                    <p class="text-sm text-gray-500">No files yet.</p>
                @endforelse
                <form method="POST" action="{{ route('files.store', $patient) }}" enctype="multipart/form-data" class="flex gap-2">
                    @csrf
                    <x-ui.input type="file" name="file" accept=".jpg,.jpeg,.png,.pdf" required />
                    <x-ui.button type="submit" size="lg">Upload</x-ui.button>
                </form>
            </x-ui.card>
        @endif
    </div>

    <x-ui.card class="mt-4">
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

    <x-ui.card class="mt-4">
        <x-ui.card.title class="mb-0">Visits</x-ui.card.title>
        <x-ui.table>
            <x-slot:head><th>When</th><th>For</th><th>Dentist</th><th>Status</th></x-slot:head>
            @foreach ($patient->appointments as $appointment)
                <tr><td>{{ $appointment->starts_at->format('d M Y H:i') }}</td><td>{{ $appointment->service->name }}</td><td>{{ $appointment->dentist->name }}</td><td><x-clinic.status :status="$appointment->status" /></td></tr>
            @endforeach
        </x-ui.table>
    </x-ui.card>
@endsection
