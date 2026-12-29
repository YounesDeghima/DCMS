<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Patient;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The bill is the sum of the fixed treatment prices. */
class Billing
{
    public function createInvoice(Patient $patient, array $treatmentIds): Invoice
    {
        return DB::transaction(function () use ($patient, $treatmentIds) {
            $treatments = $patient->treatments()->whereKey($treatmentIds)->whereNull('invoice_id')->lockForUpdate()->get();

            if ($treatments->isEmpty()) {
                throw ValidationException::withMessages(['treatments' => 'Choose at least one unbilled treatment.']);
            }

            $invoice = Invoice::create([
                'patient_id' => $patient->id,
                'total' => $treatments->sum('price'),
                'status' => 'unpaid',
                'issued_at' => now(),
            ]);
            $patient->treatments()->whereKey($treatments->modelKeys())->update(['invoice_id' => $invoice->id]);

            return $invoice;
        });
    }

    public function pay(Invoice $invoice, float $amount, string $method, int $userId): void
    {
        DB::transaction(function () use ($invoice, $amount, $method, $userId) {
            $invoice = Invoice::with('payments')->lockForUpdate()->findOrFail($invoice->id);

            if ($invoice->status === 'void' || $amount > $invoice->balance) {
                throw ValidationException::withMessages(['amount' => 'The amount is more than what is left to pay.']);
            }

            $invoice->payments()->create(['amount' => $amount, 'method' => $method, 'paid_at' => now(), 'received_by' => $userId]);
            $invoice->update(['status' => $invoice->load('payments')->balance <= 0 ? 'paid' : 'partial']);
        });
    }

    /** Cancels an invoice that has no payments and frees its treatments. */
    public function void(Invoice $invoice): void
    {
        if ($invoice->payments()->exists()) {
            throw ValidationException::withMessages(['invoice' => 'An invoice with payments cannot be voided.']);
        }

        DB::transaction(function () use ($invoice) {
            $invoice->treatments()->update(['invoice_id' => null]);
            $invoice->update(['status' => 'void']);
        });
    }
}
