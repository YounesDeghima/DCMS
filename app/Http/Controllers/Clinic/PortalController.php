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

        $all = $patient?->appointments()->with(['dentist.user', 'service'])->get() ?? collect();
        // Next visit first, then past visits from the newest
        [$next, $past] = $all->partition(fn ($a) => $a->ends_at->isFuture());
        $appointments = $next->sortBy('starts_at')->concat($past->sortByDesc('starts_at'))->values();

        return view('pages.clinic.portal', [
            'title' => 'My visits',
            'appointments' => $appointments,
            'invoices' => $patient?->invoices()->with('payments')->where('status', '!=', 'void')->orderByDesc('id')->get() ?? collect(),
        ]);
    }
}
