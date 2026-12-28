<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Dentist;
use App\Models\Patient;
use App\Models\Service;
use App\Services\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AppointmentController extends Controller
{
    /** One day's visits. A dentist sees only their own. */
    public function index(Request $request)
    {
        $request->validate(['date' => 'nullable|date']);
        $date = Carbon::parse($request->input('date') ?: today());
        $user = $request->user();

        $upcoming = $request->input('view') === 'upcoming';

        return view('pages.clinic.schedule', [
            'upcoming' => $upcoming,
            'title' => $user->role === 'dentist' ? 'My day' : 'Schedule',
            'date' => $date,
            'appointments' => Appointment::with(['patient', 'dentist.user', 'service'])
                ->when($upcoming,
                    fn ($q) => $q->where('starts_at', '>=', today())->whereIn('status', ['pending', 'confirmed', 'checked_in']),
                    fn ($q) => $q->whereDate('starts_at', $date))
                ->when($user->role === 'dentist', fn ($q) => $q->where('dentist_id', $user->dentist?->id))
                ->orderBy('starts_at')->get(),
        ]);
    }

    public function edit(Appointment $appointment)
    {
        return view('pages.clinic.appointment', [
            'title' => 'Edit appointment',
            'appointment' => $appointment->load(['patient', 'service']),
            'dentists' => Dentist::with('user')->get(),
            'services' => Service::where('is_active', true)->orWhere('id', $appointment->service_id)->orderBy('name')->get(),
        ]);
    }

    /** Full correction of a booked visit. Treatments and invoices are not touched. */
    public function save(Request $request, Appointment $appointment, Schedule $schedule)
    {
        $data = $request->validate([
            'dentist_id' => 'required|exists:dentists,id',
            'service_id' => 'required|exists:services,id',
            'status' => ['required', Rule::in(['pending', 'confirmed', 'checked_in', 'completed', 'cancelled', 'no_show'])],
            'notes' => 'nullable|string|max:255',
            'new_date' => 'nullable|date',
            'starts_at' => 'nullable|required_with:new_date|date',
        ], ['starts_at.required_with' => 'Choose a time for the new day, or leave the day empty.']);

        $inactive = ['cancelled', 'no_show'];
        $dentist = Dentist::findOrFail($data['dentist_id']);
        $newTime = ! empty($data['starts_at']) && ! Carbon::parse($data['starts_at'])->equalTo($appointment->starts_at);
        $newService = (int) $data['service_id'] !== (int) $appointment->service_id;

        $start = $newTime ? Carbon::parse($data['starts_at']) : $appointment->starts_at->copy();
        $minutes = $newService ? Service::findOrFail($data['service_id'])->duration
            : (int) abs($appointment->starts_at->diffInMinutes($appointment->ends_at));
        $end = $start->copy()->addMinutes($minutes);

        $mustCheck = ! in_array($data['status'], $inactive) && ($newTime || $newService
            || $dentist->id !== (int) $appointment->dentist_id || in_array($appointment->status, $inactive));

        if ($mustCheck) {
            if ($newTime || $start->isFuture()) {
                $schedule->ensureFree($dentist, $start, $minutes, $appointment->id);
            } elseif ($dentist->appointments()->whereKeyNot($appointment->id)->whereNotIn('status', $inactive)
                ->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists()) {
                // Past visit: only an overlap matters, hours may have changed since
                throw ValidationException::withMessages(['starts_at' => 'The dentist has another appointment at that time.']);
            }
        }

        $appointment->update([
            'dentist_id' => $dentist->id, 'service_id' => $data['service_id'], 'status' => $data['status'],
            'notes' => $data['notes'] ?? null, 'starts_at' => $start, 'ends_at' => $end,
        ]);

        return redirect()->route('schedule', ['date' => $start->toDateString()])->with('status', 'Appointment saved.');
    }

    /** A month of real visits. A dentist sees only their own. */
    public function calendar(Request $request)
    {
        $request->validate(['month' => 'nullable|date_format:Y-m']);
        $month = $request->filled('month') ? Carbon::parse($request->input('month').'-01') : today()->startOfMonth();
        $from = $month->copy()->startOfWeek(Carbon::SUNDAY);
        $to = $month->copy()->endOfMonth()->endOfWeek(Carbon::SATURDAY);
        $user = $request->user();

        return view('pages.clinic.calendar', [
            'title' => 'Calendar',
            'month' => $month,
            'from' => $from,
            'to' => $to,
            'days' => Appointment::with('patient')
                ->whereBetween('starts_at', [$from, $to])
                ->whereNotIn('status', ['cancelled', 'no_show'])
                ->when($user->role === 'dentist', fn ($q) => $q->where('dentist_id', $user->dentist?->id))
                ->orderBy('starts_at')->get()
                ->groupBy(fn ($a) => $a->starts_at->toDateString()),
        ]);
    }

    /** Follow-up visit, booked from the patient record. */
    public function store(Request $request, Patient $patient, Schedule $schedule)
    {
        $data = $request->validate([
            'dentist_id' => 'required|exists:dentists,id',
            'service_id' => 'required|exists:services,id',
            'starts_at' => 'required|date',
        ]);
        $start = Carbon::parse($data['starts_at']);
        $end = $schedule->ensureFree(Dentist::findOrFail($data['dentist_id']), $start, Service::findOrFail($data['service_id'])->duration);

        $patient->appointments()->create(array_merge($data, [
            'starts_at' => $start, 'ends_at' => $end, 'status' => 'confirmed', 'source' => 'desk',
            'created_by' => $request->user()->id,
        ]));

        return back()->with('status', 'Visit booked.');
    }

    public function update(Request $request, Appointment $appointment, Schedule $schedule)
    {
        $user = $request->user();
        abort_if($user->role === 'dentist' && $appointment->dentist_id !== $user->dentist?->id, 403);

        // A dentist can also undo their own "Complete"
        $allowed = $user->role === 'dentist' ? ($appointment->status === 'completed' ? ['confirmed'] : ['completed']) : ['checked_in', 'completed', 'cancelled', 'no_show'];
        $data = $request->validate([
            'status' => ['nullable', 'required_without:starts_at', Rule::in($allowed)],
            'starts_at' => 'nullable|date',
        ]);

        if (! empty($data['starts_at'])) { // reschedule
            abort_if($user->role === 'dentist', 403);
            $start = Carbon::parse($data['starts_at']);
            $minutes = (int) abs($appointment->starts_at->diffInMinutes($appointment->ends_at));
            $end = $schedule->ensureFree($appointment->dentist, $start, $minutes, $appointment->id);
            $appointment->update(['starts_at' => $start, 'ends_at' => $end, 'status' => 'confirmed']);
        } else {
            $appointment->update(['status' => $data['status']]);
        }

        return back()->with('status', 'Appointment updated.');
    }
}
