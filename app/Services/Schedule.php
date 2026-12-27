<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Dentist;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Who is free, and when. */
class Schedule
{
    private const BUSY = ['pending', 'confirmed', 'checked_in', 'completed'];

    /** Returns why the dentist cannot take this time, or null if free. */
    public function problem(Dentist $dentist, Carbon $start, Carbon $end, ?int $ignoreId = null): ?string
    {
        $day = strtolower($start->englishDayOfWeek);

        if (! in_array($day, config('clinic.open_days'))) {
            return 'The clinic is closed that day.';
        }

        $inShift = $dentist->workingHours()->where('weekday', $day)->get()->contains(fn ($h) =>
            substr($h->start_time, 0, 5) <= $start->format('H:i') && substr($h->end_time, 0, 5) >= $end->format('H:i'));

        if (! $inShift || ! $start->isSameDay($end)) {
            return 'That time is outside the dentist’s working hours.';
        }

        if ($dentist->timeOff()->whereDate('starts_at', '<=', $start)->whereDate('ends_at', '>=', $start)->exists()) {
            return 'The dentist is off that day.';
        }

        $clash = Appointment::where('dentist_id', $dentist->id)
            ->whereIn('status', self::BUSY)
            ->where('starts_at', '<', $end)
            ->where('ends_at', '>', $start)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();

        return $clash ? 'The dentist already has an appointment at that time.' : null;
    }

    /**
     * Every time step of a day, with whether a visit of this length can start then.
     * Without a dentist, a time is free if any dentist is free.
     *
     * @return array<int, array{time: string, free: bool}>
     */
    public function slots(Carbon $date, int $minutes, ?int $dentistId = null, ?int $ignoreId = null): array
    {
        $all = Dentist::with(['workingHours', 'timeOff',
            'appointments' => fn ($q) => $q->whereIn('status', self::BUSY)->whereDate('starts_at', $date)
                ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))])->get();
        $hours = $all->flatMap->workingHours;

        if ($hours->isEmpty() || ! in_array(strtolower($date->englishDayOfWeek), config('clinic.open_days'))
            || $date->isBefore(today()) || $date->isAfter(today()->addDays(config('clinic.booking_days_ahead')))) {
            return [];
        }

        $day = strtolower($date->englishDayOfWeek);
        $dentists = $dentistId ? $all->where('id', $dentistId) : $all;
        $time = $date->copy()->setTimeFromTimeString($hours->min('start_time'));
        $close = $date->copy()->setTimeFromTimeString($hours->max('end_time'));
        $slots = [];

        for (; $time < $close; $time->addMinutes(config('clinic.picker_step_minutes'))) {
            $end = $time->copy()->addMinutes($minutes);
            $working = fn (Dentist $d, $until) => ! $d->timeOff->contains(fn ($o) => $date->between($o->starts_at, $o->ends_at))
                && $d->workingHours->contains(fn ($h) => $h->weekday === $day
                    && substr($h->start_time, 0, 5) <= $time->format('H:i') && substr($h->end_time, 0, 5) >= $until);
            $booked = fn (Dentist $d) => $d->appointments->contains(fn ($a) => $a->starts_at < $end && $a->ends_at > $time);

            $reason = match (true) {
                ! $time->isFuture() => 'past',
                $dentists->contains(fn ($d) => $working($d, $end->format('H:i')) && ! $booked($d)) => null,
                $dentists->contains(fn ($d) => $working($d, $end->format('H:i'))) => 'booked',
                $dentists->contains(fn ($d) => $working($d, $time->copy()->addMinute()->format('H:i'))) => 'short',
                default => 'off',
            };

            $slots[] = ['time' => $time->format('H:i'), 'free' => $reason === null, 'reason' => $reason];
        }

        return $slots;
    }

    /** Throws a form error when the time cannot be booked. */
    public function ensureFree(Dentist $dentist, Carbon $start, int $minutes, ?int $ignoreId = null): Carbon
    {
        $end = $start->copy()->addMinutes($minutes);
        $problem = $start->isPast() ? 'Choose a time in the future.' : $this->problem($dentist, $start, $end, $ignoreId);

        if ($problem) {
            throw ValidationException::withMessages(['starts_at' => $problem]);
        }

        return $end;
    }

    /** First day (from tomorrow) with a free slot long enough for the visit. */
    public function earliestFreeDay(Dentist $dentist, int $minutes = 30): ?Carbon
    {
        $hours = $dentist->workingHours;
        $off = $dentist->timeOff;
        $booked = $dentist->appointments()->whereIn('status', self::BUSY)->where('starts_at', '>=', today())->get();

        for ($i = 1; $i <= config('clinic.booking_days_ahead'); $i++) {
            $date = today()->addDays($i);
            $day = strtolower($date->englishDayOfWeek);

            if (! in_array($day, config('clinic.open_days'))
                || $off->contains(fn ($o) => $date->between($o->starts_at, $o->ends_at))) {
                continue;
            }

            foreach ($hours->where('weekday', $day) as $shift) {
                $start = $date->copy()->setTimeFromTimeString($shift->start_time);
                $close = $date->copy()->setTimeFromTimeString($shift->end_time);

                for (; $start->copy()->addMinutes($minutes) <= $close; $start->addMinutes(config('clinic.slot_minutes'))) {
                    $end = $start->copy()->addMinutes($minutes);
                    if (! $booked->contains(fn ($a) => $a->starts_at < $end && $a->ends_at > $start)) {
                        return $date;
                    }
                }
            }
        }

        return null;
    }
}
