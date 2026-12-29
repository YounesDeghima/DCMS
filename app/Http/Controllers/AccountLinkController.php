<?php

namespace App\Http\Controllers;

use App\Models\AccountLinkRequest;
use Illuminate\Http\Request;

class AccountLinkController extends Controller
{
    // ?patient=5 means "give this child their own account"
    public function create(Request $request)
    {
        return view('pages.patient.link-account', [
            'title' => 'Link account',
            'child' => $this->child($request, $request->query('patient')),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $child = $this->child($request, $request->input('patient_id'));

        if (AccountLinkRequest::where('user_id', $user->id)->where('status', 'pending')
            ->where('patient_id', $child?->id)->exists()) {
            return back()->withErrors(['request' => 'You already have a pending request for this.']);
        }

        $data = $request->validate($child ? [
            'email' => 'required|email|max:255|unique:users,email',
            'phone_number' => ['required', 'regex:/^\+?[0-9]{9,15}$/'],
        ] : [
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'birth_date' => 'required|date|before_or_equal:today',
            'phone_number' => ['required', 'regex:/^\+?[0-9]{9,15}$/'],
        ]);

        AccountLinkRequest::create($data + ($child ? [
                'type' => 'child',
                'patient_id' => $child->id,
                'first_name' => $child->first_name,
                'last_name' => $child->last_name,
                'birth_date' => $child->birth_date,
            ] : ['type' => 'existing']) + ['user_id' => $user->id]);

        return redirect()->route('pending');
    }

    // Only a record this account can see, and not the user's own
    private function child(Request $request, $id)
    {
        if (! $id) {
            return null;
        }

        $child = $request->user()->familyPatients()->findOrFail($id);
        abort_if(strcasecmp($child->first_name, $request->user()->first_name) === 0, 403);

        return $child;
    }
}
