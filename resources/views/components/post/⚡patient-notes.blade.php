<?php

use App\Models\ClinicalNote;
use App\Models\Patient;
use App\Models\Prescription;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Attributes\On;

new class extends Component {
    #[Locked]
    public Patient $patient;
    public string $popup = '';
    public string $body = '';
    public bool $shared = false;
    public bool $forVisit = false;
    public string $medicine = '';
    public string $dose = '';
    public string $frequency = '';
    public string $duration = '';

    public function boot(): void
    {
        abort_unless(in_array(Auth::user()?->role, ['admin', 'dentist', 'patient'], true), 403);
    }

    public function mount(): void
    {
        abort_if(Auth::user()->role === 'patient' && $this->patient->user_id !== Auth::id(), 403);
    }

    private function dentist()
    {
        return Auth::user()->role === 'dentist' ? Auth::user()->dentist : null;
    }

    private function todayVisit(): ?int
    {
        return $this->patient->appointments()->where('dentist_id', $this->dentist()?->id)
            ->whereDate('starts_at', today())->whereIn('status', ['confirmed', 'checked_in', 'completed'])->value('id');
    }

    // The patient only gets the shared notes
    #[Computed]
    public function notes()
    {
        return ClinicalNote::with(['dentist.user', 'appointment'])->where('patient_id', $this->patient->id)
            ->when(Auth::user()->role === 'patient', fn ($q) => $q->where('is_shared', true))->latest('id')->get();
    }

    #[Computed]
    public function prescriptions()
    {
        return Prescription::with(['dentist.user', 'appointment'])->where('patient_id', $this->patient->id)->latest('id')->get();
    }

    #[On('open-popup')]
    public function show(string $popup): void
    {
        $this->resetValidation();
        $this->reset('body', 'shared', 'forVisit', 'medicine', 'dose', 'frequency', 'duration');
        $this->popup = $popup;
    }

    public function save(): void
    {
        abort_unless($this->dentist() && in_array($this->popup, ['note', 'prescription']), 403);
        $rx = $this->validate($this->popup === 'note' ? ['body' => 'required|string|max:2000'] : [
            'medicine' => 'required|string|max:255', 'dose' => 'required|string|max:255',
            'frequency' => 'required|string|max:255', 'duration' => 'required|string|max:255', 'body' => 'nullable|string|max:255',
        ]);
        $data = ['patient_id' => $this->patient->id, 'dentist_id' => $this->dentist()->id];

        if ($this->popup === 'note') {
            ClinicalNote::create($data + ['body' => $this->body, 'is_shared' => $this->shared, 'appointment_id' => $this->forVisit ? $this->todayVisit() : null]);
        } else {
            unset($rx['body']);
            (new Prescription)->forceFill($data + $rx + ['notes' => $this->body, 'appointment_id' => $this->todayVisit()])->save();
        }
        $this->popup = '';
        unset($this->notes, $this->prescriptions);
    }

    public function remove(int $id): void
    {
        abort_unless($this->dentist(), 403);
        ClinicalNote::where('patient_id', $this->patient->id)->where('dentist_id', $this->dentist()->id)->findOrFail($id)->delete();
        unset($this->notes);
    }
};
?>

<x-ui.card class="text-sm text-gray-700 dark:text-gray-300">
    @if (auth()->user()->role === 'dentist')
        <div class="flex gap-2">
            <x-ui.button type="button" wire:click="show('note')">Add note</x-ui.button>
            <x-ui.button type="button" variant="outline" wire:click="show('prescription')">Write prescription</x-ui.button>
        </div>
    @endif

    <p class="font-medium">Notes from the dentist</p>
    <x-ui.table>
        <x-slot:head><th>Date</th><th>Type</th><th>Note</th><th>Dentist</th><th>Visible to</th><th></th></x-slot:head>
        @forelse ($this->notes as $n)
            <tr wire:key="n-{{ $n->id }}">
                <td class="whitespace-nowrap">{{ $n->created_at->format('d M Y') }}</td>
                <td>{{ $n->appointment_id ? 'Visit' : 'Overall' }}</td>
                <td class="whitespace-pre-line">{{ $n->body }}</td>
                <td>{{ $n->dentist->name }}</td>
                <td>{{ $n->is_shared ? 'Patient too' : 'Dentists' }}</td>
                <td>
                    @if (auth()->user()->role === 'dentist' && auth()->user()->dentist?->id === $n->dentist_id)
                        <button type="button" wire:click="remove({{ $n->id }})" wire:confirm="Remove this note?" class="text-red-500">Remove</button>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="6">No notes yet.</td></tr>
        @endforelse
    </x-ui.table>

    <p class="font-medium">Prescriptions</p>
    <x-ui.table>
        <x-slot:head><th>Date</th><th>Medicine</th><th>Dose</th><th>How often</th><th>How long</th><th>Instructions</th><th>Dentist</th></x-slot:head>
        @forelse ($this->prescriptions as $p)
            <tr wire:key="p-{{ $p->id }}">
                <td class="whitespace-nowrap">{{ $p->appointment?->starts_at->format('d M Y') ?? '—' }}</td>
                <td class="font-medium">{{ $p->medicine ?? '-' }}</td>
                <td>{{ $p->dose }}</td><td>{{ $p->frequency }}</td><td>{{ $p->duration }}</td>
                <td class="whitespace-pre-line">{{ $p->notes }}</td>
                <td>{{ $p->dentist->name }}</td>
            </tr>
        @empty
            <tr><td colspan="7">No prescriptions yet.</td></tr>
        @endforelse
    </x-ui.table>

    @if ($popup)
        <x-clinic.modal :title="$popup === 'note' ? 'New note' : 'New prescription'">
            <form wire:submit="save" class="space-y-3">
                @if ($popup === 'prescription' && $patient->allergies) <p class="text-red-500">Allergies: {{ $patient->allergies }}</p> @endif
                @if ($popup === 'prescription')
                    <x-ui.input wire:model="medicine" placeholder="Medicine" />
                    <x-ui.input wire:model="dose" placeholder="Dose (500 mg)" />
                    <x-ui.input wire:model="frequency" placeholder="How often (3 times a day)" />
                    <x-ui.input wire:model="duration" placeholder="How long (5 days)" />
                @endif
                <x-ui.textarea wire:model="body" placeholder="{{ $popup === 'note' ? 'Note' : 'Instructions (optional)' }}"></x-ui.textarea>
                @if ($errors->any()) <p class="text-red-500">{{ $errors->first() }}</p> @endif
                @if ($popup === 'note')
                    <label class="flex gap-2"><input type="checkbox" wire:model="forVisit"> About today's visit</label>
                    <label class="flex gap-2"><input type="checkbox" wire:model="shared"> Show to the patient</label>
                @endif
                <x-ui.button type="submit">Save</x-ui.button>
            </form>
        </x-clinic.modal>
    @endif
</x-ui.card>
