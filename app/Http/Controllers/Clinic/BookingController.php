<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Models\BookingRequest;
use App\Models\Dentist;
use App\Models\Patient;
use App\Models\Service;
use App\Services\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    /** Public form on the home page. */
    public function store(Request $request, Schedule $schedule)
    {
        // Hidden field that only bots fill in
        if ($request->filled('website')) {
            return redirect()->route('home');
        }

        $request->merge(['phone_number' => preg_replace('/[\s.\-]/', '', (string) $request->phone_number)]);

        $data = $request->validate([
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'phone_number' => ['required', 'regex:/^(\+213|0)\d{8,9}$/'],
            'email' => ['required', 'email', 'max:255'],
            'service_id' => ['required', Rule::exists('services', 'id')->where('is_active', true)],
            'requested_dentist_id' => 'nullable|exists:dentists,id',
            'preferred_date' => ['required', 'date', 'after:today', 'before_or_equal:'.today()->addDays(config('clinic.booking_days_ahead'))->toDateString()],
            'preferred_time' => 'required|date_format:H:i',
            'notes' => 'nullable|string|max:500',
        ]);

        $slots = $schedule->slots(
            Carbon::parse($data['preferred_date']),
            Service::findOrFail($data['service_id'])->duration,
            empty($data['requested_dentist_id']) ? null : (int) $data['requested_dentist_id'],
        );
        if (! collect($slots)->contains(fn ($s) => $s['free'] && $s['time'] === $data['preferred_time'])) {
            throw ValidationException::withMessages(['preferred_time' => 'That time is not available. Please choose another one.']);
        }

        // A double click must not create two requests
        BookingRequest::firstOrCreate(
            collect($data)->only(['first_name', 'last_name', 'phone_number', 'service_id'])->all() + ['status' => 'pending'],
            $data
        );

        return redirect(route('home').'#book')->with('booked', 'Your request was sent. We will call you to confirm the day and time.');
    }

    public function index()
    {
        $requests = BookingRequest::with(['service', 'requestedDentist.user'])
            ->where('status', 'pending')->oldest()->paginate(10);
        $phones = $requests->pluck('phone_number');

        return view('pages.clinic.requests', [
            'title' => 'Booking requests',
            'requests' => $requests,
            'dentists' => Dentist::with('user')->get(),
            // Possible existing patients. Families share phones, so staff choose.
            'matches' => Patient::whereIn('phone_number', $phones)->get()->groupBy('phone_number'),
        ]);
    }

    public function approve(Request $request, BookingRequest $booking, Schedule $schedule)
    {
        $data = $request->validate([
            'dentist_id' => 'required|exists:dentists,id',
            'starts_at' => 'required|date',
            'patient_id' => ['nullable', Rule::exists('patients', 'id')->where('phone_number', $booking->phone_number)],
        ]);

        DB::transaction(function () use ($request, $booking, $schedule, $data) {
            abort_unless(BookingRequest::lockForUpdate()->find($booking->id)->status === 'pending', 409, 'Already handled.');

            $start = Carbon::parse($data['starts_at']);
            $service = Service::findOrFail($booking->service_id);
            $end = $schedule->ensureFree(Dentist::findOrFail($data['dentist_id']), $start, $service->duration);

            $patient = ! empty($data['patient_id'])
                ? Patient::findOrFail($data['patient_id'])
                : Patient::create($booking->only(['first_name', 'last_name', 'phone_number']));

            $appointment = $patient->appointments()->create([
                'dentist_id' => $data['dentist_id'], 'service_id' => $service->id,
                'starts_at' => $start, 'ends_at' => $end, 'status' => 'confirmed', 'source' => 'online',
                'notes' => $booking->notes, 'created_by' => $request->user()->id,
            ]);

            $booking->update(['status' => 'approved', 'appointment_id' => $appointment->id, 'handled_by' => $request->user()->id]);
        });

        return back()->with('status', 'Appointment confirmed.');
    }

    public function reject(Request $request, BookingRequest $booking)
    {
        abort_unless($booking->status === 'pending', 409);
        $data = $request->validate(['reject_reason' => 'required|string|max:255']);
        $booking->update($data + ['status' => 'rejected', 'handled_by' => $request->user()->id]);

        return back()->with('status', 'Request rejected.');
    }
}
