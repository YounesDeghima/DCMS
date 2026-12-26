<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PasswordController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        // errors go in their own "password" bag, apart from the profile form
        $data = $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password'         => ['required', 'min:8', 'confirmed', 'different:current_password'],
        ]);

        // hashed automatically by the cast in the User model
        $request->user()->update(['password' => $data['password']]);

        $request->session()->regenerate();

        return back()->with('status', 'Password changed.');
    }
}
