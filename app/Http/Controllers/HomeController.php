<?php

namespace App\Http\Controllers;

use App\Models\Dentist;
use App\Models\Service;
use App\Models\WorkingHour;
use App\Services\Schedule;

class HomeController extends Controller
{
    public function __invoke(Schedule $schedule)
    {
        $dentists = Dentist::with(['user', 'workingHours', 'timeOff'])->get();

        return view('pages.guest.home', [
            'title' => 'Welcome',
            'services' => Service::where('is_active', true)->orderBy('name')->get(),
            'dentists' => $dentists,
            'freeDays' => $dentists->mapWithKeys(fn ($d) => [$d->id => $schedule->earliestFreeDay($d)]),
            'hours' => $this->openingHours(),
        ]);
    }

    /** Clinic opening hours: the dentists' shifts merged per day. */
    private function openingHours(): array
    {
        $shifts = WorkingHour::orderBy('start_time')->get()->groupBy('weekday');
        $week = [];

        foreach (['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'] as $day) {
            $slots = [];
            foreach (in_array($day, config('clinic.open_days')) ? $shifts->get($day, collect()) : [] as $shift) {
                $start = substr($shift->start_time, 0, 5);
                $end = substr($shift->end_time, 0, 5);
                $last = count($slots) - 1;

                if ($last >= 0 && $start <= $slots[$last][1]) {
                    $slots[$last][1] = max($slots[$last][1], $end);
                } else {
                    $slots[] = [$start, $end];
                }
            }
            $week[ucfirst($day)] = $slots;
        }

        return $week;
    }
}
