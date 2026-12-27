<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/** What a patient sees about themselves (read only). */
class PortalController extends Controller
{
    public function __invoke(Request $request)
    {
        $patient = $request->user()->patient;

        return view('pages.clinic.portal', [
            'title' => 'My visits',
            'appointments' => $patient?->appointments()->with(['dentist.user', 'service'])->orderByDesc('starts_at')->get() ?? collect(),
            'invoices' => $patient?->invoices()->with('payments')->where('status', '!=', 'void')->orderByDesc('id')->get() ?? collect(),
        ]);
    }
}
