<?php

use App\Livewire\Concerns\PicksPatient;
use App\Models\Appointment;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    use PicksPatient;

    #[\Livewire\Attributes\On('appointments-changed')]
    public function refresh(): void {}

    #[Computed]
    public function appointments()
    {
        return Appointment::with(['service', 'dentist'])
            ->whereIn('patient_id', $this->patients->pluck('id'))
            ->whereIn('status', ['pending', 'confirmed', 'checked_in'])
            ->where('ends_at', '>=', now())
            ->orderBy('starts_at')->get();
    }
};
?>

<div class="space-y-4 text-gray-700 dark:text-gray-300">
    <h1 class="text-2xl font-semibold text-gray-800 dark:text-white/90">Upcoming appointments</h1>

    <x-ui.button as="a" size="sm" href="{{ route('patient.book', ['patient' => $this->selected?->id]) }}">
        Book appointment
    </x-ui.button>

    <x-clinic.person-tabs :patients="$this->patients" :active="$this->selected?->id" :all="true" />

    @forelse ($this->selected ? [$this->selected] : $this->patients as $person)
        <x-ui.card wire:key="card-{{ $person->id }}">
            <x-ui.card.title class="mb-0">{{ $person->full_name }}</x-ui.card.title>
            <x-ui.table>
                <x-slot:head><th>Date</th><th>Time</th><th>For</th><th>Dentist</th><th>Status</th></x-slot:head>
                @forelse ($this->appointments->where('patient_id', $person->id) as $a)
                    <tr>
                        <td class="whitespace-nowrap">{{ $a->starts_at->format('D d M Y') }}</td>
                        <td class="whitespace-nowrap">{{ $a->starts_at->format('H:i') }}–{{ $a->ends_at->format('H:i') }}</td>
                        <td>{{ $a->service->name }}</td>
                        <td>{{ $a->dentist->name }}</td>
                        <td><x-clinic.status :status="$a->status" /></td>
                    </tr>
                @empty
                    <tr><td colspan="5">No upcoming appointments.</td></tr>
                @endforelse
            </x-ui.table>
        </x-ui.card>
    @empty
        <x-ui.card><p>No patient record is linked to your account yet.</p></x-ui.card>
    @endforelse
</div>
