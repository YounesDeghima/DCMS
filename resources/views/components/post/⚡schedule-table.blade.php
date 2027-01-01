<?php

use App\Models\Appointment;
use App\Models\BookingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public string $title = 'Schedule';

    #[Url]
    public string $date = '';

    #[Url]
    public string $view = '';

    public string $notice = '';

    public function boot(): void
    {
        abort_unless(in_array(Auth::user()?->role, ['admin', 'dentist', 'receptionist', 'assistant', 'patient'], true), 403);
    }

    private function isPatient(): bool
    {
        return Auth::user()->role === 'patient';
    }

    public function mount(): void
    {
        $this->date = $this->day->toDateString();
    }

    public function updatedDate(): void
    {
        $this->view = '';
        unset($this->day, $this->appointments);
    }

    public function toggleView(): void
    {
        $this->view = $this->view === 'upcoming' ? '' : 'upcoming';
        $this->date = today()->toDateString();
        unset($this->day, $this->appointments);
    }

    #[Computed]
    public function day(): Carbon
    {
        return rescue(fn () => Carbon::parse($this->date ?: today()), today(), false);
    }

    #[On('appointment-saved')]
    public function refreshAfterEdit(string $message): void
    {
        $this->notice = $message;
        unset($this->appointments);
    }

    public function undoComplete(int $id): void
    {
        $role = Auth::user()->role;
        abort_unless(in_array($role, ['admin', 'dentist'], true), 403);

        DB::transaction(function () use ($id, $role) {
            $appointment = Appointment::query()
                ->when($role === 'dentist', fn ($q) => $q->whereRelation('dentist', 'user_id', Auth::id()))
                ->where('status', 'completed')
                ->lockForUpdate()
                ->findOrFail($id);

            $appointment->update(['status' => 'confirmed']);
            $appointment->removeRecordedTreatment();
        });


        unset($this->appointments);
        $this->dispatch('appointments-changed');
    }

    // Copy the filters from your current controller here
    #[Computed]
    public function appointments()
    {
        return Appointment::with(['patient', 'service', 'dentist'])
            ->when(Auth::user()->role === 'dentist', fn ($q) => $q->whereRelation('dentist', 'user_id', Auth::id()))
            // Patients only ever get their own upcoming appointments, whatever the URL says
            ->when($this->isPatient(), fn ($q) => $q->whereRelation('patient', 'user_id', Auth::id()))
            ->when(
                $this->isPatient() || $this->view === 'upcoming',
                fn ($q) => $q->where('starts_at', '>=', now()),
                fn ($q) => $q->whereDate('starts_at', $this->day),
            )
            ->orderBy('starts_at')
            ->get();
    }
    public function setStatus(int $id, string $status): void
    {
        abort_unless(in_array($status, ['checked_in', 'no_show', 'cancelled', 'completed'], true), 422);

        $role = Auth::user()->role;
        // Patients can only cancel
        abort_if($role === 'patient' && $status !== 'cancelled', 403);
        // Dentists can only complete appointments
        abort_if($role === 'dentist' && $status !== 'completed', 403);

        DB::transaction(function () use ($id, $status, $role) {
            $appointment = Appointment::query()
                ->when($role === 'dentist', fn ($q) => $q->whereRelation('dentist', 'user_id', Auth::id()))
                // Patients: only their own, not started and not checked in
                ->when($role === 'patient', fn ($q) => $q
                    ->whereRelation('patient', 'user_id', Auth::id())
                    ->where('starts_at', '>', now())
                    ->where('status', '!=', 'checked_in'))
                ->whereIn('status', ['confirmed', 'checked_in', 'pending'])
                ->lockForUpdate()
                ->findOrFail($id);

            $appointment->update(['status' => $status]);

            if ($status === 'completed') {
                $appointment->recordTreatment();
            }
        });

        unset($this->appointments);
        $this->dispatch('appointments-changed');
    }
    public function rewind(int $id): void
    {
        abort_unless(in_array(Auth::user()->role, ['admin', 'receptionist'], true), 403);

        DB::transaction(function () use ($id) {
            $appointment = Appointment::with('patient')
                ->whereIn('status', ['confirmed', 'pending'])
                ->lockForUpdate()
                ->findOrFail($id);

            $booking = BookingRequest::where('appointment_id', $appointment->id)->first();

            if ($booking) {
                $booking->update(['status' => 'pending', 'appointment_id' => null, 'handled_by' => null]);
            } else {
                // Booked at the clinic, so there is no request to reopen
                BookingRequest::create([
                    'first_name' => $appointment->patient->first_name,
                    'last_name' => $appointment->patient->last_name,
                    'phone_number' => $appointment->patient->phone_number,
                    'email' => $appointment->patient->email,
                    'service_id' => $appointment->service_id,
                    'requested_dentist_id' => $appointment->dentist_id,
                    'preferred_date' => $appointment->starts_at->toDateString(),
                    'preferred_time' => $appointment->starts_at->format('H:i'),
                    'notes' => $appointment->notes,
                    'status' => 'pending',
                ]);
            }

            // Cancelled, not deleted: keeps the history and frees the time slot
            $appointment->update(['status' => 'cancelled']);
        });

        unset($this->appointments);
        $this->dispatch('appointments-changed');
    }

};
?>

