<?php

namespace App\Http\Controllers;

use App\Models\AccountLinkRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class SignupController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        // remove spaces: "555 12 34 56" becomes "555123456"
        $request->merge([
            'phone_number' => str_replace(' ', '', (string) $request->phone_number),
        ]);

        $data = $request->validate([
            'first_name'    => 'required|string|max:255',
            'last_name'    => 'required|string|max:255',
            'phone_number' => ['required', 'regex:/^0?[5-7][0-9]{8}$/'],
            'email'        => 'required|email|max:255|unique:users,email',
            'password'     => 'required|min:8',
        ]);

        // always store it as 0XXXXXXXXX
        $data['phone_number'] = '0'.ltrim($data['phone_number'], '0');

        $user = DB::transaction(function () use ($data) {
            // No patient record yet: reception decides
            $user = User::withoutEvents(fn () => User::create($data));

            AccountLinkRequest::create([
                'user_id'      => $user->id,
                'type'         => 'existing',
                'first_name'   => $data['first_name'],
                'last_name'    => $data['last_name'],
                'phone_number' => $data['phone_number'],
            ]);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('pending');   // waits for reception
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
