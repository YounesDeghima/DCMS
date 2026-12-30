<?php

use App\Models\BookingRequest;
use App\Models\Service;
use App\Services\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Component;




new class extends Component {
    public $services;
    public $dentists;
    public $freeDays;

    public string $service_id = '';
    public string $requested_dentist_id = '';
    public string $preferred_date = '';
    public string $preferred_time = '';
    public string $notes = '';
    public string $website = ''; // only bots fill this in
    public bool $sent = false;
    public string $patient_id = ''; // a record on the account, or 'new'
    public string $first_name = '';
    public string $last_name = '';
    public string $email = '';
    public string $phone_number = '';

    // Every patient record on this account, the holder's included
    #[Computed]
    public function family()
    {
        return Auth::user()?->familyPatients()->get() ?? collect();
    }

    public function mount(): void
    {

        // Only a record on this account can be preselected
        $this->patient_id = (string) (($this->family->firstWhere('id', (int) request()->query('patient'))
            ?? $this->family->first())?->id ?? 'new');
        $this->fillContact();

        $this->service_id = (string) ($this->services->first()?->id ?? '');
    }

    // A new member starts with the account's contact details
    private function fillContact(): void
    {
        $this->email = Auth::user()?->email ?? '';
        $this->phone_number = Auth::user()?->phone_number ?? '';
    }

    public function updated(string $property): void
    {
        // The old time may not exist for the new choice
        if (in_array($property, ['service_id', 'requested_dentist_id', 'preferred_date'], true)) {
            $this->preferred_time = '';
        }
        if ($property === 'patient_id') {
            $this->reset('first_name', 'last_name');
            $this->fillContact();
            $this->resetValidation();
        }
        $this->sent = false;
    }

    private function lastDay(): string
    {
        return today()->addDays(config('clinic.booking_days_ahead'))->toDateString();
    }

    #[Computed]
    public function availableTimes(): array
    {
        $service = Service::where('is_active', true)->find($this->service_id);
        $date = $this->preferred_date;

        if (! $service || $date <= today()->toDateString() || $date > $this->lastDay()) {
            return [];
        }

        $slots = app(Schedule::class)->slots(
            Carbon::parse($date),
            $service->duration,
            $this->requested_dentist_id === '' ? null : (int) $this->requested_dentist_id,
        );

        return collect($slots)->values()->all(); // free and occupied
    }

    public function submit(): void
    {
        abort_unless(Auth::check(), 403);
        if ($this->website !== '') {
            $this->redirectRoute('home');

            return;
        }

        $key = 'booking:' . request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['form' => 'Too many attempts. Please wait a minute.']);
        }
        RateLimiter::hit($key, 60);

        $this->phone_number = preg_replace('/[\s.\-]/', '', $this->phone_number);

        $data = $this->validate([
            'patient_id' => ['required', Rule::in([...$this->family->pluck('id')->all(), 'new'])],
            'first_name' => 'exclude_unless:patient_id,new|required|string|max:100',
            'last_name' => 'exclude_unless:patient_id,new|required|string|max:100',
            'email' => 'exclude_unless:patient_id,new|required|email|max:255',
            'phone_number' => ['exclude_unless:patient_id,new', 'required', 'regex:/^(\+213|0)\d{8,9}$/'],
            'service_id' => ['required', Rule::exists('services', 'id')->where('is_active', true)],
            'requested_dentist_id' => 'nullable|exists:dentists,id',
            'preferred_date' => ['required', 'date', 'after:today', 'before_or_equal:' . $this->lastDay()],
            'preferred_time' => 'required|date_format:H:i',
            'notes' => 'nullable|string|max:500',
        ]);

        unset($this->availableTimes); // check availability again
        if (! collect($this->availableTimes)->contains(fn ($s) => $s['free'] && $s['time'] === $data['preferred_time'])) {
            throw ValidationException::withMessages(['preferred_time' => 'That time is not available. Please choose another one.']);
        }

        $data['requested_dentist_id'] = $data['requested_dentist_id'] ?: null;
        $data['notes'] = $data['notes'] ?: null;

        $user = Auth::user();
        $person = $this->family->firstWhere('id', (int) $data['patient_id']);
        unset($data['patient_id']);

        // An existing member: copied from the records. A new one: already typed in.
        if ($person) {
            $data += [
                'first_name' => $person->first_name,
                'last_name' => $person->last_name,
                'email' => $user->email,
                'phone_number' => $person->phone_number ?: ($user->phone_number ?? ''),
            ];
        }

        // A double click must not create two requests
        BookingRequest::firstOrCreate(
            collect($data)->only(['first_name', 'last_name', 'service_id'])->all()
            + ['status' => 'pending', 'user_id' => $user->id],
            $data
        );


        $this->reset('requested_dentist_id', 'preferred_date', 'preferred_time', 'notes');
        $this->sent = true;
    }
};
?>

