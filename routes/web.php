<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Clinic\BookingController;
use App\Http\Controllers\Clinic\SlotController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LogoutController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SigninController;
use App\Http\Controllers\SignupController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\PatientPortalController;

// dashboard pages
// public home page
Route::get('/', HomeController::class)->name('home');

Route::get('/slots', SlotController::class)->middleware('throttle:slots')->name('slots');
require __DIR__.'/clinic.php';
//sign in controller
Route::middleware('guest')->group(function () {
    Route::get('/signin', function () {
        return view('pages.auth.signin', ['title' => 'Sign In']);
    })->name('signin');

    Route::get('/signup', function () {
        return view('pages.auth.signup', ['title' => 'Sign Up']);
    })->name('signup');

    Route::post('/signin', [SigninController::class, 'index']) ->middleware('throttle:5,1')->name('verify_signin');
    Route::post('/signup', [SignupController::class, 'index']) ->middleware('throttle:5,1')->name('verify_signup');
});

//after signin but before actual viewing of the page
Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'role:admin,dentist,receptionist,assistant','cache.headers:no_store;private'])
    ->name('dashboard');
//pending
Route::get('/pending', function () {
    $user = auth()->user();

    $waiting = \App\Models\AccountLinkRequest::where('user_id', $user->id)->where('status', 'pending')->exists();

    if ($user->homeRoute() !== 'pending' && ! $waiting) {
        return redirect()->route($user->homeRoute());
    }

    return view('pages.guest.pending', ['title' => 'Pending approval']);
})->middleware('auth')->name('pending');

Route::get('/ecommerce', function () {
    return view('pages.dashboard.ecommerce', ['title' => 'E-commerce Dashboard']);
})->name('ecommerce');

//updating the profile
Route::post('/profile',[ProfileController::class, 'update'])
    ->middleware('auth')
    ->name('profile.update');



use App\Http\Controllers\PasswordResetController;

Route::middleware('guest')->controller(PasswordResetController::class)->group(function () {
    Route::get('forgot-password', 'request')->name('password.request');
    Route::post('forgot-password', 'email')->middleware('throttle:5,1')->name('password.email');
    Route::get('reset-password/{token}', 'reset')->name('password.reset');
    Route::post('reset-password', 'update')->name('password.update');
});




Route::middleware('auth')->group(function () {
    Route::post('/logout',LogoutController::class)->name('logout');
    Route::put('/password', PasswordController::class)->name('password.change');
    Route::post('/account', [AccountController::class, 'delete'])->name('account.delete');


// profile pages
    Route::get('/profile', function () {
        return view('pages.profile', ['title' => 'Profile']);
    })->name('profile');
});


Route::get('/users', function () {
    return view('pages.employees.admin.users', ['title' => 'Users']);
})->middleware(['auth', 'role:admin'])->name('users');


Route::get('/patients', function () {
    return view('pages.employees.patients', ['title' => 'Patients']);
})->middleware(['auth', 'role:admin,dentist,receptionist,assistant'])->name('patients');




Route::get('/inventoryItems', function () {
    return view('pages.employees.inventory-items', ['title' => 'Inventory']);
})->middleware(['auth', 'role:admin,dentist,receptionist,assistant'])->name('inventoryItems');


Route::get('/stock', function () {
    return view('pages.employees.stock', ['title' => 'Stock']);
})->middleware(['auth', 'role:admin,dentist,receptionist,assistant'])->name('stock');


Route::get('/stockLog', function () {
    return view('pages.employees.stock-log', ['title' => 'Stock log']);
})->middleware(['auth', 'role:admin,receptionist'])->name('stock-log');




Route::middleware(['auth', 'role:patient', 'cache.headers:no_store;private'])->group(function () {
    Route::get('/my', fn () => view('pages.patient.home', ['title' => 'Home']))->name('patient.home');
    Route::get('/my/appointments', fn () => view('pages.patient.appointments', ['title' => 'Appointments']))->name('patient.appointments');
    Route::get('/my/billing', fn () => view('pages.patient.billing', ['title' => 'Billing']))->name('patient.billing');


    Route::get('/my/files/{file}', [PatientPortalController::class, 'view'])->name('patient.files.view');
    Route::get('/my/files/{file}/download', [PatientPortalController::class, 'download'])->name('patient.files.download');
});


Route::get('/my/book', function () {
    // Same services, dentists and free days the public page used
    $data = app()->call([app(HomeController::class), '__invoke'])->getData();

    return view('pages.patient.book', ['title' => 'Book appointment'] + $data);
})->middleware(['auth', 'role:patient'])->name('patient.book');















// form pages
Route::get('/form-elements', function () {
    return view('pages.forms.form-elements', ['title' => 'Form Elements']);
})->name('form-elements');

// tables pages
Route::get('/basic-tables', function () {
    return view('pages.tables.basic-tables', ['title' => 'Basic Tables']);
})->name('basic-tables');

// pages
Route::get('/blank', function () {
    return view('pages.pages.blank', ['title' => 'Blank']);
})->name('blank');

// error pages
Route::get('/error-404', function () {
    return view('pages.errors.error-404', ['title' => 'Error 404']);
})->name('error-404');

// chart pages
Route::get('/line-chart', function () {
    return view('pages.chart.line-chart', ['title' => 'Line Chart']);
})->name('line-chart');

Route::get('/bar-chart', function () {
    return view('pages.chart.bar-chart', ['title' => 'Bar Chart']);
})->name('bar-chart');

// authentication pages




// ui elements pages
Route::get('/alerts', function () {
    return view('pages.ui-elements.alerts', ['title' => 'Alerts']);
})->name('alerts');

Route::get('/avatars', function () {
    return view('pages.ui-elements.avatars', ['title' => 'Avatars']);
})->name('avatars');

Route::get('/badge', function () {
    return view('pages.ui-elements.badge', ['title' => 'Badges']);
})->name('badge');

Route::get('/buttons', function () {
    return view('pages.ui-elements.buttons', ['title' => 'Buttons']);
})->name('buttons');

Route::get('/images', function () {
    return view('pages.ui-elements.images', ['title' => 'Images']);
})->name('images');

Route::get('/videos', function () {
    return view('pages.ui-elements.videos', ['title' => 'Videos']);
})->name('videos');

// legacy URLs
Route::redirect('/badges', '/badge');
