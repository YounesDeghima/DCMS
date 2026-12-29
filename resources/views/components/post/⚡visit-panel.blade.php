<?php

use App\Models\Patient;
use App\Models\Service;
use App\Services\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public Patient $patient;
    public string $popup = '';
    public string $service_id = '';
    public string $notes = '';
    public string $billing_note = '';
    public string $day = '';
    public string $time = '';
    public string $treatment_id = '';
    public string $appointment_id = '';
    #[Locked]
    public ?int $linkId = null;

    public function boot(): void
    {
        abort_unless(Auth::user()?->role === 'dentist' && Auth::user()->dentist, 403);
    }

    private function mine()
    {
        return $this->patient->appointments()->where('dentist_id', Auth::user()->dentist->id);
    }

    // Today's visit of this patient with me
    #[Computed]
    public function visit()
    {
        return $this->mine()->with('service')->whereDate('starts_at', today())
            ->whereIn('status', ['confirmed', 'checked_in', 'completed'])->orderByRaw("status = 'completed'")->orderBy('starts_at')->first();
    }

    #[Computed]
    public function treatments()
    {
        return $this->patient->treatments()->with(['service', 'visits', 'dentist.user'])->latest('id')->get();
    }

    #[Computed]
    public function visits()
    {
        return $this->patient->appointments()->with(['service', 'dentist.user'])->orderByDesc('starts_at')->get();
    }

    #[Computed]
    public function services()
    {
        return Service::where('is_active', true)->orderBy('name')->get();
    }

    #[Computed]
    public function times(): array
    {
        $service = $this->services->firstWhere('id', (int) $this->service_id);

        return $service && $this->day ? app(Schedule::class)->slots(Carbon::parse($this->day), $service->duration, Auth::user()->dentist->id) : [];
    }

    public function show(string $popup): void
    {
        $this->resetValidation();
        $this->reset('notes', 'billing_note', 'day', 'time', 'treatment_id');
        $this->service_id = (string) ($this->visit?->service_id ?? $this->services->first()?->id);
        $this->popup = $popup;
    }

    public function updatedDay(): void { $this->time = ''; }
    public function updatedServiceId(): void { $this->time = ''; }

    // My future appointments with this patient
    #[Computed]
    public function upcoming()
    {
        return $this->mine()->with('service')->where('starts_at', '>', now())
            ->whereIn('status', ['confirmed', 'checked_in'])->orderBy('starts_at')->get();
    }

    public function plan(int $id, string $mode): void
    {
        $treatment = $this->own($id);
        $this->show($mode === 'book' ? 'book' : 'link');
        $this->linkId = $id;
        $this->appointment_id = '';

        if ($mode === 'book') {
            $this->treatment_id = (string) $id;
            $this->service_id = (string) $treatment->service_id;
        }
    }

    // Moves the next session to another booked appointment
    public function link(): void
    {
        $this->validate(['appointment_id' => ['required', Rule::in($this->upcoming->pluck('id')->all())]]);
        $treatment = $this->own((int) $this->linkId);

        DB::transaction(function () use ($treatment) {
            $treatment->visits()->detach($this->upcoming->pluck('id')->all());
            $treatment->visits()->attach($this->appointment_id);
        });
        $this->popup = '';
        unset($this->treatments);
    }

    // Only the link goes, the appointment stays booked
    public function unlink(int $id): void
    {
        $this->own($id)->visits()->detach($this->upcoming->pluck('id')->all());
        unset($this->treatments);
    }

    public function start(): void
    {
        abort_unless($this->visit && $this->visit->status !== 'completed', 403);
        $open = \App\Models\Appointment::where('dentist_id', Auth::user()->dentist->id)->whereDate('starts_at', today())
            ->where('status', 'checked_in')->whereNotNull('started_at')->whereKeyNot($this->visit->id)->first();
        if ($open) {
            $this->addError('visit', 'Finish the visit of '.$open->patient->full_name.' first.');

            return;
        }
        $this->visit->forceFill(['status' => 'checked_in', 'started_at' => now()])->save();
        $this->js('window.location.reload()');
    }

    public function finish(): void
    {
        abort_unless($this->visit?->status === 'checked_in', 403);
        $this->visit->forceFill(['status' => 'completed', 'started_at' => $this->visit->started_at ?? now(), 'finished_at' => now()])->save();
        $this->popup = '';
        $this->dispatch('visit-finished');
    }

    public function next(): void
    {
        $this->redirectRoute('dentist.patient');
    }

    // Only a started, unfinished visit accepts services
    public function canAdd(): bool
    {
        return $this->visit?->status === 'checked_in' && $this->visit->started_at;
    }

    public function cancel(int $id): void
    {
        $this->own($id)->newQuery()->whereKey($id)->whereNull('invoice_id')->delete();
        unset($this->treatments);
    }

    private function active()
    {
        abort_unless($this->canAdd(), 403);

        return $this->visit;
    }

    // Same format as the patient page, so billing works unchanged
    public function addTreatment(): void
    {
        $visit = $this->active();
        $data = $this->validate([
            'service_id' => ['required', Rule::exists('services', 'id')->where('is_active', true)],
            'notes' => 'nullable|string|max:255', 'billing_note' => 'nullable|string|max:255',
        ]);

        DB::transaction(function () use ($visit, $data) {
            $treatment = $this->patient->treatments()->create([
                'dentist_id' => $visit->dentist_id, 'appointment_id' => $visit->id, 'service_id' => $data['service_id'],
                'price' => Service::findOrFail($data['service_id'])->price, 'notes' => $data['notes'] ?: null,
                'preformed_at' => $visit->starts_at, 'status' => 'in_progress',
            ]);
            $treatment->forceFill(['billing_note' => $data['billing_note'] ?: null])->save();
            $treatment->visits()->attach($visit);
        });
        $this->popup = '';
        unset($this->treatments);
    }

    private function own(int $id)
    {
        return $this->patient->treatments()->where('dentist_id', Auth::user()->dentist->id)->where('status', 'in_progress')->findOrFail($id);
    }

    public function done(int $id): void
    {
        $this->own($id)->update(['status' => 'done']);
        unset($this->treatments);
    }

    public function continueToday(int $id): void
    {
        $this->own($id)->visits()->syncWithoutDetaching([$this->active()->id]);
        unset($this->treatments);
    }

    public function book(Schedule $schedule): void
    {
        $this->validate(['service_id' => 'required|exists:services,id', 'day' => 'required|date', 'time' => 'required|date_format:H:i']);
        $treatment = $this->treatment_id ? $this->own((int) $this->treatment_id) : null;

        DB::transaction(function () use ($schedule, $treatment) {
            $start = Carbon::parse("{$this->day} {$this->time}");
            $end = $schedule->ensureFree(Auth::user()->dentist, $start, Service::findOrFail($this->service_id)->duration);
            $appointment = $this->patient->appointments()->create([
                'dentist_id' => Auth::user()->dentist->id, 'service_id' => $this->service_id, 'starts_at' => $start,
                'ends_at' => $end, 'status' => 'confirmed', 'source' => 'dentist', 'created_by' => Auth::id(),
            ]);
            $treatment?->visits()->attach($appointment);
        });
        $this->popup = '';
        unset($this->visits, $this->treatments, $this->visit, $this->upcoming);
    }
};
?>

