<?php

use App\Livewire\Concerns\PicksPatient;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    use PicksPatient;

    #[Computed]
    public function next()
    {
        return $this->patient?->appointments()->with(['service', 'dentist'])
            ->whereIn('status', ['pending', 'confirmed', 'checked_in'])
            ->where('ends_at', '>=', now())
            ->orderBy('starts_at')->first();
    }

    #[Computed]
    public function owed()
    {
        return $this->patient?->invoices()->with('payments')
            ->whereIn('status', ['unpaid', 'partial'])->get()->sum('balance') ?? 0;
    }
};
?>

<div class="space-y-4 text-gray-700 dark:text-gray-300">
    <h1 class="text-2xl font-semibold text-gray-800 dark:text-white/90">Hello, {{ auth()->user()->first_name }}</h1>

    @if (! $this->patient)
        <x-ui.card><p>No patient record is linked to your account yet. Please contact the clinic.</p></x-ui.card>
    @else
        @php([$patient, $next, $owed] = [$this->patient, $this->next, $this->owed])
        <x-clinic.person-tabs :patients="$this->patients" :active="$patient->id" />
        <x-ui.button as="a" size="sm" href="{{ route('patient.book', ['patient' => $patient->id]) }}">
            Book appointment
        </x-ui.button>
        @if (strcasecmp($patient->first_name, auth()->user()->first_name) !== 0)
            <x-ui.button as="a" href="{{ route('link.create', ['patient' => $patient->id]) }}" variant="outline" size="sm">
                Link to another account
            </x-ui.button>
        @endif
        <x-ui.card>
            <p class="text-sm text-gray-500">Next appointment</p>
            @if ($next)
                <div class="flex items-center gap-4">
                    <div class="rounded-xl bg-brand-500 px-4 py-2 text-center text-white">
                        <p class="text-3xl font-semibold">{{ $next->starts_at->format('d') }}</p>
                        <p class="text-sm">{{ $next->starts_at->format('M') }}</p>
                    </div>
                    <div>
                        <p class="text-lg font-semibold text-gray-800 dark:text-white/90">{{ $next->starts_at->format('l, H:i') }}</p>
                        <p>{{ $next->service->name }} with {{ $next->dentist->name }}</p>
                    </div>
                </div>
            @else
                <p class="font-medium">Nothing booked.</p>
            @endif
            <a class="text-sm text-brand-500" href="{{ route('patient.appointments', ['patient' => $patient->id]) }}">See all appointments</a>
        </x-ui.card>

        <div class="grid gap-4 md:grid-cols-2">
            <x-ui.card>
                <p class="text-sm text-gray-500">Left to pay</p>
                <p class="text-2xl font-semibold text-gray-800 dark:text-white/90">{{ number_format($owed, 2) }} {{ config('clinic.currency') }}</p>
                <a class="text-sm text-brand-500" href="{{ route('patient.billing', ['patient' => $patient->id]) }}">See invoices</a>

            </x-ui.card>

            <x-ui.card>
                <x-ui.card.title class="mb-0">{{ $patient->full_name }}</x-ui.card.title>
                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                    @foreach ([
                        'Born' => $patient->birth_date?->format('d M Y'),
                        'Gender' => $patient->gender,
                        'Phone' => $patient->phone_number,
                        'Email' => $patient->email,
                        'Address' => $patient->address,
                        'Allergies' => $patient->allergies,
                    ] as $label => $value)
                        <dt class="text-gray-500">{{ $label }}</dt>
                        <dd class="break-words">{{ $value ?: 'Not recorded' }}</dd>
                    @endforeach
                </dl>
            </x-ui.card>
        </div>
    @endif
</div>
