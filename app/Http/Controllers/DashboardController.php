<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\BookingRequest;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Treatment;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $user = auth()->user();
        $role = $user->role;

        $today = Appointment::with(['patient', 'dentist.user', 'service'])
            ->whereDate('starts_at', today())
            ->whereNotIn('status', ['cancelled', 'no_show'])
            ->when($role === 'dentist', fn ($q) => $q->where('dentist_id', $user->dentist?->id))
            ->orderBy('starts_at')->get();

        $data = ['title' => 'Dashboard', 'role' => $role, 'today' => $today];

        // Each role only loads what it is allowed to see
        if ($role === 'dentist') {
            $data['next'] = $today->first(fn ($a) => in_array($a->status, ['confirmed', 'checked_in']) && $a->ends_at->isFuture());
            $data['openTreatments'] = Treatment::with(['patient', 'service'])
                ->where('dentist_id', $user->dentist?->id)->where('status', 'in_progress')->get();
        }

        if (in_array($role, ['admin', 'receptionist'])) {
            $unpaid = Invoice::with(['patient', 'payments'])->whereIn('status', ['unpaid', 'partial'])->orderBy('issued_at')->get();
            $data += [
                'pendingCount' => BookingRequest::where('status', 'pending')->count(),
                'unpaid' => $unpaid,
                'owed' => $unpaid->sum->balance,
            ];
        }

        if ($role === 'receptionist') {
            $data['unbilledCount'] = Treatment::whereNull('invoice_id')->count();
            $data['receivedToday'] = Payment::whereDate('paid_at', today())->sum('amount');
        }

        if ($role === 'admin') {
            $data['patientCount'] = Patient::count();
            $data['monthIncome'] = Payment::whereBetween('paid_at', [now()->startOfMonth(), now()->endOfMonth()])->sum('amount');
        }

        return view('pages.employees.dashboard', $data);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