@php
    $isPatient = auth()->user()->role === 'patient';
    $upcoming = $isPatient || $view === 'upcoming';
    $front = ! $isPatient && auth()->user()->role !== 'dentist';
    $canEdit = in_array(auth()->user()->role, ['admin', 'receptionist'], true);
@endphp

<div x-data="{
        time: '', patient: '', service: '', dentist: '', status: '',
        matches(r) {
            return (this.time === '' || r.time === this.time)
                && r.name.includes(this.patient.trim().toLowerCase())
                && (this.service === '' || r.service === this.service)
                && (this.dentist === '' || r.dentist === this.dentist)
                && (this.status === '' || r.status === this.status)
        },
        clear() { this.time = this.patient = this.service = this.dentist = this.status = '' },
    }">
    <x-ui.card>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <x-ui.card.title class="mb-0">{{ $title }} · {{ $upcoming ? 'Upcoming' : $this->day->format('D d M Y') }}</x-ui.card.title>
            @unless ($isPatient)
                <div class="flex items-center gap-2">
                    <div class="w-44">
                        <x-main.forms.form-elements.default-inputs.date-picker-input wire:model.live="date" aria-label="Day" />
                    </div>

                    <button type="button" class="text-sm text-brand-500" wire:click="toggleView">{{ $upcoming ? 'Today' : 'All upcoming' }}</button>
                </div>
            @endunless
        </div>
        @php($select = 'h-11 rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90')

        @if ($notice)
            <p class="mt-3 text-sm text-gray-500" role="status">{{ $notice }}</p>
        @endif

        @unless ($isPatient)
            <div class="my-4 flex flex-wrap gap-3">
                <select x-model="time" aria-label="Time" class="{{ $select }}">
                    <option value="">Any time</option>
                    <option value="morning">Morning</option>
                    <option value="afternoon">Afternoon</option>
                </select>

                <input type="search" x-model="patient" placeholder="Search patient" aria-label="Patient" class="{{ $select }}">

                <select x-model="service" aria-label="For" class="{{ $select }}">
                    <option value="">All services</option>
                    @foreach ($this->appointments->pluck('service')->unique('id')->sortBy('name') as $option)
                        <option value="{{ $option->id }}">{{ $option->name }}</option>
                    @endforeach
                </select>

                <select x-model="dentist" aria-label="Dentist" class="{{ $select }}">
                    <option value="">All dentists</option>
                    @foreach ($this->appointments->pluck('dentist')->unique('id')->sortBy('name') as $option)
                        <option value="{{ $option->id }}">{{ $option->name }}</option>
                    @endforeach
                </select>

                <select x-model="status" aria-label="Status" class="{{ $select }}">
                    <option value="">All statuses</option>
                    @foreach (['pending', 'confirmed', 'checked_in', 'completed', 'no_show', 'cancelled'] as $option)
                        <option value="{{ $option }}">{{ ucfirst(str_replace('_', ' ', $option)) }}</option>
                    @endforeach
                </select>

                <x-ui.button type="button" variant="outline" x-on:click="clear()">Clear</x-ui.button>
            </div>
        @endunless
        <x-ui.table>
            <x-slot:head><th>Time</th>@unless ($isPatient)<th>Patient</th>@endunless<th>For</th><th>Dentist</th><th>Status</th><th>Actions</th></x-slot:head>
            @php($rows = $this->appointments->map(fn ($a) => [
                'id' => $a->id,
                'time' => $a->starts_at->hour < 12 ? 'morning' : 'afternoon',
                'name' => mb_strtolower($a->patient->full_name),
                'service' => (string) $a->service_id,
                'dentist' => (string) $a->dentist_id,
                'status' => $a->status,
            ])->keyBy('id'))
            @forelse ($this->appointments as $appointment)
                <tr wire:key="appointment-{{ $appointment->id }}-{{ $appointment->status }}-{{ $appointment->starts_at->timestamp }}-{{ $appointment->dentist_id }}-{{ $appointment->service_id }}"
                    x-show="matches(@js($rows[$appointment->id]))">
                    <td dir="ltr">@if ($upcoming){{ $appointment->starts_at->format('D d M') }} · @endif{{ $appointment->starts_at->format('H:i') }}–{{ $appointment->ends_at->format('H:i') }}</td>
                    @unless ($isPatient)
                        <td><a class="font-medium text-brand-500" href="{{ route('patients.show', $appointment->patient) }}">{{ $appointment->patient->full_name }}</a></td>
                    @endunless
                    <td>{{ $appointment->service->name }}</td>
                    <td>{{ $appointment->dentist->name }}</td>
                    <td><x-clinic.status :status="$appointment->status" /></td>
                    <td>
                        @if ($isPatient)
                            @if (in_array($appointment->status, ['confirmed', 'pending']))
                                <x-ui.button type="button" size="xs" variant="outline" wire:click="setStatus({{ $appointment->id }}, 'cancelled')"
                                             wire:confirm="Cancel this appointment?">Cancel</x-ui.button>
                            @endif
                        @else
                            <div class="flex flex-wrap gap-2">
                                @if (in_array($appointment->status, ['confirmed', 'checked_in', 'pending']))
                                    <div class="flex gap-2">
                                        @if ($front && $appointment->status !== 'checked_in')
                                            <x-ui.button type="button" wire:click="setStatus({{ $appointment->id }}, 'checked_in')" size="xs">Check in</x-ui.button>
                                            <x-ui.button type="button" wire:click="setStatus({{ $appointment->id }}, 'no_show')" size="xs" variant="outline">No show</x-ui.button>
                                            <x-ui.button type="button" wire:click="setStatus({{ $appointment->id }}, 'cancelled')" wire:confirm="Cancel this appointment?" size="xs" variant="outline">Cancel</x-ui.button>
                                        @endif
                                        <x-ui.button type="button" wire:click="setStatus({{ $appointment->id }}, 'completed')" size="xs" variant="outline">Complete</x-ui.button>
                                    </div>
                                    @if (in_array(auth()->user()->role, ['admin', 'receptionist'], true) && $appointment->status !== 'checked_in')
                                        <x-ui.button type="button" size="xs" variant="outline" wire:click="rewind({{ $appointment->id }})"
                                                     wire:confirm="Cancel this appointment and move it back to booking requests?">Rewind</x-ui.button>
                                    @endif
                                @elseif ($appointment->status === 'completed' && in_array(auth()->user()->role, ['admin', 'dentist'], true))
                                    <x-ui.button type="button" size="xs" variant="outline" wire:click="undoComplete({{ $appointment->id }})"
                                                 wire:confirm="Undo complete?">Undo complete</x-ui.button>
                                @endif
                                @if ($canEdit)
                                    <x-ui.button type="button" size="xs" variant="outline"
                                                 wire:click="$dispatch('edit-appointment', { id: {{ $appointment->id }} })">Edit</x-ui.button>
                                @endif
                            </div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ $isPatient ? 5 : 6 }}">{{ $isPatient ? 'No upcoming appointments.' : 'No appointments match.' }}</td></tr>
            @endforelse
            @if ($this->appointments->isNotEmpty())
                <tr x-cloak x-show="! @js($rows->values()).some(r => matches(r))">
                    <td colspan="{{ $isPatient ? 5 : 6 }}">No appointments match.</td>
                </tr>
            @endif
        </x-ui.table>
    </x-ui.card>

    @if ($canEdit)
        <livewire:post.appointment-modal />
    @endif
</div>
