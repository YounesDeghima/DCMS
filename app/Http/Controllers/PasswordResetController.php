<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

class PasswordResetController extends Controller
{
    // "Forgot password" form
    public function request()
    {
        return view('pages.auth.password');
    }

    public function email(Request $request)
    {

        $request->validate(['email' => ['required', 'email']]);

        Password::sendResetLink($request->only('email'));

        // Same answer either way, so nobody can find out who has an account
        return back()->with('status', 'If that email has an account, we sent it a link.');
    }

    // The page the email link opens
    public function reset(Request $request, string $token)
    {
        return view('pages.auth.password', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', 'min:8'],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, string $password) {
                $user->forceFill(['password' => Hash::make($password)])->save();
            }
        );

        return $status === Password::PASSWORD_RESET
            ? redirect('/')->with('status', 'Password saved. You can log in now.')
            : back()->withErrors(['email' => __($status)]);
    }
}
