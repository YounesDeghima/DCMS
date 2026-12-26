<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\InventoryItem;
use App\Models\Invoice;
use App\Models\Patient;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $patientCount = Patient::count();

        $appointments = Appointment::with(['patient', 'dentist.user'])
            ->whereDate('starts_at', today())
            ->orderBy('starts_at')
            ->get();

        $unpaidInvoices = Invoice::with('patient')
            ->where('status', 'unpaid')
            ->latest('issued_at')
            ->take(5)
            ->get();

        $items = InventoryItem::with('stockMovements')->get();

        return view('pages.employees.dashboard', compact('patientCount', 'appointments', 'unpaidInvoices', 'items'));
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
