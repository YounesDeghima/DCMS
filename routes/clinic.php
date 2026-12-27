<?php

use App\Http\Controllers\Clinic\AppointmentController;
use App\Http\Controllers\Clinic\BillingController;
use App\Http\Controllers\Clinic\BookingController;
use App\Http\Controllers\Clinic\PatientRecordController;
use App\Http\Controllers\Clinic\PortalController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'cache.headers:no_store;private'])->group(function () {
    Route::get('/my-visits', PortalController::class)->middleware('role:patient')->name('patient.home');

    // Front desk
    Route::middleware('role:admin,receptionist')->group(function () {
        Route::get('/requests', [BookingController::class, 'index'])->name('requests.index');
        Route::post('/requests/{booking}/approve', [BookingController::class, 'approve'])->name('requests.approve');
        Route::post('/requests/{booking}/reject', [BookingController::class, 'reject'])->name('requests.reject');
        Route::post('/patients/{patient}/visits', [AppointmentController::class, 'store'])->name('visits.store');
        Route::post('/patients/{patient}/account', [PatientRecordController::class, 'createAccount'])->name('patients.account');
        Route::get('/billing', [BillingController::class, 'index'])->name('billing');
        Route::post('/patients/{patient}/invoices', [BillingController::class, 'store'])->name('invoices.store');
        Route::post('/invoices/{invoice}/payments', [BillingController::class, 'pay'])->name('invoices.pay');
        Route::post('/invoices/{invoice}/void', [BillingController::class, 'void'])->name('invoices.void');
    });

    Route::middleware('role:admin,dentist,receptionist')->group(function () {
        Route::get('/schedule', [AppointmentController::class, 'index'])->name('schedule');
        Route::patch('/appointments/{appointment}', [AppointmentController::class, 'update'])->name('appointments.update');
        Route::get('/patients/{patient}', [PatientRecordController::class, 'show'])->name('patients.show');
    });

    // Medical data: not for the front desk
    Route::middleware('role:admin,dentist')->group(function () {
        Route::put('/patients/{patient}/medical', [PatientRecordController::class, 'updateMedical'])->name('patients.medical');
        Route::post('/patients/{patient}/treatments', [PatientRecordController::class, 'addTreatment'])->name('treatments.store');
        Route::patch('/treatments/{treatment}', [PatientRecordController::class, 'updateTreatment'])->name('treatments.update');
        Route::post('/patients/{patient}/files', [PatientRecordController::class, 'upload'])->name('files.store');
        Route::get('/files/{file}', [PatientRecordController::class, 'download'])->name('files.download');
    });
});
