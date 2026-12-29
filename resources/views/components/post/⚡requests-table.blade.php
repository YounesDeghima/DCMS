<?php

use App\Models\BookingRequest;
use App\Models\Dentist;
use App\Models\Patient;
use App\Models\Service;
use App\Models\User;
use App\Services\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component {
    use WithPagination;

    public string $search = '';
    public string $date = '';
    public string $time = '';
    public string $sort = 'oldest';

    #[Locked]
    public ?int $selectedId = null;
    public string $dentist_id = '';
    public string $day = '';
    public string $hour = '';
    public string $patient_id = '';
    public string $reject_reason = '';
    public string $message = '';

    public function boot(): void
    {
        abort_unless(in_array(Auth::user()?->role, ['admin', 'receptionist'], true), 403);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'date', 'time', 'sort'], true)) {
            $this->resetPage();
        }
        if ($property === 'day') {
            $this->hour = '';
            unset($this->freeTimes, $this->availableTimes);

            if (! $this->isFree($this->dentist_id)) {
                $this->dentist_id = $this->firstFreeDentist();
            }
        }
        // Keep the time when switching dentist, if the new one is free then
        if ($property === 'dentist_id' && $this->hour && ! $this->isFree($this->dentist_id)) {
            $this->hour = '';
        }
    }

    #[Computed]
    public function requests()
    {
        return BookingRequest::with(['service', 'requestedDentist.user'])
            ->where('status', 'pending')
            ->where(function ($q) {
                // Every word must match the first or last name
                foreach (preg_split('/\s+/', trim($this->search), -1, PREG_SPLIT_NO_EMPTY) as $word) {
                    $q->where(fn ($w) => $w->where('first_name', 'like', "%{$word}%")->orWhere('last_name', 'like', "%{$word}%"));
                }
            })
            ->when($this->date, fn ($q) => $q->whereDate('preferred_date', $this->date))
            ->when($this->time === 'morning', fn ($q) => $q->where('preferred_time', '<', '12:00'))
            ->when($this->time === 'afternoon', fn ($q) => $q->where('preferred_time', '>=', '12:00'))
            ->orderBy('created_at', $this->sort === 'latest' ? 'desc' : 'asc')
            ->paginate(10);
    }

    #[Computed]
    public function selected()
    {
        return $this->selectedId
            ? BookingRequest::with(['service', 'requestedDentist.user'])->where('status', 'pending')->find($this->selectedId)
            : null;
    }

    #[Computed]
    public function dentists()
    {
        return Dentist::with('user')->get();
    }

    #[Computed]
    public function matches()
    {
        if (! $this->selected) {
            return collect();
        }

        $email = $this->selected->email;
        $phone = $this->selected->phone_number;

        if (! $email && ! $phone) {
            return collect();
        }

        return Patient::where(fn ($q) => $q
            ->when($email, fn ($q) => $q->orWhere('email', $email))
            ->when($phone, fn ($q) => $q->orWhere('phone_number', $phone)))
            ->get();
    }

    #[Computed]
    public function availableTimes(): array
    {
        if (! $this->selected || ! $this->dentist_id || ! $this->day) {
            return [];
        }

        return collect(app(Schedule::class)->slots(
            Carbon::parse($this->day),
            $this->selected->service->duration,
            (int) $this->dentist_id,
        ))->values()->all();
    }

    // Free times of every dentist on the chosen day
    #[Computed]
    public function freeTimes(): array
    {
        if (! $this->selected || ! $this->day) {
            return [];
        }

        $date = Carbon::parse($this->day);

        return $this->dentists->mapWithKeys(fn ($dentist) => [
            $dentist->id => collect(app(Schedule::class)->slots($date, $this->selected->service->duration, $dentist->id))
                ->where('free', true)->pluck('time')->values()->all(),
        ])->all();
    }

    // Free at the chosen time, or at any time that day if none is chosen
    public function isFree(int|string $dentistId): bool
    {
        $times = $this->freeTimes[(int) $dentistId] ?? [];

        return $this->hour ? in_array($this->hour, $times, true) : $times !== [];
    }

    private function firstFreeDentist(): string
    {
        return (string) ($this->dentists->first(fn ($d) => $this->isFree($d->id))?->id ?? '');
    }

    public function open(int $id): void
    {
        $booking = BookingRequest::where('status', 'pending')->findOrFail($id);

        $this->resetValidation();
        $this->reset('patient_id', 'reject_reason', 'message');
        $this->selectedId = $booking->id;
        unset($this->selected, $this->matches, $this->freeTimes, $this->availableTimes);
        // Preselect the patient who already has this email
        $this->patient_id = (string) ($this->emailPatient($booking)?->id ?? '');
        $this->day = $booking->preferred_date->format('Y-m-d');
        $this->hour = substr((string) $booking->preferred_time, 0, 5);
        $requested = (string) ($booking->requested_dentist_id ?? '');

        // Any dentist: take one who is free at the wanted time
        $this->dentist_id = $requested ?: $this->firstFreeDentist();

        if (! $this->dentist_id || ! $this->isFree($this->dentist_id)) {
            $this->hour = '';

            // Keep the requested dentist if they have another free time that day
            if (! $requested || ! $this->isFree($requested)) {
                $this->dentist_id = $this->firstFreeDentist();
            }
        }
    }

    private function emailPatient(BookingRequest $booking): ?Patient
    {
        // Same first name too, so a child's booking doesn't preselect the parent
        return $booking->email
            ? Patient::where('email', $booking->email)->where('first_name', $booking->first_name)->oldest('id')->first()
            : null;
    }

    // Links the record to the account with the booking email, creating the account if needed
    private function linkAccount(Patient $patient, BookingRequest $booking): void
    {
        if (! $booking->email || User::whereKey($patient->user_id)->where('role', 'patient')->exists()) {
            return;
        }

        $user = User::where('email', $booking->email)->first();

        if (! $user) {
            $user = new User();
            $user->forceFill([
                'first_name' => $booking->first_name,
                'last_name' => $booking->last_name,
                'phone_number' => $booking->phone_number,
                'email' => $booking->email,
                'role' => 'patient',
                'password' => Hash::make(Str::random(40)),
            ])->saveQuietly(); // Skips ensurePatientRecord(): the patient is linked below

            // Sent only once the approval is saved. A mail error is logged, not shown.
            DB::afterCommit(fn () => rescue(fn () => Password::sendResetLink(['email' => $user->email])));
        }

        // Never link a staff account
        if ($user->role === 'patient') {
            $patient->forceFill(['user_id' => $user->id])->save();

            // Same email, same account
            Patient::where('email', $user->email)->whereNull('user_id')->update(['user_id' => $user->id]);
        }
    }

    public function close(): void
    {
        $this->reset('selectedId', 'dentist_id', 'day', 'hour', 'patient_id', 'reject_reason');
        // Otherwise the cached request keeps the modal open
        unset($this->selected, $this->matches, $this->freeTimes, $this->availableTimes);
        $this->resetValidation();
    }

    public function approve(Schedule $schedule): void
    {
        $booking = BookingRequest::findOrFail($this->selectedId);

        $this->validate([
            'dentist_id' => 'required|exists:dentists,id',
            'day' => 'required|date',
            'hour' => 'required|date_format:H:i',
            'patient_id' => ['nullable', Rule::in([...$this->matches->pluck('id')->all(), 'unlinked'])],
        ]);

        DB::transaction(function () use ($booking, $schedule) {
            abort_unless(BookingRequest::lockForUpdate()->find($booking->id)->status === 'pending', 409, 'Already handled.');

            $start = Carbon::parse("{$this->day} {$this->hour}");
            $service = Service::findOrFail($booking->service_id);
            $end = $schedule->ensureFree(Dentist::findOrFail($this->dentist_id), $start, $service->duration);

            // The patient staff picked, otherwise a new record
            if ($this->patient_id && $this->patient_id !== 'unlinked') {
                $patient = Patient::findOrFail($this->patient_id);
            } else {
                $patient = Patient::create(
                    array_filter($booking->only(['first_name', 'last_name', 'phone_number', 'email']))
                    // These columns don't accept NULL
                    + ['allergies' => '', 'medical_notes' => '', 'created_by' => Auth::id()]
                );
            }

            // "No account" leaves user_id empty
            if ($this->patient_id !== 'unlinked') {
                $this->linkAccount($patient, $booking);
            }

            $appointment = $patient->appointments()->create([
                'dentist_id' => $this->dentist_id, 'service_id' => $service->id,
                'starts_at' => $start, 'ends_at' => $end, 'status' => 'confirmed', 'source' => 'online',
                'notes' => $booking->notes, 'created_by' => Auth::id(),
            ]);

            $booking->update(['status' => 'approved', 'appointment_id' => $appointment->id, 'handled_by' => Auth::id()]);
        });

        $this->close();
        $this->message = 'Appointment confirmed.';
        unset($this->requests);
    }

    public function reject(): void
    {
        $this->validate(['reject_reason' => 'required|string|max:255']);

        $booking = BookingRequest::where('status', 'pending')->findOrFail($this->selectedId);
        $booking->update(['reject_reason' => $this->reject_reason, 'status' => 'rejected', 'handled_by' => Auth::id()]);

        $this->close();
        $this->message = 'Request rejected.';
        unset($this->requests);
    }
};
?>

