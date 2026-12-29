<?php

use App\Models\Dentist;
use App\Services\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public Dentist $dentist;
    public array $hours = [];
    public string $off_start = '';
    public string $off_end = '';
    public string $reason = '';
    public string $notice = '';

    public function boot(): void
    {
        // Runs before the dentist is set on the first load, so only check the login here
        abort_unless(Auth::check(), 403);
    }

    public function mount(): void
    {
        abort_unless($this->isAdmin() || $this->dentist->user_id === Auth::id(), 403);

        $shifts = $this->dentist->workingHours()->orderBy('start_time')->get()->groupBy('weekday');
        foreach (config('clinic.open_days') as $day) {
            foreach ([0, 1] as $i) {
                $shift = $shifts->get($day)?->values()->get($i);
                $this->hours[$day][$i] = [
                    'start' => substr((string) $shift?->start_time, 0, 5),
                    'end' => substr((string) $shift?->end_time, 0, 5),
                ];
            }
        }
    }

    public function isAdmin(): bool
    {
        return Auth::user()->role === 'admin';
    }

    #[Computed]
    public function stats(): array
    {
        return ['month' => $this->statsFor(true), 'all' => $this->statsFor(false)];
    }

    private function statsFor(bool $month): array
    {
        $within = fn ($query, string $column) => $query->when($month,
            fn ($q) => $q->whereBetween($column, [now()->startOfMonth(), now()->endOfMonth()]));

        $visits = $within($this->dentist->appointments(), 'starts_at')->get();
        $completed = $visits->where('status', 'completed');
        $done = $within($this->dentist->treatments()->where('status', 'done'), 'preformed_at')->get();
        $minutes = $completed->sum(fn ($a) => abs($a->starts_at->diffInMinutes($a->ends_at)));
        $weekly = $this->dentist->workingHours()->get()->sum(fn ($h) => (strtotime($h->end_time) - strtotime($h->start_time)) / 3600);

        return [
            'Patients treated' => $completed->pluck('patient_id')->merge($done->pluck('patient_id'))->unique()->count(),
            'Completed visits' => $completed->count(),
            'Hours with patients' => round($minutes / 60, 1),
            'Scheduled hours per week' => round($weekly, 1),
            'Treatments done' => $done->count(),
            'Unfinished treatments' => $this->dentist->treatments()->where('status', 'in_progress')->count(),
            'No shows' => $visits->where('status', 'no_show')->count(),
            'Value of treatments done' => number_format($done->sum('price')) . ' ' . config('clinic.currency'),
        ];
    }

    #[Computed]
    public function upcoming()
    {
        return $this->dentist->appointments()->with(['patient', 'service'])->where('status', 'confirmed')
            ->where('starts_at', '>', now())->orderBy('starts_at')->take(50)->get();
    }

    #[Computed]
    public function daysOff()
    {
        return $this->dentist->timeOff()->whereDate('ends_at', '>=', today())->orderBy('starts_at')->get();
    }

    public function saveHours(Schedule $schedule): void
    {
        abort_unless($this->isAdmin(), 403);
        $this->resetValidation();
        $this->validate(['hours.*.*.*' => 'nullable|date_format:H:i']);
        $rows = [];

        foreach (config('clinic.open_days') as $day) {
            $previousEnd = null;
            foreach ([0, 1] as $i) {
                ['start' => $start, 'end' => $end] = $this->hours[$day][$i];
                if (! $start && ! $end) {
                    continue;
                }
                if (! $start || ! $end || $start >= $end || ($previousEnd && $start < $previousEnd)) {
                    $this->addError('hours', ucfirst($day) . ': give a start and a later end, and don’t let the two shifts overlap.');

                    return;
                }
                $rows[] = ['weekday' => $day, 'start_time' => $start, 'end_time' => $end];
                $previousEnd = $end;
            }
        }

        DB::transaction(function () use ($rows) {
            $this->dentist->workingHours()->delete();
            foreach ($rows as $row) {
                $this->dentist->workingHours()->create($row);
            }
        });

        unset($this->stats);
        $this->notice = 'Hours saved.' . $this->warning($schedule);
    }

    public function addTimeOff(Schedule $schedule): void
    {
        abort_unless($this->isAdmin(), 403);
        $this->validate([
            'off_start' => 'required|date|after_or_equal:today',
            'off_end' => 'required|date|after_or_equal:off_start',
            'reason' => 'nullable|string|max:255',
        ]);

        $this->dentist->timeOff()->create(['starts_at' => $this->off_start, 'ends_at' => $this->off_end, 'reason' => $this->reason]);

        $this->reset('off_start', 'off_end', 'reason');
        unset($this->daysOff);
        $this->notice = 'Days off added.' . $this->warning($schedule);
    }

    public function removeTimeOff(string $start, string $end): void
    {
        abort_unless($this->isAdmin(), 403);
        $this->dentist->timeOff()->whereDate('starts_at', $start)->whereDate('ends_at', $end)->delete();

        unset($this->daysOff);
        $this->notice = 'Days off removed.';
    }

    // Booked visits are never cancelled automatically
    private function warning(Schedule $schedule): string
    {
        $count = $this->dentist->appointments()->where('status', 'confirmed')->where('starts_at', '>', now())->get()
            ->filter(fn ($a) => $schedule->problem($this->dentist, $a->starts_at, $a->ends_at, $a->id) !== null)->count();

        return $count ? " $count booked appointment(s) no longer fit. Reschedule them from the schedule." : '';
    }
};
?>

