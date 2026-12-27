<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\TimeOff;
use App\Models\WorkingHour;
use App\Services\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Times of one day, marked free or not. Says nothing about who booked. */
class SlotController extends Controller
{
    public function __invoke(Request $request, Schedule $schedule)
    {
        $data = $request->validate([
            'date' => 'required|date_format:Y-m-d',
            'dentist_id' => 'nullable|integer|exists:dentists,id',
            'service_id' => 'required|integer|exists:services,id',
            'ignore' => 'nullable|integer',
        ]);

        $date = Carbon::parse($data['date']);
        $minutes = Service::findOrFail($data['service_id'])->duration;
        $id = isset($data['dentist_id']) ? (int) $data['dentist_id'] : null;

        $shifts = WorkingHour::where('weekday', strtolower($date->englishDayOfWeek))
            ->when($id, fn ($q) => $q->where('dentist_id', $id))->orderBy('start_time')->get();
        $isOff = $id && TimeOff::where('dentist_id', $id)->whereDate('starts_at', '<=', $date)->whereDate('ends_at', '>=', $date)->exists();

        return [
            'minutes' => $minutes,
            // Only meaningful for one dentist
            'hours' => ! $id ? null : ($isOff || $shifts->isEmpty() ? 'Not working this day'
                : 'Works '.$shifts->map(fn ($s) => substr($s->start_time, 0, 5).'–'.substr($s->end_time, 0, 5))->join(', ')),
            'slots' => $schedule->slots($date, $minutes, $id,
                // Staff rescheduling a visit: its own time does not count as booked
                in_array($request->user()?->role, ['admin', 'receptionist']) && isset($data['ignore']) ? (int) $data['ignore'] : null),
        ];
    }
}
