<?php

use App\Models\{Appointment, BookingRequest, Dentist, Patient, Service};
use App\Services\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Auth, DB};
use Livewire\Attributes\{Computed, Url};
use Livewire\Component;

new class extends Component {
    #[Url] public string $view = '';
    #[Url] public string $date = '';
    public string $dentistId = '';
    public ?int $openId = null;
    public ?array $picked = null; // ['dentist' => id, 'date' => 'Y-m-d', 'time' => 'H:i']. Not $slot: Livewire owns that name
    public string $search = '';
    public string $patientId = '';
    public string $serviceId = '';
    public string $newDate = '';
    public string $newTime = '';

    public function mount(): void
    {
        if (! in_array($this->view, $this->views(), true)) {
            $this->view = $this->role() === 'dentist' ? 'week' : 'month';
        }
        $this->date = $this->day()->toDateString();
    }

    public function boot(): void
    {
        abort_unless(in_array(Auth::user()?->role, ['admin', 'receptionist', 'dentist', 'patient'], true), 403);
    }

    public function views(): array { return $this->role() === 'patient' ? ['month'] : ['day', 'week', 'month']; }
    public function updatedDentistId(): void { $this->close(); }
    public function role(): string { return Auth::user()->role; }
    public function front(): bool { return in_array($this->role(), ['admin', 'receptionist'], true); }
    public function day(): Carbon { return rescue(fn () => Carbon::parse($this->date ?: today()), today(), false)->startOfDay(); }

    #[Computed]
    public function patients()
    {
        return Auth::user()->familyPatients()->get();
    }

    /** Every query goes through here, so nobody sees more than their role allows. */
    private function visible()
    {
        return Appointment::query()
            ->when($this->role() === 'dentist', fn ($q) => $q->where('dentist_id', Auth::user()->dentist?->id ?? 0))
            ->when($this->role() === 'patient', fn ($q) => $q->whereIn('patient_id', $this->patients->pluck('id')));
    }

    public function range(): array
    {
        $d = $this->day();
        return match ($this->view) {
            'day' => [$d, $d->copy()->endOfDay()],
            'week' => [$d->copy()->startOfWeek(Carbon::SUNDAY), $d->copy()->endOfWeek(Carbon::SATURDAY)],
            default => [$d->copy()->startOfMonth()->startOfWeek(Carbon::SUNDAY), $d->copy()->endOfMonth()->endOfWeek(Carbon::SATURDAY)],
        };
    }

    #[Computed]
    public function visits()
    {
        return $this->visible()->with(['patient', 'service', 'dentist.user'])
            ->whereBetween('starts_at', $this->range())
            ->whereNotIn('status', ['cancelled', 'no_show'])
            ->when($this->front() && $this->dentistId, fn ($q) => $q->where('dentist_id', $this->dentistId))
            ->orderBy('starts_at')->get();
    }

    #[Computed]
    public function dentists()
    {
        return Dentist::with(['user', 'workingHours', 'timeOff'])
            ->when($this->role() === 'dentist', fn ($q) => $q->where('user_id', Auth::id()))->get();
    }

    #[Computed]
    public function requests()
    {
        return $this->front()
            ? BookingRequest::with('service')->where('status', 'pending')->whereBetween('preferred_date', $this->range())
                ->when($this->dentistId, fn ($q) => $q->where(fn ($w) => $w->whereNull('requested_dentist_id')->orWhere('requested_dentist_id', $this->dentistId)))
                ->get()
                ->groupBy(fn ($r) => $r->preferred_date->toDateString())
            : collect();
    }

    public function move(int $step): void
    {
        $d = $this->day();
        $this->date = (match ($this->view) {
            'day' => $d->addDays($step), 'week' => $d->addWeeks($step), default => $d->addMonthsNoOverflow($step),
        })->toDateString();
        $this->close();
    }

    public function show(string $view, ?string $date = null): void
    {
        abort_unless(in_array($view, $this->views(), true), 422);
        [$this->view, $this->date] = [$view, $date ?? $this->date];
        $this->close();
    }

    public function close(): void
    {
        $this->reset('openId', 'picked', 'search', 'patientId', 'serviceId', 'newDate', 'newTime');
        $this->resetValidation();
        unset($this->visits, $this->requests);
    }

    public function open(int $id): void
    {
        $this->close();
        $a = $this->visible()->findOrFail($id);
        [$this->openId, $this->newDate, $this->newTime] = [$a->id, $a->starts_at->toDateString(), $a->starts_at->format('H:i')];
    }

    public function updatedDate(): void { $this->date = $this->day()->toDateString(); $this->close(); }

    public function choosePatient(int $id): void
    {
        abort_unless($this->front() && $this->picked, 403);
        $this->patientId = (string) Patient::findOrFail($id)->id;
        $this->search = '';
    }

    /** Every typed word must match the first name, last name or phone. */
    #[Computed]
    public function matches()
    {
        $words = preg_split('/\s+/', trim($this->search), -1, PREG_SPLIT_NO_EMPTY);
        if (! $this->front() || ! $words) {
            return collect();
        }
        $q = Patient::query();
        foreach ($words as $word) {
            $q->where(fn ($w) => $w->where('first_name', 'like', "$word%")->orWhere('last_name', 'like', "$word%")->orWhere('phone_number', 'like', "%$word%"));
        }

        return $q->orderBy('first_name')->orderBy('last_name')->limit(8)->get();
    }

    public function canMove(Appointment $a): bool
    {
        return $this->front() && in_array($a->status, ['pending', 'confirmed', 'checked_in'], true);
    }

    public function reschedule(Schedule $schedule): void
    {
        $this->validate(['newDate' => 'required|date_format:Y-m-d', 'newTime' => 'required|date_format:H:i'], attributes: ['newDate' => 'day', 'newTime' => 'time']);
        DB::transaction(function () use ($schedule) {
            $a = $this->visible()->lockForUpdate()->findOrFail($this->openId);
            abort_unless($this->canMove($a), 403);
            $start = Carbon::parse("{$this->newDate} {$this->newTime}");
            $end = $schedule->ensureFree($a->dentist, $start, (int) abs($a->starts_at->diffInMinutes($a->ends_at)), $a->id);
            $a->update(['starts_at' => $start, 'ends_at' => $end, 'status' => 'confirmed']);
        });
        $this->date = $this->newDate;
        $this->close();
        $this->dispatch('appointments-changed');
    }

    /** The one list of who may do what. Buttons and the server both use it. */
    public function actions(Appointment $a): array
    {
        $active = in_array($a->status, ['pending', 'confirmed', 'checked_in'], true);
        $waiting = $active && $a->status !== 'checked_in';

        return array_filter(match ($this->role()) {
            'admin', 'receptionist' => [
                'checked_in' => $waiting ? 'Check in' : null,
                'completed' => $active ? 'Complete' : null,
                'no_show' => $waiting ? 'No show' : null,
                'cancelled' => $active ? 'Cancel visit' : null,
                'confirmed' => $this->role() === 'admin' && $a->status === 'completed' ? 'Undo complete' : null,
            ],
            'dentist' => [
                'completed' => $active ? 'Complete' : null,
                'confirmed' => $a->status === 'completed' ? 'Undo complete' : null,
            ],
            'patient' => ['cancelled' => $waiting && $a->starts_at->isFuture() ? 'Cancel visit' : null],
            default => [],
        });
    }

    public function setStatus(string $status): void
    {
        DB::transaction(function () use ($status) {
            $a = $this->visible()->lockForUpdate()->findOrFail($this->openId);
            abort_unless(array_key_exists($status, $this->actions($a)), 403);
            $a->update(['status' => $status]);
            if ($status === 'completed') {
                $a->recordTreatment();
            }
        });
        $this->close();
        $this->dispatch('appointments-changed');
    }

    public function pick(int $dentist, string $date, string $time): void
    {
        abort_unless($this->front() && Carbon::hasFormat($date, 'Y-m-d') && Carbon::hasFormat($time, 'H:i'), 403);
        $this->close();
        $this->picked = compact('dentist', 'date', 'time');
    }

    public function book(Schedule $schedule): void
    {
        abort_unless($this->front() && $this->picked, 403);
        $this->validate(['patientId' => 'required|exists:patients,id', 'serviceId' => 'required|exists:services,id'],
            attributes: ['patientId' => 'patient', 'serviceId' => 'service']);

        DB::transaction(function () use ($schedule) {
            $dentist = Dentist::lockForUpdate()->findOrFail($this->picked['dentist']);
            $start = Carbon::parse($this->picked['date'])->setTimeFromTimeString($this->picked['time']);
            $end = $schedule->ensureFree($dentist, $start, Service::findOrFail($this->serviceId)->duration);
            Patient::findOrFail($this->patientId)->appointments()->create([
                'dentist_id' => $dentist->id, 'service_id' => $this->serviceId, 'starts_at' => $start, 'ends_at' => $end,
                'status' => 'confirmed', 'source' => 'desk', 'created_by' => Auth::id(),
            ]);
        });
        $this->close();
    }
};
?>

