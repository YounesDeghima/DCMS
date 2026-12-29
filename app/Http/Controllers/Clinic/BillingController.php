<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Patient;
use App\Services\Billing;
use Illuminate\Http\Request;

class BillingController extends Controller
{
    public function index()
    {
        return view('pages.clinic.billing', [
            'title' => 'Billing',
            'unbilled' => Patient::whereHas('treatments', fn ($q) => $q->whereNull('invoice_id'))
                ->with(['treatments' => fn ($q) => $q->whereNull('invoice_id')->with('service')])->get(),
            'invoices' => Invoice::with(['patient', 'payments', 'treatments.service'])->orderByDesc('id')->paginate(10),
        ]);
    }

    public function store(Request $request, Patient $patient, Billing $billing)
    {
        $data = $request->validate(['treatments' => 'required|array', 'treatments.*' => 'integer']);
        $billing->createInvoice($patient, $data['treatments']);

        return back()->with('status', 'Invoice created.');
    }

    public function pay(Request $request, Invoice $invoice, Billing $billing)
    {
        $data = $request->validate(['amount' => 'required|numeric|min:1', 'method' => 'required|in:cash,card,transfer']);
        $billing->pay($invoice, (float) $data['amount'], $data['method'], $request->user()->id);

        return back()->with('status', 'Payment recorded.');
    }

    public function void(Invoice $invoice, Billing $billing)
    {
        $billing->void($invoice);

        return back()->with('status', 'Invoice voided.');
    }
}
