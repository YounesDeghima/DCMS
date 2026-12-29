<?php

use App\Models\AccountLinkRequest;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component {
    use WithPagination;

    public string $search = '';
    public string $type = '';
    public string $sort = 'oldest';

    #[Locked]
    public ?int $selectedId = null;
    public string $patient_id = ''; // record chosen for a new signup
    public string $reject_reason = '';
    public string $message = '';

    public function boot(): void
    {
        abort_unless(in_array(Auth::user()?->role, ['admin', 'receptionist'], true), 403);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'type', 'sort'], true)) {
            $this->resetPage();
        }
    }

    #[Computed]
    public function requests()
    {
        return AccountLinkRequest::with('user')
            ->where('status', 'pending')
            ->when($this->type, fn ($q) => $q->where('type', $this->type))
            ->where(function ($q) {
                // Every word must match the first or last name
                foreach (preg_split('/\s+/', trim($this->search), -1, PREG_SPLIT_NO_EMPTY) as $word) {
                    $q->where(fn ($w) => $w->where('first_name', 'like', "%{$word}%")->orWhere('last_name', 'like', "%{$word}%"));
                }
            })
            ->orderBy('created_at', $this->sort === 'latest' ? 'desc' : 'asc')
            ->paginate(10);
    }

    #[Computed]
    public function selected()
    {
        return $this->selectedId
            ? AccountLinkRequest::with(['user', 'patient'])->where('status', 'pending')->find($this->selectedId)
            : null;
    }

    // Unlinked records with the same phone, email or full name
    #[Computed]
    public function matches()
    {
        $r = $this->selected;

        if (! $r || $r->type !== 'existing') {
            return collect();
        }

        return Patient::whereNull('user_id')->where(fn ($q) => $q
            ->where('phone_number', 'like', '%'.substr($r->phone_number, -9))
            ->orWhere('email', $r->user->email)
            ->orWhere(fn ($n) => $n->where('first_name', $r->first_name)->where('last_name', $r->last_name)))
            ->get();
    }

    public function open(int $id): void
    {
        $this->resetValidation();
        $this->reset('patient_id', 'reject_reason', 'message');
        $this->selectedId = $id;
        unset($this->selected, $this->matches);
    }

    public function close(): void
    {
        $this->reset('selectedId', 'patient_id', 'reject_reason');
        unset($this->selected, $this->matches);
        $this->resetValidation();
    }

    public function approve(bool $newRecord = false): void
    {
        $id = (int) $this->selectedId;

        $email = DB::transaction(function () use ($id, $newRecord) {
            $req = AccountLinkRequest::lockForUpdate()->where('status', 'pending')->findOrFail($id);
            $email = $req->type === 'child' ? $this->approveChild($req) : $this->approveExisting($req, $newRecord);
            if ($req->type === 'existing' && ! in_array($req->user->role, ['admin', 'dentist', 'receptionist', 'assistant'], true)) {
                // Quietly, so the model hook doesn't create a second patient
                $req->user->forceFill(['role' => 'patient'])->saveQuietly();
            }
            $req->update(['status' => 'approved', 'handled_by' => Auth::id()]);

            return $email;
        });

        $this->close();
        unset($this->requests);
        $this->message = 'Request approved.';

        if ($email) {
            $sent = rescue(fn () => Password::sendResetLink(['email' => $email]) === Password::RESET_LINK_SENT, false);
            $this->message .= $sent ? " Password link sent to {$email}." : " The email to {$email} failed: send a reset link again.";
        }
    }

    // New account for the child, record moves to it
    private function approveChild(AccountLinkRequest $req): string
    {
        // The parent must still have access to this record
        $patient = $req->user->familyPatients()->findOrFail($req->patient_id);

        if (User::where('email', $req->email)->exists()) {
            $this->fail('That email now belongs to another account.');
        }

        $user = new User();
        $user->forceFill([
            'first_name' => $patient->first_name,
            'last_name' => $patient->last_name,
            'phone_number' => $req->phone_number,
            'email' => $req->email,
            'role' => 'patient',
            'password' => Str::random(40), // hashed by the model cast
        ])->saveQuietly(); // no duplicate patient

        $patient->forceFill(['user_id' => $user->id, 'email' => $req->email])->save();

        return $req->email;
    }

    // Attach an old record to the account that asked
    private function approveExisting(AccountLinkRequest $req, bool $newRecord): ?string
    {
        // Never visited: create their record from the signup details
        if ($newRecord) {
            if (Patient::where('user_id', $req->user_id)->exists()) {
                $this->fail('This account already has a patient record.');
            }

            Patient::create([
                'first_name' => $req->first_name,
                'last_name' => $req->last_name,
                'phone_number' => $req->phone_number,
                'email' => $req->user->email,
                'allergies' => '',
                'medical_notes' => '',
                'created_by' => Auth::id(),
            ])->forceFill(['user_id' => $req->user_id])->save();

            return null;
        }

        $patient = Patient::whereNull('user_id')->find($this->patient_id ?: null);

        if (! $patient) {
            $this->fail('Choose the patient record first.');
        }

        // Detach the empty record created at signup, if there is one
        Patient::where('user_id', $req->user_id)->whereDoesntHave('appointments')
            ->get()->each(fn ($p) => $p->forceFill(['user_id' => null, 'email' => null])->save());

        $patient->forceFill(['user_id' => $req->user_id])->save();

        return null; // they already have a password
    }

    private function fail(string $text): never
    {
        throw \Illuminate\Validation\ValidationException::withMessages(['request' => $text]);
    }

    public function reject(): void
    {
        $this->validate(['reject_reason' => 'required|string|max:255']);

        AccountLinkRequest::where('status', 'pending')->findOrFail($this->selectedId)->update([
            'status' => 'rejected', 'reject_reason' => $this->reject_reason, 'handled_by' => Auth::id(),
        ]);

        $this->close();
        unset($this->requests);
        $this->message = 'Request rejected.';
    }
};
?>

