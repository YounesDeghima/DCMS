<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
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
    public function update(Request $request)
    {
        $user = $request->user();

        $request->merge([
            'phone_number' => str_replace(' ', '', (string) $request->phone_number),
        ]);

        $data = $request->validate([
            'first_name'   => 'required|string|max:100',
            'last_name'    => 'required|string|max:100',
            'email'        => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'phone_number' => ['required', 'regex:/^0?[5-7][0-9]{8}$/'],
            'avatar_path'       => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        $user->first_name = $data['first_name'];
        $user->last_name = $data['last_name'];
        $user->email = $data['email'];
        $user->phone_number = '0'.ltrim($data['phone_number'], '0');

        $old = null;

        if ($request->hasFile('avatar_path')) {
            $old = $user->avatar_path;
            $user->avatar_path = $request->file('avatar_path')->store('avatars', 'public');
        }

        $user->save();

        if ($old) {
            Storage::disk('public')->delete($old);
        }

        return back()->with('status', 'Profile updated.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
