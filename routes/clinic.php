<?php

use App\Http\Controllers\AccountLinkController;
use App\Http\Controllers\Clinic\AppointmentController;
use App\Http\Controllers\Clinic\BillingController;
use App\Http\Controllers\Clinic\BookingController;
use App\Http\Controllers\Clinic\PatientRecordController;
use App\Http\Controllers\Clinic\PortalController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'cache.headers:no_store;private'])->group(function () {
    Route::get('/current-patient/{patient?}', fn (?\App\Models\Patient $patient = null) => view('pages.clinic.current-patient', ['title' => 'Current patient', 'patientId' => $patient?->id]))
        ->middleware('role:dentist')->name('dentist.patient');

    Route::get('/my-visits', PortalController::class)->middleware('role:patient')->name('patient.visits');

    // Dentists see their hours; only the admin changes them
    Route::get('/my-hours', [\App\Http\Controllers\Clinic\DentistController::class, 'mine'])->middleware('role:dentist')->name('hours.mine');

    Route::middleware('role:admin')->controller(\App\Http\Controllers\Clinic\DentistController::class)->group(function () {
        Route::get('/dentists', 'index')->name('dentists.index');
        Route::post('/dentists', 'store')->name('dentists.store');
        Route::get('/dentists/{dentist}', 'show')->name('dentists.show');
        Route::put('/dentists/{dentist}/hours', 'updateHours')->name('dentists.hours');
        Route::post('/dentists/{dentist}/off', 'addTimeOff')->name('dentists.off.store');
        Route::delete('/dentists/{dentist}/off', 'removeTimeOff')->name('dentists.off.destroy');
    });

    Route::middleware('role:patient')->controller(AccountLinkController::class)->group(function () {
        Route::get('/my/link-account', 'create')->name('link.create');
        Route::post('/my/link-account', 'store')->middleware('throttle:5,1')->name('link.store');
    });

    // Front desk
    Route::middleware('role:admin,receptionist')->group(function () {
        Route::get('/requests', [BookingController::class, 'index'])->name('requests.index');
        Route::post('/requests/{booking}/approve', [BookingController::class, 'approve'])->name('requests.approve');
        Route::post('/requests/{booking}/reject', [BookingController::class, 'reject'])->name('requests.reject');
        Route::get('/appointments/{appointment}/edit', [AppointmentController::class, 'edit'])->name('appointments.edit');
        Route::put('/appointments/{appointment}', [AppointmentController::class, 'save'])->name('appointments.save');
        Route::post('/patients/{patient}/visits', [AppointmentController::class, 'store'])->name('visits.store');
        Route::post('/patients/{patient}/account', [PatientRecordController::class, 'createAccount'])->name('patients.account');
        Route::get('/link-requests', fn () => view('pages.employees.link-requests', ['title' => 'Account requests']))->name('link.index');
        Route::get('/billing', [BillingController::class, 'index'])->name('billing');
        Route::post('/patients/{patient}/invoices', [BillingController::class, 'store'])->name('invoices.store');
        Route::post('/invoices/{invoice}/payments', [BillingController::class, 'pay'])->name('invoices.pay');
        Route::post('/invoices/{invoice}/void', [BillingController::class, 'void'])->name('invoices.void');
        Route::get('/invoices/{invoice}/print', fn (\App\Models\Invoice $invoice) => view('pages.clinic.invoice-print', [
            'invoice' => $invoice->load(['patient', 'payments', 'treatments.service', 'treatments.dentist.user']),
        ]))->name('invoices.print');
    });

    Route::middleware('role:admin,dentist,receptionist')->group(function () {
        Route::get('/calendar', [AppointmentController::class, 'calendar'])->name('calendar');
        Route::get('/schedule', [AppointmentController::class, 'index'])->name('schedule');
        Route::patch('/appointments/{appointment}', [AppointmentController::class, 'update'])->name('appointments.update');
        Route::get('/patients/{patient}', [PatientRecordController::class, 'show'])->name('patients.show');
    });

    Route::get('/users/{user}', fn (\App\Models\User $user) => view('pages.employees.user', ['title' => 'User profile', 'user' => $user]))
        ->middleware('role:admin')->name('users.show');

    // Medical data: not for the front desk
    Route::middleware('role:admin,dentist')->group(function () {
        Route::put('/patients/{patient}/medical', [PatientRecordController::class, 'updateMedical'])->name('patients.medical');
        Route::post('/patients/{patient}/treatments', [PatientRecordController::class, 'addTreatment'])->name('treatments.store');
        Route::patch('/treatments/{treatment}', [PatientRecordController::class, 'updateTreatment'])->name('treatments.update');
        Route::post('/patients/{patient}/files', [PatientRecordController::class, 'upload'])->name('files.store');
        Route::get('/files/{file}', [PatientRecordController::class, 'download'])->name('files.download');
        Route::get('/files/{file}/view', fn (\App\Models\PatientFile $file) => \Illuminate\Support\Facades\Storage::disk('local')->response($file->path, $file->name))->name('files.view');
    });
});
