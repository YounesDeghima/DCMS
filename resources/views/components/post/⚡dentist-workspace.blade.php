<?php

use App\Models\Appointment;
use App\Models\Patient;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Attributes\On;

new class extends Component {
    #[Locked]
    public ?int $patientId = null;
    public string $search = '';
    public string $popup = '';
    public string $allergies = '';
    public string $medical_notes = '';

    public function boot(): void
    {
        abort_unless(Auth::user()?->role === 'dentist' && Auth::user()->dentist, 403);
    }

    public function mount(?int $patientId = null): void
    {
        $this->patientId = $patientId ?? $this->current?->patient_id;
    }

    #[Computed]
    public function waiting()
    {
        return Appointment::with(['patient', 'service'])->where('dentist_id', Auth::user()->dentist->id)
            ->whereDate('starts_at', today())->whereIn('status', ['confirmed', 'checked_in', 'completed'])->orderBy('starts_at')->get();
    }

    // Started visit, then checked in, then the next booked. Finished ones are skipped.
    #[Computed]
    public function current()
    {
        $open = $this->waiting->where('status', '!=', 'completed');

        return $open->first(fn ($a) => $a->started_at && ! $a->finished_at) ?? $open->firstWhere('status', 'checked_in')
            ?? $open->first(fn ($a) => $a->ends_at->isFuture()) ?? $open->first();
    }

    #[On('visit-finished')]
    public function refreshList(): void {}

    public function checkNext(): void
    {
        if ($this->current) {
            $this->redirectRoute('dentist.patient');
        }
    }

    #[Computed]
    public function patient()
    {
        return $this->patientId ? Patient::findOrFail($this->patientId) : null;
    }

    #[Computed]
    public function results()
    {
        $term = '%'.trim($this->search).'%';

        return strlen(trim($this->search)) < 2 ? collect() : Patient::where('first_name', 'like', $term)
            ->orWhere('last_name', 'like', $term)->orWhere('phone_number', 'like', $term)->take(8)->get();
    }

    public function editMedical(): void
    {
        $this->allergies = (string) $this->patient->allergies;
        $this->medical_notes = (string) $this->patient->medical_notes;
        $this->popup = 'medical';
    }

    public function saveMedical(): void
    {
        $this->patient->update($this->validate(['allergies' => 'nullable|string|max:255', 'medical_notes' => 'nullable|string|max:255']));
        $this->popup = '';
    }
};
?>

<div class="space-y-4 text-sm text-gray-700 dark:text-gray-300" x-data="{ tab: 'visit' }" x-on:show-tab.window="tab = $event.detail">
    <x-ui.card wire:poll.30s>
        <x-ui.input type="search" wire:model.live.debounce.300ms="search" placeholder="Open another patient: name or phone" aria-label="Search patients" />
        @foreach ($this->results as $p)
            <a class="block text-brand-500" href="{{ route('dentist.patient', $p->id) }}">{{ $p->full_name }} · {{ $p->phone_number }}</a>
        @endforeach
        <div class="flex flex-wrap gap-2">
            <span class="font-medium">Today:</span>
            @forelse ($this->waiting as $a)
                <a href="{{ route('dentist.patient', $a->patient_id) }}" class="rounded-lg border px-2 py-1 {{ $a->patient_id === $patientId ? 'border-brand-500' : 'border-gray-200 dark:border-gray-700' }}">
                    {{ $a->starts_at->format('H:i') }} {{ $a->patient->full_name }}{{ ['checked_in' => ' (here)', 'completed' => ' (done)'][$a->status] ?? ' (not arrived)' }}
                </a>
            @empty
                <span>No one is waiting.</span>
            @endforelse
        </div>
    </x-ui.card>

    @if ($patient = $this->patient)
        @if ($this->current && $this->current->patient_id !== $patient->id && ! $this->waiting->contains(fn ($a) => $a->patient_id === $patient->id && $a->status === 'completed'))
            <p role="alert" class="rounded-lg bg-amber-100 p-3 text-amber-800">
                You're viewing {{ $patient->full_name }}, not your current patient.
                <a class="font-medium underline" href="{{ route('dentist.patient') }}">Back to current</a>
            </p>
        @endif

        <x-ui.card >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <x-ui.card.title class="mb-0">{{ $patient->full_name }}{{ $patient->birth_date ? ', '.$patient->birth_date->age : '' }}</x-ui.card.title>
                <div class="flex gap-3">
                    <button type="button" wire:click="editMedical" class="text-brand-500">Medical info</button>
                    <a class="text-brand-500" href="{{ route('patients.show', $patient) }}">Open patient file</a>
                </div>
            </div>
            <x-ui.table>
                <x-slot:head><th>Medical info</th><th>Details</th></x-slot:head>
                <tr><td>Allergies</td><td class="{{ $patient->allergies ? 'font-medium text-red-500' : '' }}">{{ $patient->allergies ?: 'None recorded' }}</td></tr>
                <tr><td>Conditions and medicines</td><td>{{ $patient->medical_notes ?: 'None recorded' }}</td></tr>
            </x-ui.table>
            <div class="flex gap-2">
                @foreach (['visit' => 'Visit and treatments', 'teeth' => 'Teeth', 'notes' => 'Notes and prescriptions', 'files' => 'Files and photos'] as $key => $label)
                    <button type="button" @click="tab = '{{ $key }}'" :class="tab === '{{ $key }}' && 'bg-brand-500 text-white'" class="rounded-lg px-3 py-1.5 font-medium">{{ $label }}</button>
                @endforeach
            </div>
        </x-ui.card>

        <div x-show="tab === 'visit'"><livewire:post.visit-panel :patient="$patient" :key="'visit-'.$patient->id" /></div>
        <div x-show="tab === 'teeth'" x-cloak><livewire:post.tooth-chart :patient="$patient" :key="'teeth-'.$patient->id" /></div>
        <div x-show="tab === 'notes'" x-cloak><livewire:post.patient-notes :patient="$patient" :key="'notes-'.$patient->id" /></div>
        <div x-show="tab === 'files'" x-cloak><livewire:post.patient-files :patient="$patient" :key="'files-'.$patient->id" /></div>
    @else
        <p wire:poll.15s="checkNext">Waiting for the next patient.</p>
    @endif

    @if ($popup === 'medical')
        <x-clinic.modal title="Medical info">
            <form wire:submit="saveMedical" class="space-y-3">
                <x-ui.textarea wire:model="allergies" maxlength="255" placeholder="Allergies"></x-ui.textarea>
                <x-ui.textarea wire:model="medical_notes" maxlength="255" placeholder="Conditions, medicines, pregnancy"></x-ui.textarea>
                <x-ui.button type="submit">Save</x-ui.button>
            </form>
        </x-clinic.modal>
    @endif
</div>