@php
    $input = 'h-11 rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';
    $labels = ['child' => 'Child account', 'existing' => 'New signup'];
@endphp

<div class="rounded-2xl border border-gray-200 bg-white p-5 lg:p-6 dark:border-gray-800 dark:bg-white/3">
    @if ($message)
        <p role="status" class="mb-3 text-sm text-green-600">{{ $message }}</p>
    @endif

    <div class="mb-4 flex flex-wrap gap-3">
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search name" aria-label="Name" class="{{ $input }}">
        <select wire:model.live="type" aria-label="Request type" class="{{ $input }}">
            <option value="">All types</option>
            @foreach ($labels as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </select>
        <select wire:model.live="sort" aria-label="Sort" class="{{ $input }}">
            <option value="oldest">Oldest first</option>
            <option value="latest">Latest first</option>
        </select>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="border-b border-gray-100 text-xs text-gray-500 dark:border-white/5 dark:text-gray-400">
            <tr>
                @foreach (['Name', 'Phone', 'Type', 'Asked by', 'Sent', ''] as $heading)
                    <th class="px-4 py-3 text-start font-medium">{{ $heading }}</th>
                @endforeach
            </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 text-gray-600 dark:divide-white/5 dark:text-gray-400">
            @forelse ($this->requests as $r)
                <tr wire:key="link-{{ $r->id }}" wire:click="open({{ $r->id }})" class="cursor-pointer hover:bg-gray-50 dark:hover:bg-white/5">
                    <td class="px-4 py-3 font-medium text-gray-800 dark:text-white/90">{{ $r->first_name }} {{ $r->last_name }}</td>
                    <td class="px-4 py-3">{{ $r->phone_number }}</td>
                    <td class="px-4 py-3">{{ $labels[$r->type] }}</td>
                    <td class="px-4 py-3">{{ $r->user->first_name }} {{ $r->user->last_name }}</td>
                    <td class="px-4 py-3 whitespace-nowrap">{{ $r->created_at->diffForHumans() }}</td>
                    <td class="px-4 py-3"><button type="button" class="font-medium text-brand-500">Open</button></td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-8 text-center">No pending requests match.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $this->requests->links() }}</div>

    @if ($r = $this->selected)
        <div class="fixed inset-0 z-[999999] flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm dark:bg-black/75"
             wire:keydown.escape.window="close">
            <div role="dialog" aria-modal="true" aria-labelledby="link-title" x-trap.noscroll="true"
                 class="max-h-full w-full max-w-xl space-y-4 overflow-y-auto rounded-2xl border border-gray-200 bg-white p-6 text-sm text-gray-600 shadow-2xl dark:border-gray-600 dark:bg-gray-800 dark:text-gray-300">
                <div class="flex items-start justify-between gap-4">
                    <h3 id="link-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">{{ $r->first_name }} {{ $r->last_name }}</h3>
                    <button type="button" wire:click="close" class="text-brand-500">Close</button>
                </div>

                <p>
                    {{ $labels[$r->type] }}, asked by {{ $r->user->first_name }} {{ $r->user->last_name }} ({{ $r->user->email }})<br>
                    @if ($r->type === 'child')
                        Call the number on file: <a class="text-brand-500" href="tel:{{ $r->patient?->phone_number }}">{{ $r->patient?->phone_number ?: 'none' }}</a><br>
                        Number given: {{ $r->phone_number }}<br>
                        New account email: {{ $r->email }}
                    @else
                        Number given: <a class="text-brand-500" href="tel:{{ $r->phone_number }}">{{ $r->phone_number }}</a>
                    @endif
                </p>

                @if ($errors->any())
                    <p role="alert" class="text-red-500">{{ $errors->first() }}</p>
                @endif

                @if ($r->type === 'existing')
                    <label class="flex flex-col gap-1">Patient record
                        <select wire:model="patient_id" class="{{ $input }}">
                            <option value="">{{ $this->matches->isEmpty() ? 'No matching record' : 'Choose a record' }}</option>
                            @foreach ($this->matches as $p)
                                <option value="{{ $p->id }}">{{ $p->full_name }}, {{ $p->phone_number }}, born {{ $p->birth_date?->format('d/m/Y') ?? '?' }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif

                <div class="grid gap-3 sm:grid-cols-2">
                    <x-ui.button type="button" class="{{ $r->type === 'child' ? 'sm:col-span-2' : '' }}" wire:click="approve" wire:confirm="Did you call and verify their identity?" wire:loading.attr="disabled">
                        {{ $r->type === 'child' ? 'Approve after calling' : 'Link chosen record' }}
                    </x-ui.button>
                    @if ($r->type === 'existing')
                        <x-ui.button type="button" variant="outline" wire:click="approve(true)" wire:confirm="Create a new patient record for this person?" wire:loading.attr="disabled">Create new patient</x-ui.button>
                    @endif
                </div>

                <form wire:submit="reject" class="flex gap-2 border-t border-gray-100 pt-4 dark:border-gray-700">
                    <x-ui.input wire:model="reject_reason" placeholder="Reason for rejecting" aria-label="Reason for rejecting" />
                    <x-ui.button type="submit" variant="destructive" size="lg">Reject</x-ui.button>
                </form>
            </div>
        </div>
    @endif
</div>