@php
    $role = $this->role();
    $front = $this->front();
    $isPatient = $role === 'patient';
    $day = $this->day();
    [$from, $to] = $this->range();
    $byDay = $this->visits->groupBy(fn ($a) => $a->starts_at->toDateString());
    // By id, so every dentist gets a different colour without any setup
    $palette = ['#465fff', '#12b76a', '#f79009', '#f04438', '#7a5af8', '#0ba5ec', '#ee46bc', '#669f2a'];
    $color = fn ($id) => $palette[$id % count($palette)];
    $label = fn ($s) => ucfirst(str_replace('_', ' ', $s));
    $mark = fn ($s) => ['pending' => '?', 'checked_in' => '●', 'completed' => '✓'][$s] ?? '';
    $tint = ['pending' => 'rgba(247,144,9,.18)', 'confirmed' => 'rgba(70,95,255,.14)', 'checked_in' => 'rgba(122,90,248,.24)', 'completed' => 'rgba(18,183,106,.18)'];
    $btn = 'rounded-lg border border-gray-300 px-3 py-1.5 text-sm dark:border-gray-700';
    $primary = 'rounded-lg border border-brand-500 bg-brand-500 px-3 py-1.5 text-sm text-white';
    $input = 'h-11 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm dark:border-gray-700 dark:bg-gray-900';
    $drawer = 'fixed inset-y-0 right-0 z-[99999] w-full max-w-sm space-y-3 overflow-y-auto border-l border-gray-200 bg-white p-5 shadow-xl dark:border-gray-800 dark:bg-gray-900';
