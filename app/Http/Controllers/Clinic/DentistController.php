<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Models\Dentist;
use App\Models\User;
use App\Services\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Dentist profiles. The admin edits hours; a dentist only views their own. */
class DentistController extends Controller
{
    public function mine(Request $request)
    {
        $dentist = $request->user()->dentist ?? abort(403, 'Your account has no dentist profile yet.');

        return view('pages.clinic.my-hours', ['title' => 'My hours'] + $this->hours($dentist));
    }

    public function index()
    {
        return view('pages.clinic.dentists', [
            'title' => 'Dentists',
            'dentists' => Dentist::with(['user', 'workingHours'])->get(),
            'withoutProfile' => User::where('role', 'dentist')->whereDoesntHave('dentist')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'user_id' => ['required', Rule::exists('users', 'id')->where('role', 'dentist'), 'unique:dentists,user_id'],
            'specialty' => ['required', Rule::in(config('clinic.specialties'))],
        ]);

        return redirect()->route('dentists.show', Dentist::create($data))->with('status', 'Profile created. Now set the working hours.');
    }

    public function show(Request $request, Dentist $dentist)
    {
        $period = $request->input('period') === 'month' ? 'month' : 'all';
        $within = fn ($query, string $column) => $query->when($period === 'month',
            fn ($q) => $q->whereBetween($column, [now()->startOfMonth(), now()->endOfMonth()]));

        $visits = $within($dentist->appointments(), 'starts_at')->get();
        $completed = $visits->where('status', 'completed');
        $done = $within($dentist->treatments()->where('status', 'done'), 'preformed_at')->get();
        $minutes = $completed->sum(fn ($a) => abs($a->starts_at->diffInMinutes($a->ends_at)));
        $weekly = $dentist->workingHours()->get()->sum(fn ($h) => (strtotime($h->end_time) - strtotime($h->start_time)) / 3600);

        return view('pages.clinic.dentist', [
            'title' => $dentist->name,
            'dentist' => $dentist,
            'period' => $period,
            'stats' => [
                'Patients treated' => $completed->pluck('patient_id')->merge($done->pluck('patient_id'))->unique()->count(),
                'Completed visits' => $completed->count(),
                'Hours with patients' => round($minutes / 60, 1),
                'Scheduled hours per week' => round($weekly, 1),
                'Treatments done' => $done->count(),
                'Unfinished treatments' => $dentist->treatments()->where('status', 'in_progress')->count(),
                'No shows' => $visits->where('status', 'no_show')->count(),
                'Value of treatments done' => number_format($done->sum('price')).' '.config('clinic.currency'),
            ],
            'upcoming' => $dentist->appointments()->with(['patient', 'service'])->where('status', 'confirmed')
                ->where('starts_at', '>', now())->orderBy('starts_at')->take(10)->get(),
        ] + $this->hours($dentist));
    }

    private function hours(Dentist $dentist): array
    {
        return [
            'shifts' => $dentist->workingHours()->orderBy('start_time')->get()->groupBy('weekday'),
            'timeOff' => $dentist->timeOff()->whereDate('ends_at', '>=', today())->orderBy('starts_at')->get(),
        ];
    }

    public function updateHours(Request $request, Dentist $dentist, Schedule $schedule)
    {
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

    public function addTimeOff(Request $request, Dentist $dentist, Schedule $schedule)
    {
        $data = $request->validate([
            'starts_at' => 'required|date|after_or_equal:today',
            'ends_at' => 'required|date|after_or_equal:starts_at',
            'reason' => 'nullable|string|max:255',
        ]);
        $dentist->timeOff()->create(array_merge($data, ['reason' => $data['reason'] ?? '']));

        return back()->with('status', 'Days off added.'.$this->warning($dentist, $schedule));
    }

    public function removeTimeOff(Request $request, Dentist $dentist)
    {
        $data = $request->validate(['starts_at' => 'required|date', 'ends_at' => 'required|date']);
        $dentist->timeOff()
            ->whereDate('starts_at', $data['starts_at'])->whereDate('ends_at', $data['ends_at'])->delete();

        return back()->with('status', 'Days off removed.');
    }

    /** Booked visits are never cancelled automatically; say how many need a call. */
    private function warning($dentist, Schedule $schedule): string
    {
        $count = $dentist->appointments()->where('status', 'confirmed')->where('starts_at', '>', now())->get()
            ->filter(fn ($a) => $schedule->problem($dentist, $a->starts_at, $a->ends_at, $a->id) !== null)->count();

        return $count ? " $count booked appointment(s) no longer fit. Reschedule them from the schedule." : '';
    }
}
