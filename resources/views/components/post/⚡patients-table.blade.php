<?php

use App\Models\Patient;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public ?int $editingId = null;
    public bool $showForm = false;
    public array $form = [];

    public function boot(): void
    {
        abort_unless(in_array(Auth::user()?->role, ['admin', 'dentist', 'receptionist', 'assistant'], true), 403);
    }

    public function canEdit(): bool
    {
        return in_array(Auth::user()->role, ['admin', 'dentist', 'receptionist'], true);
    }

    #[Computed]
    public function patients()
    {
        return Patient::orderBy('last_name')->orderBy('first_name')->get();
    }

    public function create(): void
    {
        abort_unless($this->canEdit(), 403);
        $this->resetValidation();
        $this->editingId = null;
        $this->form = array_fill_keys(['first_name', 'last_name', 'birth_date', 'gender', 'phone_number', 'email', 'address', 'allergies', 'medical_notes'], '');
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        abort_unless($this->canEdit(), 403);
        $this->resetValidation();
        $patient = Patient::findOrFail($id);
        $this->editingId = $patient->id;
        $this->form = $patient->only(['first_name', 'last_name', 'gender', 'phone_number', 'email', 'address', 'allergies', 'medical_notes']);
        $this->form['birth_date'] = $patient->birth_date?->format('Y-m-d');
        $this->showForm = true;
    }

    public function save(): void
    {
        abort_unless($this->canEdit(), 403);

        $data = $this->validate([
            'form.first_name' => ['required', 'string', 'max:255'],
            'form.last_name' => ['required', 'string', 'max:255'],
            'form.birth_date' => ['required', 'date', 'before_or_equal:today'],
            'form.gender' => ['required', 'in:Male,Female'],
            'form.phone_number' => ['required', 'regex:/^\+?[0-9]{9,15}$/'],
            'form.email' => ['required', 'email', 'max:255'],
            'form.address' => ['required', 'string', 'max:255'],
            'form.allergies' => ['nullable', 'string', 'max:255'],
            'form.medical_notes' => ['nullable', 'string', 'max:255'],
        ])['form'];

        // These columns don't accept NULL
        $data['allergies'] = $data['allergies'] ?? '';
        $data['medical_notes'] = $data['medical_notes'] ?? '';

        if ($this->editingId) {
            Patient::findOrFail($this->editingId)->update($data);
        } else {
            Patient::create($data + ['user_id' => Auth::id()]);
        }

        $this->showForm = false;
        unset($this->patients);
    }

    public function delete(int $id): void
    {
        abort_unless(Auth::user()->role === 'admin', 403);
        Patient::findOrFail($id)->delete();
        unset($this->patients);
    }
};
?>

@php
    $input = 'w-full rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';
    $fields = [
        'first_name' => ['First name', 'text'], 'last_name' => ['Last name', 'text'],
        'birth_date' => ['Birth date', 'date'], 'phone_number' => ['Phone', 'tel'],
        'email' => ['Email', 'email'], 'address' => ['Address', 'text'],
        'allergies' => ['Allergies', 'text'], 'medical_notes' => ['Medical notes', 'text'],
    ];
@endphp

<div x-data="{ gender: 'all', search: '' }"
     class="rounded-2xl border border-gray-200 bg-white p-5 lg:p-6 dark:border-gray-800 dark:bg-white/3">

    <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex flex-col gap-3 sm:flex-row">
            <input type="search" x-model="search" placeholder="Search name, phone or email" aria-label="Search patients" class="{{ $input }}">
            <select x-model="gender" aria-label="Filter by gender" class="{{ $input }} sm:w-40">
                <option value="all">All genders</option>
                <option value="Male">Male</option>
                <option value="Female">Female</option>
            </select>
        </div>
        @if ($this->canEdit())
            <x-ui.button type="button" wire:click="create">Add patient</x-ui.button>
        @endif
    </div>

    @if ($showForm)
        <div class="fixed inset-0 z-[999999] flex items-center justify-center bg-black/50 p-4"
             wire:keydown.escape.window="$set('showForm', false)">
            <div role="dialog" aria-modal="true" aria-labelledby="patient-form-title"
                 x-trap.noscroll="true"
                 class="max-h-full w-full max-w-2xl overflow-y-auto rounded-2xl bg-white p-6 dark:bg-gray-900">

                <h3 id="patient-form-title" class="mb-4 text-lg font-semibold text-gray-800 dark:text-white/90">
                    {{ $editingId ? 'Edit patient' : 'Add patient' }}
                </h3>

                <form wire:submit="save" class="grid gap-4 sm:grid-cols-2">
                    @foreach ($fields as $name => [$label, $type])
                        <label class="text-sm text-gray-600 dark:text-gray-400">{{ $label }}
                            <input type="{{ $type }}" wire:model="form.{{ $name }}" class="{{ $input }} mt-1">
                            @error("form.$name") <span class="text-red-500">{{ $message }}</span> @enderror
                        </label>
                    @endforeach

                    <label class="text-sm text-gray-600 dark:text-gray-400">Gender
                        <select wire:model="form.gender" class="{{ $input }} mt-1">
                            <option value="">Choose</option>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                        </select>
                        @error('form.gender') <span class="text-red-500">{{ $message }}</span> @enderror
                    </label>

                    <div class="flex justify-end gap-3 sm:col-span-2">
                        <x-ui.button type="button" variant="outline" wire:click="$set('showForm', false)">Cancel</x-ui.button>
                        <x-ui.button type="submit">Save patient</x-ui.button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="border-b border-gray-100 text-xs text-gray-500 dark:border-white/5 dark:text-gray-400">
            <tr>
                @foreach (['Name', 'Age', 'Gender', 'Phone', 'Email', 'Actions'] as $heading)
                    <th class="px-4 py-3 text-start font-medium">{{ $heading }}</th>
                @endforeach
            </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 text-gray-600 dark:divide-white/5 dark:text-gray-400">
            @forelse ($this->patients as $patient)
                <tr wire:key="patient-{{ $patient->id }}-{{ md5($patient->toJson()) }}"
                    x-show="(gender === 'all' || gender === @js($patient->gender))
                            && @js(mb_strtolower("$patient->first_name $patient->last_name $patient->phone_number $patient->email")).includes(search.trim().toLowerCase())">
                    <td class="px-4 py-3 font-medium text-gray-800 dark:text-white/90"><a href="{{ route('patients.show', $patient) }}" class="hover:text-brand-500">{{ $patient->first_name }} {{ $patient->last_name }}</a></td>
                    <td class="px-4 py-3">{{ $patient->birth_date?->age ?? '—' }}</td>
                    <td class="px-4 py-3">{{ $patient->gender ?? '—' }}</td>
                    <td class="px-4 py-3">{{ $patient->phone_number }}</td>
                    <td class="px-4 py-3">{{ $patient->email }}</td>
                    <td class="px-4 py-3 whitespace-nowrap">
                        @if ($this->canEdit())
                            <button type="button" wire:click="edit({{ $patient->id }})" class="me-3 font-medium text-brand-500">Edit</button>
                        @endif
                        @if (auth()->user()->role === 'admin')
                            <button type="button" wire:click="delete({{ $patient->id }})"
                                    wire:confirm="Delete this patient and their linked records?"
                                    class="font-medium text-red-500">Delete</button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-8 text-center">No patients yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
