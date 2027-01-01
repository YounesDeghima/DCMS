<?php

use App\Models\Appointment;
use App\Models\Dentist;
use App\Models\Service;
use App\Services\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public ?int $appointmentId = null;

    public string $dentist_id = '';
    public string $service_id = '';
    public string $status = '';
    public ?string $notes = '';
    public ?string $new_date = '';
    public ?string $starts_at = '';

    public function boot(): void
    {
        abort_unless(in_array(Auth::user()?->role, ['admin', 'receptionist'], true), 403);
    }

    #[On('edit-appointment')]
    public function open(int $id): void
    {
        $this->close();
        $appointment = Appointment::findOrFail($id);

        $this->appointmentId = $appointment->id;
        $this->dentist_id = (string) $appointment->dentist_id;
        $this->service_id = (string) $appointment->service_id;
        $this->status = $appointment->status;
        $this->notes = $appointment->notes ?? '';
    }

    public function close(): void
    {
        $this->reset();
        $this->resetValidation();
    }

    #[Computed]
    public function appointment()
    {
        return $this->appointmentId ? Appointment::with('patient')->find($this->appointmentId) : null;
    }

    #[Computed]
    public function dentists()
    {
        return Dentist::with('user')->get();
    }

    #[Computed]
    public function services()
    {
        return Service::where('is_active', true)
            ->orWhere('id', $this->appointment?->service_id)
            ->orderBy('name')->get();
    }

    // The day and time come straight from the slot picker's inputs
    public function save(Schedule $schedule, ?string $startsAt = null, ?string $newDate = null): void
    {
        $this->starts_at = $startsAt ?? '';
        $this->new_date = $newDate ?? '';

        $data = $this->validate([
            'dentist_id' => 'required|exists:dentists,id',
            'service_id' => 'required|exists:services,id',
            'status' => ['required', Rule::in(['pending', 'confirmed', 'checked_in', 'completed', 'cancelled', 'no_show'])],
            'notes' => 'nullable|string|max:255',
            'new_date' => 'nullable|date',
            'starts_at' => 'nullable|required_with:new_date|date',
        ], ['starts_at.required_with' => 'Choose a time for the new day, or leave the day empty.']);

        $start = DB::transaction(function () use ($data, $schedule) {
            $appointment = Appointment::lockForUpdate()->findOrFail($this->appointmentId);

            $inactive = ['cancelled', 'no_show'];
            $dentist = Dentist::lockForUpdate()->findOrFail($data['dentist_id']);
            $newTime = ! empty($data['starts_at']) && ! Carbon::parse($data['starts_at'])->equalTo($appointment->starts_at);
            $newService = (int) $data['service_id'] !== (int) $appointment->service_id;
            $becomesCompleted = $data['status'] === 'completed' && $appointment->status !== 'completed';

            $start = $newTime ? Carbon::parse($data['starts_at']) : $appointment->starts_at->copy();
            $minutes = $newService ? Service::findOrFail($data['service_id'])->duration
                : (int) abs($appointment->starts_at->diffInMinutes($appointment->ends_at));
            $end = $start->copy()->addMinutes($minutes);

            $mustCheck = ! in_array($data['status'], $inactive) && ($newTime || $newService
                    || $dentist->id !== (int) $appointment->dentist_id || in_array($appointment->status, $inactive));

            if ($mustCheck) {
                if ($newTime || $start->isFuture()) {
                    $schedule->ensureFree($dentist, $start, $minutes, $appointment->id);
                } elseif ($dentist->appointments()->whereKeyNot($appointment->id)->whereNotIn('status', $inactive)
                    ->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists()) {
                    // Past visit: only an overlap matters, hours may have changed since
                    throw ValidationException::withMessages(['starts_at' => 'The dentist has another appointment at that time.']);
                }
            }

            $appointment->update([
                'dentist_id' => $dentist->id, 'service_id' => $data['service_id'], 'status' => $data['status'],
                'notes' => $data['notes'] ?: null, 'starts_at' => $start, 'ends_at' => $end,
            ]);
            if ($appointment->wasChanged('status') && $appointment->getPrevious()['status'] === 'completed') {
                $appointment->removeRecordedTreatment();
            }

            // After the update, so the treatment gets the new dentist and service
            if ($becomesCompleted) {
                $appointment->recordTreatment();
            }

            return $start;
        });

        $this->close();
        $this->dispatch('appointment-saved', message: 'Appointment saved for '.$start->format('D d M Y, H:i').'.');
        $this->dispatch('appointments-changed');
    }
};
?>

<div>
    @if ($appointmentId && $this->appointment)
        <div class="fixed inset-0 z-[99999] flex items-start justify-center overflow-y-auto bg-gray-900/50 p-4 sm:items-center"
             wire:click.self="close" wire:keydown.escape.window="close">
            <div class="my-auto w-full max-w-2xl" role="dialog" aria-modal="true" aria-label="Edit appointment">
                <x-ui.card>
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <x-ui.card.title class="mb-0">{{ $this->appointment->patient->full_name }}</x-ui.card.title>
                            <p class="text-sm text-gray-500">Booked for {{ $this->appointment->starts_at->format('D d M Y H:i') }}</p>
                        </div>
                        <button type="button" class="text-sm text-gray-500" wire:click="close">Close</button>
                    </div>

                    <form wire:key="edit-appointment-{{ $appointmentId }}" class="mt-4 grid gap-3 sm:grid-cols-2"
                          x-data x-on:submit.prevent="$wire.save($el.elements.starts_at?.value ?? '', $el.elements.new_date?.value ?? '')">
                        <x-clinic.field label="Dentist">
                            <x-ui.native-select name="dentist_id" wire:model="dentist_id">
                                @foreach ($this->dentists as $dentist)
                                    <option value="{{ $dentist->id }}" @selected($dentist->id == $dentist_id)>{{ $dentist->name }}</option>
                                @endforeach
                            </x-ui.native-select>
                        </x-clinic.field>
                        <x-clinic.field label="Service">
                            <x-ui.native-select name="service_id" wire:model="service_id">
                                @foreach ($this->services as $service)
                                    <option value="{{ $service->id }}" @selected($service->id == $service_id)>{{ $service->name }} ({{ $service->duration }} min)</option>
                                @endforeach
                            </x-ui.native-select>
                        </x-clinic.field>
                        <x-clinic.field label="Status">
                            <x-ui.native-select name="status" wire:model="status">
                                @foreach (['pending', 'confirmed', 'checked_in', 'completed', 'cancelled', 'no_show'] as $option)
                                    <option value="{{ $option }}" @selected($option === $status)>{{ ucfirst(str_replace('_', ' ', $option)) }}</option>
                                @endforeach
                            </x-ui.native-select>
                        </x-clinic.field>
                        <x-clinic.field label="Notes">
                            <x-ui.input name="notes" maxlength="255" wire:model="notes" />
                        </x-clinic.field>
                        <details class="sm:col-span-2" wire:ignore>
                            <summary class="cursor-pointer text-brand-500">Change day and time</summary>
                            <x-clinic.slot-picker class="mt-3" dentist-field="dentist_id" name="starts_at" date-name="new_date" :ignore="$appointmentId" :required="false" />
                        </details>
                        @foreach ($errors->all() as $error)
                            <p class="text-sm text-red-500 sm:col-span-2">{{ $error }}</p>
                        @endforeach
                        <x-ui.button type="submit" class="sm:col-span-2" wire:loading.attr="disabled">Save changes</x-ui.button>
                    </form>
                </x-ui.card>
            </div>
        </div>
    @endif
</div>
