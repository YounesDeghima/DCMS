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

class AppointmentController extends Controller
{
    /** One day's visits. A dentist sees only their own. */
    public function index(Request $request)
    {
        $request->validate(['date' => 'nullable|date']);
        $date = Carbon::parse($request->input('date') ?: today());
        $user = $request->user();

        return view('pages.clinic.schedule', [
            'title' => $user->role === 'dentist' ? 'My day' : 'Schedule',
            'date' => $date,
            'appointments' => Appointment::with(['patient', 'dentist.user', 'service'])
                ->whereDate('starts_at', $date)
                ->when($user->role === 'dentist', fn ($q) => $q->where('dentist_id', $user->dentist?->id))
                ->orderBy('starts_at')->get(),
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

        $allowed = $user->role === 'dentist' ? ['completed'] : ['checked_in', 'completed', 'cancelled', 'no_show'];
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
