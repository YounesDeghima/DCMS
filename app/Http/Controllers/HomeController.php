<?php

namespace App\Http\Controllers;

use App\Models\Dentist;
use App\Models\Service;
use App\Models\WorkingHour;

class HomeController extends Controller
{
    public function __invoke()
    {
        return view('pages.guest.home', [
            'title' => 'Welcome',
            'services' => Service::where('is_active', true)->orderBy('name')->get(),
            'dentists' => Dentist::with('user')->get(),
            'hours' => $this->openingHours(),
        ]);
    }

    /**
     * Clinic opening hours: the dentists' shifts merged per day.
     * Accepts both weekday conventions (0-6 with Sunday = 0, or ISO 1-7 with Sunday = 7).
     */
    private function openingHours(): array
    {
        $shifts = WorkingHour::orderBy('start_time')->get()
            ->groupBy(fn (WorkingHour $hour) => (int) $hour->weekday % 7);

        $days = [0 => 'Sunday', 1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday'];
        $week = [];

        foreach ($days as $number => $name) {
            $slots = [];

            foreach ($shifts->get($number, collect()) as $shift) {
                $start = substr($shift->start_time, 0, 5);
                $end = substr($shift->end_time, 0, 5);
                $last = count($slots) - 1;

                if ($last >= 0 && $start <= $slots[$last][1]) {
                    $slots[$last][1] = max($slots[$last][1], $end);
                } else {
                    $slots[] = [$start, $end];
                }
            }

            $week[$name] = $slots;
        }

        return $week;
    }
}