@php
    $input = 'h-11 rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 disabled:opacity-60 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';
    $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
@endphp

<div x-data="{ tab: 'overview', period: 'month', search: '' }" class="space-y-4 text-sm text-gray-600 dark:text-gray-400">
    <div class="{{ $card }}">
        <h1 class="text-xl font-semibold text-gray-800 dark:text-white/90">{{ $dentist->name }}</h1>
        <p>{{ str_replace('_', ' ', $dentist->specialty) }} · {{ $dentist->user->phone_number }} · {{ $dentist->user->email }}</p>
        <div class="mt-4 flex flex-wrap gap-2">
            @foreach (['overview' => 'Overview', 'hours' => 'Hours and days off', 'appointments' => 'Appointments'] as $key => $label)
                <button type="button" @click="tab = '{{ $key }}'"
                        :class="tab === '{{ $key }}' ? 'bg-brand-500 text-white' : 'hover:bg-gray-100 dark:hover:bg-white/5'"
                        class="rounded-lg px-3 py-2 font-medium">{{ $label }}</button>
            @endforeach
        </div>
    </div>

    @if ($notice)
        <p role="status" class="text-green-600">{{ $notice }}</p>
    @endif

    <section x-show="tab === 'overview'">
        <select x-model="period" aria-label="Period" class="{{ $input }} mb-3">
            <option value="month">This month</option>
            <option value="all">All time</option>
        </select>
        @foreach ($this->stats as $key => $group)
            <div x-show="period === '{{ $key }}'" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                @foreach ($group as $label => $value)
                    <x-clinic.dashboard.stat :label="$label" :value="$value" />
                @endforeach
            </div>
        @endforeach
    </section>

    <section x-show="tab === 'hours'" x-cloak class="grid gap-4 xl:grid-cols-3">
        <form wire:submit="saveHours" class="{{ $card }} space-y-3 xl:col-span-2">
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Working hours</h2>
            @error('hours') <p class="text-red-500">{{ $message }}</p> @enderror
            @foreach (config('clinic.open_days') as $day)
                <div class="flex flex-wrap items-center gap-2">
                    <span class="w-24 font-medium">{{ ucfirst($day) }}</span>
                    @foreach ([0, 1] as $i)
                        <input type="time" wire:model="hours.{{ $day }}.{{ $i }}.start" aria-label="{{ $day }} start" class="{{ $input }}" @disabled(! $this->isAdmin())>
                        <input type="time" wire:model="hours.{{ $day }}.{{ $i }}.end" aria-label="{{ $day }} end" class="{{ $input }} me-4" @disabled(! $this->isAdmin())>
                    @endforeach
                </div>
            @endforeach
            @if ($this->isAdmin())
                <x-ui.button type="submit">Save hours</x-ui.button>
            @endif
        </form>

        <div class="{{ $card }} space-y-4">
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Days off</h2>

            <ul class="space-y-2">
                @forelse ($this->daysOff as $off)
                    @php($from = Carbon::parse($off->starts_at)->startOfDay())
                    @php($to = Carbon::parse($off->ends_at)->startOfDay())
                    @php($days = (int) $from->diffInDays($to) + 1)

                    <li wire:key="off-{{ $from->toDateString() }}-{{ $to->toDateString() }}"
                        class="flex items-center gap-3 rounded-xl border border-gray-200 p-3 dark:border-gray-700">
                        <div class="flex size-12 shrink-0 flex-col items-center justify-center rounded-lg bg-brand-500/10 text-brand-500">
                            <span class="text-base leading-none font-semibold">{{ $from->format('d') }}</span>
                            <span class="text-xs">{{ $from->format('M') }}</span>
                        </div>

                        <div class="min-w-0 flex-1">
                            <p class="font-medium text-gray-800 dark:text-white/90">
                                {{ $days === 1 ? $from->format('D d M Y') : $from->format('d M') . ' – ' . $to->format('d M Y') }}
                            </p>
                            <p class="truncate text-xs">
                                {{ $days }} {{ $days === 1 ? 'day' : 'days' }}{{ $off->reason ? ' · ' . $off->reason : '' }}
                            </p>
                        </div>

                        @if ($this->isAdmin())
                            <button type="button" wire:confirm="Remove these days off?"
                                    wire:click="removeTimeOff('{{ $from->toDateString() }}', '{{ $to->toDateString() }}')"
                                    class="rounded-lg px-2 py-1 text-xs font-medium text-red-500 hover:bg-red-500/10">
                                Remove
                            </button>
                        @endif
                    </li>
                @empty
                    <li class="rounded-xl border border-dashed border-gray-300 p-4 text-center dark:border-gray-700">
                        No days off planned.
                    </li>
                @endforelse
            </ul>

            @if ($this->isAdmin())
                <form wire:submit="addTimeOff" class="grid grid-cols-2 gap-3 border-t border-gray-100 pt-4 dark:border-gray-800">
                    <div class="w-44">
                        <x-main.forms.form-elements.default-inputs.date-picker-input wire:model.live="date" min="{{ today()->toDateString() }} " aria-label="From" />
                    </div>
                    <div class="w-44">
                        <x-main.forms.form-elements.default-inputs.date-picker-input wire:model.live="date" min="{{ today()->toDateString() }}" aria-label="To" />
                    </div>
                    {{--<label class="flex min-w-0 flex-col gap-1">From
                        <input type="date" wire:model="off_start" min="{{ today()->toDateString() }}" class="{{ $input }} w-full">
                    </label>
                    <label class="flex min-w-0 flex-col gap-1">To
                        <input type="date" wire:model="off_end" min="{{ today()->toDateString() }}" class="{{ $input }} w-full">
                    </label>--}}
                    <input type="text" wire:model="reason" placeholder="Reason (optional)" aria-label="Reason" class="{{ $input }} col-span-2">

                    @error('off_start') <p class="col-span-2 text-red-500">{{ $message }}</p> @enderror
                    @error('off_end') <p class="col-span-2 text-red-500">{{ $message }}</p> @enderror

                    <x-ui.button type="submit" class="col-span-2">Add days off</x-ui.button>
                </form>
            @endif
        </div>
    </section>

    <section x-show="tab === 'appointments'" x-cloak class="{{ $card }}">
        <input type="search" x-model="search" placeholder="Search patient or service" aria-label="Search appointments" class="{{ $input }} mb-3">
        <x-ui.table>
            <x-slot:head><th>When</th><th>Patient</th><th>For</th></x-slot:head>
            @forelse ($this->upcoming as $a)
                <tr x-show="@js(mb_strtolower($a->patient->full_name . ' ' . $a->service->name)).includes(search.trim().toLowerCase())">
                    <td>{{ $a->starts_at->format('D d M H:i') }}</td>
                    <td><a class="text-brand-500" href="{{ route('patients.show', $a->patient) }}">{{ $a->patient->full_name }}</a></td>
                    <td>{{ $a->service->name }}</td>
                </tr>
            @empty
                <tr><td colspan="3">Nothing booked.</td></tr>
            @endforelse
        </x-ui.table>
    </section>
</div>