@endphp

<div class="space-y-4 text-gray-800 dark:text-white/90">
<x-ui.card>
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2">
            <button type="button" class="{{ $btn }}" wire:click="move(-1)" aria-label="Previous">‹</button>
            <button type="button" class="{{ $btn }}" wire:click="show(@js($view), @js(today()->toDateString()))">Today</button>
            <button type="button" class="{{ $btn }}" wire:click="move(1)" aria-label="Next">›</button>
            <h2 class="text-lg font-semibold">{{ $view === 'week' ? 'Week of '.$from->format('d F Y') : $day->format($view === 'month' ? 'F Y' : 'l d F Y') }}</h2>
            <span wire:loading.delay class="text-sm text-gray-500" role="status">Loading…</span>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <input type="date" wire:model.live="date" aria-label="Go to date" class="{{ $btn }} bg-transparent">
            @if (! $isPatient)
                <div class="flex rounded-lg bg-gray-100 p-1 dark:bg-gray-800">
                    @foreach ($this->views() as $v)
                        <button type="button" wire:click="show('{{ $v }}')" aria-pressed="{{ $view === $v ? 'true' : 'false' }}" @class(['rounded-md px-3 py-1 text-sm', 'bg-brand-500 text-white' => $view === $v])>{{ ucfirst($v) }}</button>
                    @endforeach
                </div>
            @else
                <a class="{{ $primary }}" href="{{ route('home') }}#book">Ask for an appointment</a>
            @endif
            @if ($front)
                <select wire:model.live="dentistId" aria-label="Dentist" class="{{ $input }} sm:w-56">
                    <option value="">All dentists</option>
                    @foreach ($this->dentists as $d) <option value="{{ $d->id }}">{{ $d->name }}</option> @endforeach
                </select>
            @endif
        </div>
    </div>

    <div class="mb-3 flex flex-wrap gap-3 text-xs">
        @if ($front)
            @foreach ($this->dentists as $d)
                <span><span class="inline-block h-3 w-3 rounded-full align-middle" style="background: {{ $color($d->id) }}"></span> {{ $d->name }}</span>
            @endforeach
        @endif
        @foreach ($tint as $status => $bg)
            <span class="rounded px-2" style="background: {{ $bg }}">{{ $mark($status) }} {{ $label($status) }}</span>
        @endforeach
    </div>
    @if ($role === 'dentist' && $this->dentists->isEmpty())
        <p class="mb-3 rounded-lg border border-gray-300 p-3 text-sm dark:border-gr>Your account has no dentist profile yet, so no visits can show. Ask the admin to add it under Dentists.</p>
    @endif

    @if ($view !== 'month')
        @php
            $team = $this->dentists->when($front && $dentistId, fn ($c) => $c->where('id', (int) $dentistId))->values();
            // Day: one column per dentist. Week: one column per day.
            $columns = $view === 'day'
                ? $team->map(fn ($d) => ['date' => $day, 'team' => collect([$d]), 'dentist' => $d, 'visits' => $this->visits->where('dentist_id', $d->id)])
                : collect(range(0, 6))->map(fn ($i) => ['date' => $from->copy()->addDays($i), 'team' => $team,
                    'dentist' => $team->count() === 1 ? $team->first() : null, 'visits' => $byDay->get($from->copy()->addDays($i)->toDateString(), collect())]);
            $mins = fn ($t) => (int) substr($t, 0, 2) * 60 + (int) substr($t, 3, 2);
            $shifts = $columns->flatMap(fn ($c) => $c['team']->flatMap->workingHours->where('weekday', strtolower($c['date']->englishDayOfWeek)));
            $starts = [...$shifts->map(fn ($h) => $mins($h->start_time))->values(), ...$this->visits->map(fn ($a) => $mins($a->starts_at->format('H:i')))->values()];
            $ends = [...$shifts->map(fn ($h) => $mins($h->end_time))->values(), ...$this->visits->map(fn ($a) => $mins($a->ends_at->format('H:i')))->values()];
            // Never draw the night: anything outside these hours is listed above the grid
            $first = $mins(config('clinic.calendar_from', '07:00'));
            $last = $mins(config('clinic.calendar_to', '20:00'));
            $open = intdiv(max($first, min(array_filter($starts, fn ($m) => $m >= $first && $m < $last) ?: [480])), 30) * 30;
            $close = (int) ceil(min($last, max(array_filter($ends, fn ($m) => $m <= $last && $m > $open) ?: [1080])) / 30) * 30;
            $outside = $columns->flatMap(fn ($c) => $c['visits'])->filter(fn ($a) => $mins($a->starts_at->format('H:i')) < $open || $mins($a->ends_at->format('H:i')) > $close);
            $px = 2; // pixels per minute
            $clock = fn ($m) => sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
        @endphp
        @if ($view === 'day')
            @foreach ($this->requests->get($day->toDateString(), []) as $r)
                <a wire:key="r-{{ $r->id }}" href="{{ route('requests.index') }}" class="mb-2 block rounded-lg border border-dashed border-gray-400 p-2 text-sm">Waiting request: {{ $r->first_name }} {{ $r->last_name }}, {{ $r->service?->name }}, {{ substr($r->preferred_time ?? '', 0, 5) }}</a>
            @endforeach
        @elseif ($front && $team->count() > 1)
            <p class="mb-2 text-sm text-gray-500">Choose one dentist to book from the week view.</p>
        @endif
        @if ($outside->isNotEmpty())
            <div class="mb-2 flex flex-wrap items-center gap-2 text-sm">Outside clinic hours:
                @foreach ($outside as $a) <button type="button" class="{{ $btn }}" wire:key="v-{{ $a->id }}" wire:click="open({{ $a->id }})">{{ $a->starts_at->format('D H:i') }} {{ $a->patient->full_name }}</button> @endforeach
            </div>
        @endif
        {{-- A new key per period makes Livewire rebuild the grid instead of reusing old tiles --}}
        <div class="overflow-auto" style="max-height: 70vh" dir="ltr" wire:key="grid-{{ $view }}-{{ $from->toDateString() }}-{{ $dentistId }}">
            <div @class(['flex gap-1 text-xs', 'min-w-[900px]' => $view === 'week'])>
                <div class="sticky left-0 z-20 w-12 shrink-0 bg-white pt-8 dark:bg-gray-900">
                    @for ($m = $open; $m < $close; $m += 30) <div style="height: {{ 30 * $px }}px">{{ $clock($m) }}</div> @endfor
                </div>
                @foreach ($columns as $col)
                    @php
                        $date = $col['date'];
                        $key = $date->toDateString();
                        $d = $col['dentist'];
                        $weekday = strtolower($date->englishDayOfWeek);
                        $working = $col['team']->reject(fn ($x) => $x->timeOff->contains(fn ($o) => $date->between($o->starts_at, $o->ends_at)));
                        $hours = in_array($weekday, config('clinic.open_days')) ? $working->flatMap->workingHours->where('weekday', $weekday) : collect();
                        // Visits that overlap sit side by side
                        $tiles = []; $group = []; $lanes = []; $until = 0;
                        foreach ($col['visits']->diff($outside)->sortBy('starts_at') as $a) {
                            $start = $mins($a->starts_at->format('H:i'));
                            $end = $mins($a->ends_at->format('H:i'));
                            if ($group && $start >= $until) {
                                foreach ($group as $t) { $tiles[] = $t + ['of' => count($lanes)]; }
                                $group = []; $lanes = [];
                            }
                            for ($lane = 0; isset($lanes[$lane]) && $lanes[$lane] > $start; $lane++);
                            $lanes[$lane] = $end;
                            $until = max($until, $end);
                            $group[] = compact('a', 'start', 'end', 'lane');
                        }
                        foreach ($group as $t) { $tiles[] = $t + ['of' => count($lanes)]; }
                    @endphp
                    <div class="flex-1" style="min-width: {{ max($view === 'day' ? 160 : 110, 90 * collect($tiles)->max('of')) }}px" wire:key="col-{{ $key }}-{{ $view === 'day' ? $d->id : 'all' }}">
                        @if ($view === 'day')
                            <div class="sticky top-0 z-10 h-8 truncate border-b-4 bg-white font-medium dark:bg-gray-900" style="border-color: {{ $color($d->id) }}">{{ $d->name }}{{ $working->isEmpty() ? ' (time off)' : '' }}</div>
                        @else
                            <button type="button" wire:click="show('day', '{{ $key }}')" @class(['sticky top-0 z-10 h-8 w-full truncate border-b-4 bg-white font-medium dark:bg-gray-900', 'border-brand-500 text-brand-500' => $date->isToday(), 'border-gray-200 dark:border-gray-800' => ! $date->isToday()])>
                                {{ $date->format('D d') }}{{ $d && $working->isEmpty() ? ' (off)' : '' }}{{ $this->requests->has($key) ? ' · '.$this->requests[$key]->count().' waiting' : '' }}
                            </button>
                        @endif
                        <div class="relative bg-gray-100 dark:bg-gray-800" style="height: {{ ($close - $open) * $px }}px">
                            @for ($m = $open; $m < $close; $m += 30)
                                @if ($hours->contains(fn ($h) => $mins($h->start_time) <= $m && $mins($h->end_time) > $m))
                                    @php $bookable = $front && $d && $date->copy()->addMinutes($m)->isFuture(); @endphp
                                    <button type="button" wire:key="s-{{ $key }}-{{ $d?->id ?? 'all' }}-{{ $m }}" @disabled(! $bookable)
                                        @if ($bookable) wire:click="pick({{ $d->id }}, '{{ $key }}', '{{ $clock($m) }}')" aria-label="Book {{ $d->name }} on {{ $key }} at {{ $clock($m) }}" @endif
                                        @class(['group absolute inset-x-0 border-b border-gray-200 text-brand-500 dark:border-gray-800', 'bg-white enabled:hover:bg-brand-50 dark:bg-gray-900' => $date->copy()->addMinutes($m + 30)->isFuture(), 'bg-gray-50 dark:bg-gray-800' => ! $date->copy()->addMinutes($m + 30)->isFuture()])
                                        style="top: {{ ($m - $open) * $px }}px; height: {{ 30 * $px }}px">@if ($bookable)<span class="opacity-0 group-hover:opacity-100">+ Book {{ $clock($m) }}</span>@endif</button>
                                @endif
                            @endfor
                            @if ($date->isToday() && ($now = now()->hour * 60 + now()->minute) >= $open && $now < $close)
                                <div class="pointer-events-none absolute inset-x-0 z-[5]" style="top: {{ ($now - $open) * $px }}px; border-top: 2px solid #f04438" title="Now"></div>
                            @endif
                            @foreach ($tiles as $t)
                                @php $a = $t['a']; @endphp
                                <button type="button" wire:click="open({{ $a->id }})" wire:key="v-{{ $a->id }}"
                                    title="{{ $a->starts_at->format('H:i') }} {{ $a->patient->full_name }}, {{ $a->service->name }}, {{ $a->dentist->name }}"
                                    class="absolute overflow-hidden rounded border border-l-4 bg-white px-1 text-left leading-tight dark:bg-gray-900"
                                    style="background-image: linear-gradient({{ $tint[$a->status] ?? 'transparent' }}, {{ $tint[$a->status] ?? 'transparent' }}); border-color: {{ $color($a->dentist_id) }}; top: {{ ($t['start'] - $open) * $px }}px; height: {{ ($t['end'] - $t['start']) * $px }}px; left: {{ round($t['lane'] / $t['of'] * 100, 2) }}%; width: {{ round(100 / $t['of'], 2) }}%">
                                    <b>{{ $mark($a->status) }} {{ $a->patient->full_name }}</b><br>{{ $a->starts_at->format('H:i') }} · {{ $a->service->name }}, {{ $label($a->status) }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @else
        @if ($isPatient)
            <div class="space-y-2 sm:hidden">
                @forelse ($this->visits->filter(fn ($a) => $a->starts_at->isSameMonth($day)) as $a)
                    <button type="button" wire:key="p-{{ $a->id }}" wire:click="open({{ $a->id }})" class="{{ $btn }} block w-full text-left"><b>{{ $a->starts_at->format('D d M, H:i') }}</b><br>{{ $a->service->name }} with {{ $a->dentist->name }}</button>
                @empty
                    <p class="text-sm">No visits this month.</p>
                @endforelse
            </div>
        @endif
        <div @class(['overflow-x-auto', 'hidden sm:block' => $isPatient]) wire:key="month-{{ $from->toDateString() }}-{{ $dentistId }}">
            <div @class(['grid grid-cols-7 gap-1 text-xs', 'min-w-[700px]' => ! $isPatient])>
                @foreach (range(0, 6) as $i) <div class="font-medium text-gray-500">{{ $from->copy()->addDays($i)->format('D') }}</div> @endforeach
                @for ($d = $from->copy(); $d <= $to; $d->addDay())
                    @php
                        $key = $d->toDateString();
                        $list = $byDay->get($key, collect());
                        $shown = $isPatient ? $list : $list->take(3);
                    @endphp
                    <div wire:key="d-{{ $key }}" @class(['min-h-24 min-w-0 rounded-lg border p-1', 'border-brand-500' => $d->isToday(), 'border-gray-200 dark:border-gray-800' => ! $d->isToday(), 'opacity-40' => ! $d->isSameMonth($day)])>
                        @if ($isPatient)
                            <div class="font-medium">{{ $d->format('j') }}</div>
                        @else
                            <button type="button" class="w-full text-left font-medium" wire:click="show('day', '{{ $key }}')">{{ $d->format('j') }}</button>
                        @endif
                        @foreach ($shown as $a)
                            <button type="button" wire:click="open({{ $a->id }})" wire:key="m-{{ $a->id }}" class="mt-1 block w-full truncate rounded border-l-4 pl-1 text-left" style="border-color: {{ $color($a->dentist_id) }}; background: {{ $tint[$a->status] ?? 'transparent' }}">
                                {{ $mark($a->status) }} {{ $a->starts_at->format('H:i') }} {{ $isPatient ? $a->service->name : $a->patient->full_name }}
                            </button>
                        @endforeach
                        @if ($list->count() > $shown->count()) <button type="button" class="mt-1 text-brand-500" wire:click="show('day', '{{ $key }}')">+{{ $list->count() - $shown->count() }} more</button> @endif
                        @if ($this->requests->has($key)) <div class="text-brand-500">{{ $this->requests[$key]->count() }} waiting</div> @endif
                    </div>
                @endfor
            </div>
        </div>
    @endif
</x-ui.card>

@if ($openId && ($a = $this->visits->firstWhere('id', $openId)))
    <div class="fixed inset-y-0 right-0 z-[99999] w-full max-w-sm space-y-3 overflow-y-auto border-l border-gray-200 bg-white p-5 shadow-xl dark:border-gray-800 dark:bg-gray-900" wire:keydown.escape.window="close">
        <button type="button" class="{{ $btn }}" wire:click="close">Close</button>
        <h3 class="text-lg font-semibold">{{ $a->patient->full_name }}</h3>
        <p>{{ $a->starts_at->format('D d M, H:i') }} to {{ $a->ends_at->format('H:i') }}</p>
        <p>{{ $a->service->name }} with {{ $a->dentist->name }}</p>
        <p>Status: {{ $label($a->status) }}</p>
        @unless ($isPatient)
            <p>Phone: <span dir="ltr">{{ $a->patient->phone_number }}</span></p>
            @if ($a->notes) <p>Notes: {{ $a->notes }}</p> @endif
            <a class="block text-brand-500" href="{{ route('patients.show', $a->patient) }}">Open patient record</a>
        @endunless
        <div class="flex flex-wrap gap-2">
            @foreach ($this->actions($a) as $status => $text)
                <button type="button" wire:key="act-{{ $status }}" wire:click="setStatus('{{ $status }}')"
                    class="{{ $status === 'completed' ? $primary : ($status === 'cancelled' ? $btn.' text-red-500' : $btn) }}"
                    @if (in_array($status, ['completed', 'no_show', 'cancelled'])) wire:confirm="{{ $text }}: are you sure?" @endif>{{ $text }}</button>
            @endforeach
        </div>
        @if ($this->canMove($a))
            <form wire:submit="reschedule" class="space-y-2 border-t border-gray-200 pt-3 dark:border-gray-800">
                <b class="text-sm">Move to</b>
                <input type="date" class="{{ $input }}" wire:model="newDate" min="{{ today()->toDateString() }}" aria-label="New day">
                <input type="time" class="{{ $input }}" wire:model="newTime" step="900" aria-label="New time">
                @foreach ($errors->all() as $error) <p class="text-sm text-red-500">{{ $error }}</p> @endforeach
                <button type="submit" class="{{ $btn }}">Move visit</button>
            </form>
        @endif
        @if ($front) <a class="block text-brand-500" href="{{ route('appointments.edit', $a) }}">Edit or reschedule (dentist, service)</a> @endif
    </div>
@endif

@if ($picked && $front)
    <form wire:submit="book" class="fixed inset-y-0 right-0 z-[99999] w-full max-w-sm space-y-3 overflow-y-auto border-l border-gray-200 bg-white p-5 shadow-xl dark:border-gray-800 dark:bg-gray-900">
        <button type="button" class="{{ $btn }}" wire:click="close">Close</button>
        <h3 class="text-lg font-semibold">Book {{ \Illuminate\Support\Carbon::parse($picked['date'])->format('D d M') }} at {{ $picked['time'] }}</h3>
        <p>{{ $this->dentists->firstWhere('id', $picked['dentist'])?->name }}</p>
        @if ($patientId && ($chosen = Patient::find($patientId)))
            <div class="{{ $btn }} flex items-center justify-between">{{ $chosen->full_name }}, {{ $chosen->phone_number }}
                <button type="button" class="text-brand-500" wire:click="$set('patientId', '')">Change</button></div>
        @else
            <input type="search" class="{{ $input }}" wire:model.live.debounce.200ms="search" placeholder="Type the patient’s name or phone" aria-label="Patient" autocomplete="off">
            @if (trim($search) !== '')
                <div class="divide-y divide-gray-200 rounded-lg border border-gray-300 dark:divide-gray-800 dark:border-gray-700">
                    @forelse ($this->matches as $p)
                        <button type="button" wire:key="pt-{{ $p->id }}" wire:click="choosePatient({{ $p->id }})" class="block w-full px-3 py-2 text-left text-sm hover:bg-brand-50 dark:hover:bg-gray-800">{{ $p->full_name }}, {{ $p->phone_number }}</button>
                    @empty
                        <p class="px-3 py-2 text-sm">No patient matches.</p>
                    @endforelse
                </div>
            @endif
        @endif
        <select class="{{ $input }}" wire:model="serviceId" aria-label="Service">
            <option value="">Choose a service</option>
            @php
                $chair = $this->dentists->firstWhere('id', $picked['dentist']);
                $at = \Illuminate\Support\Carbon::parse($picked['date'].' '.$picked['time']);
            @endphp
            @foreach (Service::where('is_active', true)->orderBy('name')->get() as $s)
                @php $why = $chair ? app(\App\Services\Schedule::class)->problem($chair, $at, $at->copy()->addMinutes($s->duration)) : null; @endphp
                <option value="{{ $s->id }}" @disabled($why)>{{ $s->name }} ({{ $s->duration }} min){{ $why ? ' – does not fit here' : '' }}</option>
            @endforeach
        </select>
        @foreach ($errors->all() as $error) <p class="text-sm text-red-500">{{ $error }}</p> @endforeach
        <button type="submit" class="{{ $btn }} bg-brand-500 text-white">Book visit</button>
    </form>
@endif
</div>