@php
    $input = 'h-11 rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';
@endphp

<div class="rounded-2xl border border-gray-200 bg-white p-5 lg:p-6 dark:border-gray-800 dark:bg-white/3">
    @if ($message)
        <p role="status" class="mb-3 text-sm text-green-600">{{ $message }}</p>
    @endif

    <div class="mb-4 flex flex-wrap gap-3">
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search name" aria-label="Name" class="{{ $input }}">
        <div class="w-44">
            <x-main.forms.form-elements.default-inputs.date-picker-input wire:model.live="date" placeholder="Wanted day" aria-label="Wanted day" />
        </div>
        <select wire:model.live="time" aria-label="Wanted time" class="{{ $input }}">
            <option value="">Any time</option>
            <option value="morning">Morning</option>
            <option value="afternoon">Afternoon</option>
        </select>
        <select wire:model.live="sort" aria-label="Sort" class="{{ $input }}">
            <option value="oldest">Oldest first</option>
            <option value="latest">Latest first</option>
        </select>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="border-b border-gray-100 text-xs text-gray-500 dark:border-white/5 dark:text-gray-400">
            <tr>
                @foreach (['Name', 'Phone', 'Service', 'Wanted', 'Sent', ''] as $heading)
                    <th class="px-4 py-3 text-start font-medium">{{ $heading }}</th>
                @endforeach
            </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 text-gray-600 dark:divide-white/5 dark:text-gray-400">
            @forelse ($this->requests as $booking)
                <tr wire:key="request-{{ $booking->id }}" wire:click="open({{ $booking->id }})" class="cursor-pointer hover:bg-gray-50 dark:hover:bg-white/5">
                    <td class="px-4 py-3 font-medium text-gray-800 dark:text-white/90">{{ $booking->first_name }} {{ $booking->last_name }}</td>
                    <td class="px-4 py-3">{{ $booking->phone_number }}</td>
                    <td class="px-4 py-3">{{ $booking->service->name }}</td>
                    <td class="px-4 py-3 whitespace-nowrap">{{ $booking->preferred_date->format('D d M') }} {{ substr((string) $booking->preferred_time, 0, 5) }}</td>
                    <td class="px-4 py-3 whitespace-nowrap">{{ $booking->created_at->diffForHumans() }}</td>
                    <td class="px-4 py-3"><button type="button" class="font-medium text-brand-500">Open</button></td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-8 text-center">No pending requests match.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $this->requests->links() }}</div>

    @if ($booking = $this->selected)
        <div class="fixed inset-0 z-[999999] flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm dark:bg-black/75"
             wire:keydown.escape.window="close">
            <div role="dialog" aria-modal="true" aria-labelledby="request-title" x-trap.noscroll="true"
                 class="max-h-full w-full max-w-xl space-y-4 overflow-y-auto rounded-2xl border border-gray-200 bg-white p-6 text-sm text-gray-600 shadow-2xl dark:border-gray-600 dark:bg-gray-800 dark:text-gray-300">
                <div class="flex items-start justify-between gap-4">
                    <h3 id="request-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">{{ $booking->first_name }} {{ $booking->last_name }}</h3>
                    <button type="button" wire:click="close" class="text-brand-500">Close</button>
                </div>

                <p>
                    Call <a class="text-brand-500" href="tel:{{ $booking->phone_number }}">{{ $booking->phone_number }}</a>
                    Or email <a class="text-brand-500" href="mailto:{{ $booking->email }}">{{ $booking->email }}</a>
                    · {{ $booking->service->name }} ({{ $booking->service->duration }} min)<br>
                    Wants {{ $booking->preferred_date->format('D d M Y') }} at {{ substr((string) $booking->preferred_time, 0, 5) }}
                    with {{ $booking->requestedDentist?->name ?? 'the first available dentist' }}
                    @if ($booking->email) <br>{{ $booking->email }} @endif
                    @if ($booking->notes) <br>“{{ $booking->notes }}” @endif
                </p>

                @if ($errors->any())
                    <p role="alert" class="text-red-500">{{ $errors->first() }}</p>
                @endif

                @if (! collect($this->freeTimes)->flatten()->count())
                    <p class="text-red-500">No dentist is free on this day. Choose another day.</p>
                @elseif (! $hour)
                    <p class="text-amber-600">Choose a free time and confirm it with the patient.</p>
                @endif

                <form wire:submit="approve" class="grid gap-3 sm:grid-cols-2">
                    <label class="flex flex-col gap-1">Dentist
                        <select wire:model.live="dentist_id" class="{{ $input }}">
                            <option value="" disabled>Choose a dentist</option>
                            @foreach ($this->dentists as $dentist)
                                <option value="{{ $dentist->id }}" @disabled(! $this->isFree($dentist->id))>{{ $dentist->name }}{{ $this->isFree($dentist->id) ? '' : ' (not free)' }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div class="flex flex-col gap-1">Day
                        <x-main.forms.form-elements.default-inputs.date-picker-input wire:model.live="day" aria-label="Day" />
                    </div>


                    <label class="flex flex-col gap-1">Time
                        <select wire:model.live="hour" class="{{ $input }}">
                            <option value="">Choose a time</option>
                            @foreach ($this->availableTimes as $slot)
                                <option value="{{ $slot['time'] }}" @disabled(! $slot['free'])>{{ $slot['time'] }}{{ $slot['free'] ? '' : ' (occupied)' }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex flex-col gap-1">Patient record
                        <select wire:model="patient_id" class="{{ $input }}">
                            @if ($booking->email)
                                <option value="">New patient, linked to {{ $booking->email }}</option>
                                <option value="unlinked">New patient, no account</option>
                            @else
                                <option value="">New patient (no email to link)</option>
                            @endif
                            @foreach ($this->matches as $patient)
                                <option value="{{ $patient->id }}">{{ $patient->full_name }} ({{ $booking->email && strcasecmp($patient->email, $booking->email) === 0 ? 'same email' : 'same phone' }})</option>
                            @endforeach
                        </select>
                    </label>
                    <x-ui.button type="submit" class="sm:col-span-2" wire:loading.attr="disabled">Approve after calling</x-ui.button>
                </form>

                <form wire:submit="reject" class="flex gap-2 border-t border-gray-100 pt-4 dark:border-gray-700">
                    <x-ui.input wire:model="reject_reason" placeholder="Reason for rejecting" aria-label="Reason for rejecting" />
                    <x-ui.button type="submit" variant="destructive" size="lg">Reject</x-ui.button>
                </form>
            </div>
        </div>
    @endif
</div>