<x-ui.card class="max-w-2xl">
    @if ($sent)
        <p role="status" class="text-sm font-medium text-green-600">Your request was sent. We will call you to confirm the day and time.</p>
    @endif
    @error('form') <p class="text-sm text-red-500">{{ $message }}</p> @enderror

    <form wire:submit="submit" class="grid gap-4 sm:grid-cols-2" novalidate>
        <input type="text" wire:model="website" class="hidden" tabindex="-1" autocomplete="off" aria-hidden="true">

        <x-clinic.field label="Who is it for?" class="sm:col-span-2">
            <x-ui.native-select wire:model.live="patient_id">
                @foreach ($this->family as $person)
                    <option value="{{ $person->id }}">{{ $person->full_name }}</option>
                @endforeach
                <option value="new">+ New family member</option>
            </x-ui.native-select>
            @error('patient_id') <p class="text-sm text-red-500">{{ $message }}</p> @enderror
        </x-clinic.field>

        @if ($patient_id === 'new')
            @foreach ([
                'first_name' => ['First name', 'text'],
                'last_name' => ['Last name', 'text'],
                'email' => ['Email', 'email'],
                'phone_number' => ['Phone number', 'tel'],
            ] as $name => [$label, $type])
                <x-clinic.field :label="$label" wire:key="new-{{ $name }}">
                    <x-ui.input type="{{ $type }}" wire:model="{{ $name }}" />
                    @error($name) <p class="text-sm text-red-500">{{ $message }}</p> @enderror
                </x-clinic.field>
            @endforeach
        @endif

        <x-clinic.field label="Service">
            <x-ui.native-select wire:model.live="service_id">
                @foreach ($services as $service)
                    <option value="{{ $service->id }}">{{ $service->name }}</option>
                @endforeach
            </x-ui.native-select>
            @error('service_id') <p class="text-sm text-red-500">{{ $message }}</p> @enderror
        </x-clinic.field>

        <x-clinic.field label="Dentist">
            <x-ui.native-select wire:model.live="requested_dentist_id">
                <option value="">First available</option>
                @foreach ($dentists as $dentist)
                    <option value="{{ $dentist->id }}">{{ $dentist->name }}@if ($freeDays[$dentist->id]) (from {{ $freeDays[$dentist->id]->format('d M') }}) @endif</option>
                @endforeach
            </x-ui.native-select>
        </x-clinic.field>

        <x-clinic.field label="Day">
            {{--<x-ui.input type="date" wire:model.live="preferred_date"
                        min="{{ today()->addDay()->toDateString() }}"
                        max="{{ today()->addDays(config('clinic.booking_days_ahead'))->toDateString() }}" />--}}
            <div class="w-44">
                <x-main.forms.form-elements.default-inputs.date-picker-input wire:model.live="preferred_date" min="{{ today()->addDay()->toDateString() }}"
                                                                             max="{{ today()->addDays(config('clinic.booking_days_ahead'))->toDateString() }}"/>
            </div>
            @error('preferred_date') <p class="text-sm text-red-500">{{ $message }}</p> @enderror
        </x-clinic.field>

        <div class="sm:col-span-2">
            <p class="mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">Time</p>

            @if ($preferred_date === '')
                <p class="text-sm text-gray-500 dark:text-gray-400">Choose a day to see the times.</p>
            @elseif (count($this->availableTimes) === 0)
                <p class="text-sm text-red-500">No times on this day. Try another day or dentist.</p>
            @else
                <div class="flex flex-wrap gap-2" wire:loading.class="opacity-50">
                    @foreach ($this->availableTimes as $slot)
                        <label wire:key="slot-{{ $slot['time'] }}-{{ (int) $slot['free'] }}">
                            <input type="radio" wire:model="preferred_time" value="{{ $slot['time'] }}" class="peer sr-only" @disabled(! $slot['free'])>
                            <span title="{{ $slot['free'] ? 'Free' : 'Occupied' }}"
                                  class="block cursor-pointer rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-700 peer-checked:border-brand-500 peer-checked:bg-brand-500 peer-checked:text-white peer-focus-visible:ring-3 peer-focus-visible:ring-brand-500/30 peer-disabled:cursor-not-allowed peer-disabled:line-through peer-disabled:opacity-40 dark:border-gray-700 dark:text-gray-300">
                                {{ $slot['time'] }}
                            </span>
                        </label>
                    @endforeach
                </div>
            @endif

            @error('preferred_time') <p class="mt-1 text-sm text-red-500">{{ $message }}</p> @enderror
        </div>

        <x-clinic.field label="Anything we should know? (optional)" class="sm:col-span-2">
            <x-ui.textarea wire:model="notes" maxlength="500"></x-ui.textarea>
            @error('notes') <p class="text-sm text-red-500">{{ $message }}</p> @enderror
        </x-clinic.field>

        <x-ui.button type="submit" size="lg" class="sm:col-span-2" wire:loading.attr="disabled">Send request</x-ui.button>
    </form>
</x-ui.card>
