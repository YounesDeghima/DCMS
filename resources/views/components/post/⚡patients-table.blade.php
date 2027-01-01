<?php

use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component {
    use WithPagination;

    #[Locked]
    public ?int $editingId = null;
    public bool $showForm = false;
    public array $form = [];
    public string $sort = 'name_asc';
    public string $search = '';
    public string $gender = 'all';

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
        $direction = str_ends_with($this->sort, '_desc') ? 'desc' : 'asc';

        $column = match (str_replace(['_asc', '_desc'], '', $this->sort)) {
            'age' => 'birth_date',
            'gender' => 'gender',
            'phone' => 'phone_number',
            'email' => 'email',
            default => 'last_name',
        };

        // Ascending age means descending birth date
        $columnDirection = $column === 'birth_date'
            ? ($direction === 'asc' ? 'desc' : 'asc')
            : $direction;

        $nameDirection = $column === 'last_name' ? $direction : 'asc';

        $query = Patient::query()
            ->when($this->gender !== 'all', fn($q) => $q->where('gender', $this->gender))
            ->when(trim($this->search) !== '', function ($q) {
                // Every typed word must match at least one column
                foreach (preg_split('/\s+/', trim($this->search)) as $word) {
                    $q->where(fn($sub) => $sub
                        ->where('first_name', 'like', "%{$word}%")
                        ->orWhere('last_name', 'like', "%{$word}%")
                        ->orWhere('phone_number', 'like', "%{$word}%")
                        ->orWhere('email', 'like', "%{$word}%"));
                }
            })
            ->orderBy($column, $columnDirection)
            ->orderBy('last_name', $nameDirection)
            ->orderBy('first_name', $nameDirection)
            ->orderBy('id');

        $patients = $query->paginate(15);

        // e.g. after deleting the only patient on the last page
        if ($patients->isEmpty() && $patients->currentPage() > 1) {
            $this->setPage($patients->lastPage());
            $patients = $query->paginate(15);
        }

        return $patients;
    }

    public function sortBy(string $column): void
    {
        $this->sort = $this->sort === "{$column}_asc" ? "{$column}_desc" : "{$column}_asc";
        $this->resetPage();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'gender', 'sort'], true)) {
            $this->resetPage();
        }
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
        $this->form['birth_date'] = $patient->birth_date?->format('Y-m-d') ?? '';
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
            'form.email' => ['nullable', 'email', 'max:255'],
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
            Patient::create($data + ['created_by' => Auth::id()]);
        }

        $this->showForm = false;
        unset($this->patients);
    }
    public $message = '';
    public function invite(int $id): void
    {
        abort_unless($this->canEdit(), 403);
        $patient = Patient::findOrFail($id);

        if ($patient->user_id || !$patient->email) {
            return;
        }

        $user = User::where('email', $patient->email)->first();
        $pass = '';
        if (!$user) {
            $user = new User();
            $pass = Str::random(40);
            $user->forceFill([
                'first_name' => $patient->first_name,
                'last_name'=>$patient->last_name,
                'email' => $patient->email,
                'phone_number'=>$patient->phone_number,
                'role' => 'patient',
                'password' => Hash::make($pass),
            ])->save();

            rescue(fn() => Password::sendResetLink(['email' => $user->email]));

            if ($user->role === 'patient') {
                $patient->forceFill(['user_id' => $user->id])->save();
            }
            $this->message = "{$patient->email} now has access to this patient.";

            unset($this->patients);
        }
        else{
            $this->message = 'a user with this email address already exits pls chose another one gng 😭✌️';
        }
    }




    public function delete(int $id): void
    {
        abort_unless(Auth::user()->role === 'admin', 403);

        try {
            Patient::findOrFail($id)->delete();
        } catch (QueryException $e) {
            $this->js("alert('This patient has records and cannot be deleted.')");
            return;
        }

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

<div class="rounded-2xl border border-gray-200 bg-white p-5 lg:p-6 dark:border-gray-800 dark:bg-white/3">
    @if ($message)
        <p role="status" class="mb-3 text-sm text-green-600">{{ $message }}</p>
    @endif
    <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex flex-col gap-3 sm:flex-row">
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search name, phone or email"
                   aria-label="Search patients" class="{{ $input }}">

            <select wire:model.live="gender" aria-label="Filter by gender"
                    class="h-11 rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 shadow-theme-xs focus:border-brand-300 focus:ring-3 focus:ring-brand-500/10 focus:outline-hidden sm:w-40 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                <option value="all">All genders</option>
                <option value="Male">Male</option>
                <option value="Female">Female</option>
            </select>

            <select wire:model.live="sort" aria-label="Sort patients" class="{{ $input }} sm:w-52">
                <option value="name_asc">Name (A to Z)</option>
                <option value="name_desc">Name (Z to A)</option>
                <option value="age_asc">Age (youngest first)</option>
                <option value="age_desc">Age (oldest first)</option>
                <option value="gender_asc">Gender (Female first)</option>
                <option value="gender_desc">Gender (Male first)</option>
                <option value="phone_asc">Phone (ascending)</option>
                <option value="phone_desc">Phone (descending)</option>
                <option value="email_asc">Email (A to Z)</option>
                <option value="email_desc">Email (Z to A)</option>
            </select>
        </div>

        @if ($this->canEdit())
            <x-ui.button type="button" wire:click="create">Add patient</x-ui.button>
        @endif
    </div>

    @if ($showForm)
        <div
            class="fixed inset-0 z-[999999] flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm dark:bg-black/75"
            wire:keydown.escape.window="$set('showForm', false)">
            <div role="dialog" aria-modal="true" aria-labelledby="patient-form-title"
                 x-trap.noscroll="true"
                 class="max-h-full w-full max-w-2xl overflow-y-auto rounded-2xl border border-gray-200 bg-white p-6 shadow-2xl dark:border-gray-600 dark:bg-gray-800">

                <h3 id="patient-form-title" class="mb-4 text-lg font-semibold text-gray-800 dark:text-white/90">
                    {{ $editingId ? 'Edit patient' : 'Add patient' }}
                </h3>

                <form wire:submit="save" class="grid gap-5 sm:grid-cols-2">
                    @php
                        $placeholders = [
                            'first_name' => 'Amina', 'last_name' => 'Benali', 'birth_date' => 'yyyy-mm-dd',
                            'phone_number' => '0555123456', 'email' => 'info@gmail.com', 'address' => 'Street, city',
                            'allergies' => 'e.g. Penicillin', 'medical_notes' => 'e.g. Diabetic',
                        ];
                    @endphp

                    @foreach ($fields as $name => [$label, $type])
                        <x-ui.field class="gap-1.5">
                            <x-ui.field.label for="{{ $name }}">{{ $label }}</x-ui.field.label>

                            @if ($name === 'birth_date')
                                <div class="relative" wire:ignore
                                     x-init="window.flatpickr($el.querySelector('input'), { dateFormat: 'Y-m-d', maxDate: 'today', defaultDate: $wire.form.birth_date, static: true })">
                                    <x-ui.input type="text" id="{{ $name }}" wire:model="form.birth_date"
                                                placeholder="{{ $placeholders[$name] }}" class="w-full pe-10"/>
                                    <span
                                        class="pointer-events-none absolute end-3.5 top-1/2 -translate-y-1/2 text-gray-500 dark:text-gray-400">
                        <x-svg.calendar class="size-5"/>
                    </span>
                                </div>
                            @else
                                <x-ui.input type="{{ $type }}" id="{{ $name }}" wire:model="form.{{ $name }}"
                                            placeholder="{{ $placeholders[$name] }}"/>
                            @endif

                            @error("form.$name") <p class="text-sm text-red-500">{{ $message }}</p> @enderror
                        </x-ui.field>
                    @endforeach

                    <x-ui.field class="gap-1.5">
                        <x-ui.field.label for="gender">Gender</x-ui.field.label>

                        <select id="gender" wire:model="form.gender" class="{{ $input }} h-11">
                            <option value="">Select gender</option>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                        </select>

                        @error('form.gender') <p class="text-sm text-red-500">{{ $message }}</p> @enderror
                    </x-ui.field>

                    <div class="flex justify-end gap-3 sm:col-span-2">
                        <x-ui.button type="button" variant="outline" wire:click="$set('showForm', false)">Cancel
                        </x-ui.button>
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
                @foreach (['name' => 'Name', 'age' => 'Age', 'gender' => 'Gender', 'phone' => 'Phone', 'email' => 'Email'] as $column => $heading)
                    <th class="px-4 py-3 text-start font-medium"
                        aria-sort="{{ $sort === "{$column}_asc" ? 'ascending' : ($sort === "{$column}_desc" ? 'descending' : 'none') }}">
                        <button type="button" wire:click="sortBy('{{ $column }}')"
                                class="inline-flex items-center gap-1 font-medium">
                            {{ $heading }}
                            <span
                                aria-hidden="true">{{ $sort === "{$column}_asc" ? '▲' : ($sort === "{$column}_desc" ? '▼' : '↕') }}</span>
                        </button>
                    </th>
                @endforeach
                <th class="px-4 py-3 text-start font-medium">Actions</th>
            </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 text-gray-600 dark:divide-white/5 dark:text-gray-400">
            @forelse ($this->patients as $patient)
                <tr wire:key="patient-{{ $patient->id }}-{{ md5($patient->toJson()) }}">
                    <td class="px-4 py-3 font-medium text-gray-800 dark:text-white/90">@if (auth()->user()->role === 'assistant')
                            {{ $patient->full_name }}
                        @else
                            <a class="text-brand-500"
                               href="{{ route('patients.show', $patient) }}">{{ $patient->full_name }}</a>
                        @endif</td>
                    <td class="px-4 py-3">{{ $patient->birth_date?->age ?? '—' }}</td>
                    <td class="px-4 py-3">{{ $patient->gender ?? '—' }}</td>
                    <td class="px-4 py-3">{{ $patient->phone_number }}</td>
                    <td class="px-4 py-3">{{ $patient->email }}</td>
                    <td class="px-4 py-3 whitespace-nowrap">
                        @if ($this->canEdit())
                            <button type="button" wire:click="edit({{ $patient->id }})"
                                    class="me-3 font-medium text-brand-500">Edit
                            </button>
                        @endif
                        @if ($this->canEdit() && ! $patient->user_id && $patient->email)
                            <button type="button" wire:click="invite({{ $patient->id }})"
                                    wire:confirm="Give {{ $patient->email }} access to this patient?"
                                    class="me-3 font-medium text-brand-500">Invite
                            </button>
                        @endif
                        @if (auth()->user()->role === 'admin')
                            <button type="button" wire:click="delete({{ $patient->id }})"
                                    wire:confirm="Delete this patient? Patients with records can’t be deleted."
                                    class="font-medium text-red-500">Delete
                            </button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6"
                        class="px-4 py-8 text-center">{{ $search !== '' || $gender !== 'all' ? 'No matching patients.' : 'No patients yet.' }}</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">
        {{ $this->patients->links() }}
    </div>
</div>
