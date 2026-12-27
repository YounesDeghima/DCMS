<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Services\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A dentist manages their own hours and days off. */
class WorkingHoursController extends Controller
{
    private function dentist(Request $request)
    {
        return $request->user()->dentist ?? abort(403, 'Your account has no dentist profile yet.');
    }

    public function edit(Request $request)
    {
        $dentist = $this->dentist($request);

        return view('pages.clinic.hours', [
            'title' => 'My hours',
            'shifts' => $dentist->workingHours()->orderBy('start_time')->get()->groupBy('weekday'),
            'timeOff' => $dentist->timeOff()->whereDate('ends_at', '>=', today())->orderBy('starts_at')->get(),
        ]);
    }

    public function update(Request $request, Schedule $schedule)
    {
        $dentist = $this->dentist($request);
        $request->validate(['hours' => 'array', 'hours.*.*.*' => 'nullable|date_format:H:i']);
        $rows = [];

        foreach (config('clinic.open_days') as $day) {
            $previousEnd = null;
            foreach ([0, 1] as $i) {
                $start = $request->input("hours.$day.$i.start");
                $end = $request->input("hours.$day.$i.end");
                if (! $start && ! $end) {
                    continue;
                }
                if (! $start || ! $end || $start >= $end || ($previousEnd && $start < $previousEnd)) {
                    throw ValidationException::withMessages(['hours' => ucfirst($day).': give a start and a later end, and don’t let the two shifts overlap.']);
                }
                $rows[] = ['weekday' => $day, 'start_time' => $start, 'end_time' => $end];
                $previousEnd = $end;
            }
        }

        DB::transaction(function () use ($dentist, $rows) {
            $dentist->workingHours()->delete();
            foreach ($rows as $row) {
                $dentist->workingHours()->create($row);
            }
        });

        return back()->with('status', 'Hours saved.'.$this->warning($dentist, $schedule));
    }

    public function addTimeOff(Request $request, Schedule $schedule)
    {
        $dentist = $this->dentist($request);
        $data = $request->validate([
            'starts_at' => 'required|date|after_or_equal:today',
            'ends_at' => 'required|date|after_or_equal:starts_at',
            'reason' => 'nullable|string|max:255',
        ]);
        $dentist->timeOff()->create(array_merge($data, ['reason' => $data['reason'] ?? '']));

        return back()->with('status', 'Days off added.'.$this->warning($dentist, $schedule));
    }

    public function removeTimeOff(Request $request)
    {
        $data = $request->validate(['starts_at' => 'required|date', 'ends_at' => 'required|date']);
        $this->dentist($request)->timeOff()
            ->whereDate('starts_at', $data['starts_at'])->whereDate('ends_at', $data['ends_at'])->delete();

        return back()->with('status', 'Days off removed.');
    }

    /** Booked visits are never cancelled automatically; say how many need a call. */
    private function warning($dentist, Schedule $schedule): string
    {
        $count = $dentist->appointments()->where('status', 'confirmed')->where('starts_at', '>', now())->get()
            ->filter(fn ($a) => $schedule->problem($dentist, $a->starts_at, $a->ends_at, $a->id) !== null)->count();

        return $count ? " $count booked appointment(s) no longer fit. Ask reception to reschedule them." : '';
    }
}
