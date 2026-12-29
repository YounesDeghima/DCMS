<?php

namespace App\Http\Controllers;

use App\Models\PatientFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

// Serves files to patients; the pages themselves are Livewire components
class PatientPortalController extends Controller
{
    public function view(Request $request, PatientFile $file)
    {
        $this->check($request, $file);

        return Storage::disk('local')->response($file->path, $file->name, ['X-Content-Type-Options' => 'nosniff']);
    }

    public function download(Request $request, PatientFile $file)
    {
        $this->check($request, $file);

        return Storage::disk('local')->download($file->path, $file->name);
    }

    // The file must belong to a patient this account may see
    private function check(Request $request, PatientFile $file): void
    {
        abort_unless($request->user()->familyPatients()->whereKey($file->patient_id)->exists(), 404);
    }
}
