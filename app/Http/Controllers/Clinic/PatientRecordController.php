<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Models\Dentist;
use App\Models\Patient;
use App\Models\PatientFile;
use App\Models\Service;
use App\Models\Treatment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Password;

class PatientRecordController extends Controller
{
    public function show(Patient $patient)
    {
        $patient->load(['appointments' => fn ($q) => $q->with(['dentist.user', 'service'])->orderByDesc('starts_at'),
            'treatments.service', 'treatments.visits', 'files', 'user']);

        // Next visit first, then past visits from the newest
        [$next, $past] = $patient->appointments->partition(fn ($a) => $a->ends_at->isFuture());
        $visits = $next->sortBy('starts_at')->concat($past->sortByDesc('starts_at'))->values();
        $patient->setRelation('appointments', $visits);

        return view('pages.clinic.patient', [
            'title' => $patient->full_name,
            'patient' => $patient,
            'services' => Service::where('is_active', true)->orderBy('name')->get(),
            'dentists' => Dentist::with('user')->get(),
            // Visits a treatment can be attached to
            'openVisits' => $patient->appointments->whereIn('status', ['confirmed', 'checked_in', 'completed'])
                ->when(auth()->user()->role === 'dentist', fn ($c) => $c->where('dentist_id', auth()->user()->dentist?->id))
                ->where('starts_at', '<=', today()->endOfDay()),
        ]);
    }

    public function updateMedical(Request $request, Patient $patient)
    {
        $patient->update($request->validate([
            'allergies' => 'nullable|string|max:255',
            'medical_notes' => 'nullable|string|max:255',
        ]));

        return back()->with('status', 'Medical notes saved.');
    }

    public function addTreatment(Request $request, Patient $patient)
    {
        $data = $request->validate([
            'appointment_id' => 'required|integer',
            'service_id' => ['required', Rule::exists('services', 'id')->where('is_active', true)],
            'is_urgent' => 'nullable|boolean',
            'notes' => 'nullable|string|max:255',
        ]);
        $visit = $this->visit($request, $patient, $data['appointment_id']);

        DB::transaction(function () use ($patient, $visit, $data) {
            $treatment = $patient->treatments()->create([
                'dentist_id' => $visit->dentist_id,
                'appointment_id' => $visit->id,
                'service_id' => $data['service_id'],
                'price' => Service::findOrFail($data['service_id'])->price, // fixed now; later price changes don't apply
                'is_urgent' => $data['is_urgent'] ?? false,
                'notes' => $data['notes'] ?? null,
                'preformed_at' => $visit->starts_at,
                'status' => 'in_progress',
            ]);
            $treatment->visits()->attach($visit);
        });

        return back()->with('status', 'Treatment added.');
    }

    /** Continue a treatment at another visit, or mark it done. */
    public function updateTreatment(Request $request, Treatment $treatment)
    {
        $data = $request->validate(['appointment_id' => 'nullable|integer', 'status' => 'nullable|in:done']);
        $user = $request->user();

        if (! empty($data['appointment_id'])) {
            $visit = $this->visit($request, $treatment->patient, $data['appointment_id']);
            $treatment->visits()->syncWithoutDetaching([$visit->id]);
        }
        if (! empty($data['status'])) {
            abort_if($user->role === 'dentist' && $treatment->dentist_id !== $user->dentist?->id, 403);
            $treatment->update(['status' => 'done']);
        }

        return back()->with('status', 'Treatment updated.');
    }

    private function visit(Request $request, Patient $patient, int $id)
    {
        $user = $request->user();

        return $patient->appointments()
            ->whereIn('status', ['confirmed', 'checked_in', 'completed'])
            ->when($user->role === 'dentist', fn ($q) => $q->where('dentist_id', $user->dentist?->id))
            ->findOrFail($id);
    }

    public function upload(Request $request, Patient $patient)
    {
        $request->validate(['file' => 'required|file|mimes:jpg,jpeg,png,pdf|max:10240']);
        $file = $request->file('file');

        // The "local" disk is private: files are only reachable through download()
        $patient->files()->create([
            'name' => Str::limit($file->getClientOriginalName(), 200, ''),
            'path' => $file->store('patients/'.$patient->id, 'local'),
            'uploaded_by' => $request->user()->id,
        ]);

        return back()->with('status', 'File uploaded.');
    }

    public function download(PatientFile $file)
    {
        return Storage::disk('local')->download($file->path, $file->name);
    }

    /** Portal account, created by staff once they know who the patient is. */
    public function createAccount(Request $request, Patient $patient)
    {
        Gate::authorize('view-invoices');
        abort_if($patient->user_id, 409);
        $data = $request->validate(['email' => 'required|email|max:255|unique:users,email']);
        $password = Str::password(10, symbols: false);

        DB::transaction(function () use ($patient, $data, $password) {
            User::withoutEvents(function () use ($patient, $data, $password) {
                $user = new User($data + [
                        'first_name' => $patient->first_name, 'last_name' => $patient->last_name,
                        'phone_number' => $patient->phone_number, 'password' => $password,
                    ]);
                $user->role = 'patient';
                $user->save();
                $patient->update(['user_id' => $user->id, 'email' => $data['email']]);
            });
        });

        $status = Password::sendResetLink(['email' => $data['email']]);

        return back()->with('status', $status === Password::RESET_LINK_SENT
            ? "Account created. A password link was sent to {$data['email']}."
            : 'Account created, but no email was sent. use "forget password" when mail works' );
    }
}