@php($nextOf = fn ($t) => $t->visits->whereIn('id', $this->upcoming->pluck('id'))->sortBy('starts_at')->first())
@php($field = 'h-11 w-full rounded-lg border border-gray-300 bg-transparent px-3 dark:border-gray-700 dark:bg-gray-900')

<x-ui.card class="text-sm text-gray-700 dark:text-gray-300">
    <div class="flex flex-wrap items-center gap-2">
        @if ($this->visit)
            <p class="font-medium">Today {{ $this->visit->starts_at->format('H:i') }} · {{ $this->visit->service->name }}</p>
            @if ($this->visit->status !== 'completed' && ! $this->visit->started_at)
                <x-ui.button type="button" wire:click="start">Start visit</x-ui.button>
            @endif
            @if ($this->visit->status === 'checked_in')
                <x-ui.button type="button" wire:click="show('finish')">Finish visit</x-ui.button>
            @endif
            @if ($this->visit->status === 'completed') <x-clinic.status status="completed" /> @endif
            @if ($this->canAdd())
                <x-ui.button type="button" variant="outline" wire:click="show('treatment')">Add treatment</x-ui.button>
            @endif
        @else
            <p>No visit with you today.</p>
        @endif
        <x-ui.button type="button" variant="outline" wire:click="show('book')">Book appointment</x-ui.button>
    </div>

    @error('visit') <p role="alert" class="text-red-500">{{ $message }}</p> @enderror

    @if ($this->visit?->status === 'completed')
        <div class="space-y-3 rounded-lg border border-brand-500 p-4">
            <p class="font-medium">Visit finished. After the visit:</p>
            @php($unfinished = $this->treatments->where('status', 'in_progress')->where('dentist_id', auth()->user()->dentist->id))
            @if ($unfinished->isNotEmpty())
                <x-ui.table>
                    <x-slot:head><th>Unfinished treatment</th><th>Next session</th></x-slot:head>
                    @foreach ($unfinished as $t)
                        <tr wire:key="u-{{ $t->id }}"><td>{{ $t->service?->name }}</td><td><x-clinic.session-actions :id="$t->id" :next="$nextOf($t)" /></td></tr>
                    @endforeach
                </x-ui.table>
            @endif
            <div class="flex flex-wrap gap-2">
                <x-ui.button type="button" wire:click="show('book')">Book next appointment</x-ui.button>
                <x-ui.button type="button" variant="outline" x-on:click="$dispatch('show-tab', 'notes'); $dispatch('open-popup', { popup: 'prescription' })">Write prescription</x-ui.button>
                <x-ui.button type="button" variant="outline" x-on:click="$dispatch('show-tab', 'notes'); $dispatch('open-popup', { popup: 'note' })">Add note</x-ui.button>
                <x-ui.button type="button" variant="outline" disabled>Print prescription (not working yet)</x-ui.button>
                <x-ui.button type="button" variant="outline" disabled>Print visit summary (not working yet)</x-ui.button>
                <x-ui.button type="button" wire:click="next">Next patient</x-ui.button>
            </div>
        </div>
    @endif

    <p class="font-medium">Treatments</p>
    <x-ui.table>
        <x-slot:head><th>Treatment</th><th>Visits</th><th>Dentist</th><th>Status</th><th>Next session</th><th></th></x-slot:head>
        @forelse ($this->treatments as $t)
            <tr wire:key="t-{{ $t->id }}">
                <td>{{ $t->service?->name }} @if ($t->notes) <br><span class="text-gray-500">{{ $t->notes }}</span> @endif</td>
                <td>{{ $t->visits->map(fn ($v) => $v->starts_at->format('d M'))->join(', ') }}</td>
                <td>{{ $t->dentist->name }}</td>
                <td><x-clinic.status :status="$t->status" /></td>
                <td>
                    @if ($t->status === 'in_progress' && $t->dentist_id === auth()->user()->dentist->id)
                        <x-clinic.session-actions :id="$t->id" :next="$nextOf($t)" />
                    @endif
                </td>
                <td>
                    @if ($t->status === 'in_progress' && $t->dentist_id === auth()->user()->dentist->id)
                        @if ($this->canAdd() && ! $t->visits->contains('id', $this->visit->id))
                            <button type="button" wire:click="continueToday({{ $t->id }})" class="me-2 text-brand-500">Continue today</button>
                        @endif
                        <button type="button" wire:click="done({{ $t->id }})" class="me-2 text-brand-500">Done</button>
                        @if (! $t->invoice_id)
                            <button type="button" wire:click="cancel({{ $t->id }})" wire:confirm="Cancel this treatment? It is removed from the bill." class="text-red-500">Cancel</button>
                        @else
                            <span class="text-gray-500">Billed</span>
                        @endif
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="6">No treatments yet.</td></tr>
        @endforelse
    </x-ui.table>

    <p class="font-medium">Appointments</p>
    <x-ui.table>
        <x-slot:head><th>When</th><th>For</th><th>Dentist</th><th>Status</th></x-slot:head>
        @forelse ($this->visits as $v)
            <tr><td>{{ $v->starts_at->format('d M Y H:i') }}</td><td>{{ $v->service->name }}</td><td>{{ $v->dentist->name }}</td><td><x-clinic.status :status="$v->status" /></td></tr>
        @empty
            <tr><td colspan="4">First visit: nothing recorded yet.</td></tr>
        @endforelse
    </x-ui.table>

    @if ($popup === 'treatment' || $popup === 'book')
        <x-clinic.modal :title="$popup === 'book' ? 'Book appointment' : 'Add treatment'">
            <form wire:submit="{{ $popup === 'book' ? 'book' : 'addTreatment' }}" class="space-y-3">
                <select wire:model.live="service_id" aria-label="Service" class="{{ $field }}">
                    @foreach ($this->services as $s) <option value="{{ $s->id }}">{{ $s->name }}</option> @endforeach
                </select>
                @if ($popup === 'book')
                    <select wire:model="treatment_id" aria-label="Treatment" class="{{ $field }}">
                        <option value="">Not part of a treatment</option>
                        @foreach ($this->treatments->where('status', 'in_progress')->where('dentist_id', auth()->user()->dentist->id) as $t)
                            <option value="{{ $t->id }}">Continue: {{ $t->service?->name }}</option>
                        @endforeach
                    </select>
                    <x-main.forms.form-elements.default-inputs.date-picker-input wire:model.live="day" min="{{ today()->toDateString() }}" aria-label="Day" />
                    <select wire:model="time" aria-label="Time" class="{{ $field }}">
                        <option value="">{{ $day && ! collect($this->times)->contains('free', true) ? 'No free time that day' : 'Choose a free time' }}</option>
                        @foreach (collect($this->times)->where('free', true) as $slot) <option>{{ $slot['time'] }}</option> @endforeach
                    </select>
                @else
                    <x-ui.input wire:model="notes" maxlength="255" placeholder="Clinical note" />
                    <x-ui.input wire:model="billing_note" maxlength="255" placeholder="Note for billing (discount, free check-up)" />
                @endif
                @if ($errors->any()) <p role="alert" class="text-red-500">{{ $errors->first() }}</p> @endif
                <x-ui.button type="submit" wire:loading.attr="disabled">Save</x-ui.button>
            </form>
        </x-clinic.modal>
    @elseif ($popup === 'link')
        <x-clinic.modal title="Add to an existing appointment">
            <form wire:submit="link" class="space-y-3">
                @if ($this->upcoming->isEmpty())
                    <p>This patient has no upcoming appointment with you. Use “Book new”.</p>
                @else
                    <select wire:model="appointment_id" aria-label="Appointment" class="{{ $field }}">
                        <option value="">Choose an appointment</option>
                        @foreach ($this->upcoming as $a) <option value="{{ $a->id }}">{{ $a->starts_at->format('d M Y H:i') }} · {{ $a->service->name }}</option> @endforeach
                    </select>
                    @error('appointment_id') <p role="alert" class="text-red-500">{{ $message }}</p> @enderror
                    <x-ui.button type="submit">Save</x-ui.button>
                @endif
            </form>
        </x-clinic.modal>
    @elseif ($popup === 'finish')
        <x-clinic.modal title="Finish visit">
            <p>Recorded today:</p>
            @forelse ($this->treatments->filter(fn ($t) => $t->visits->contains('id', $this->visit->id)) as $t)
                <p>• {{ $t->service?->name }}</p>
            @empty
                <p class="text-red-500">No treatment recorded, so nothing will be billed.</p>
            @endforelse
            <x-ui.button type="button" wire:click="finish">Confirm and finish</x-ui.button>
        </x-clinic.modal>
    @endif
</x-ui.card>
