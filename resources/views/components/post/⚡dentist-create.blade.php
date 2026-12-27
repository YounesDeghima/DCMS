<?php

use App\Models\Dentist;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public int $userId;
    public string $specialty = '';

    public function mount(): void
    {
        $this->specialty = config('clinic.specialties')[0];
    }

    public function create()
    {
        abort_unless(Auth::user()->role === 'admin', 403);
        User::where('role', 'dentist')->whereDoesntHave('dentist')->findOrFail($this->userId);
        $this->validate(['specialty' => ['required', Rule::in(config('clinic.specialties'))]]);

        $dentist = Dentist::create(['user_id' => $this->userId, 'specialty' => $this->specialty]);

        return $this->redirectRoute('dentists.show', $dentist);
    }
};
?>

<form wire:submit="create" class="flex flex-wrap gap-2">
    <x-ui.native-select wire:model="specialty" class="max-w-xs" aria-label="Specialty">
        @foreach (config('clinic.specialties') as $option)
            <option value="{{ $option }}">{{ str_replace('_', ' ', $option) }}</option>
        @endforeach
    </x-ui.native-select>
    <x-ui.button type="submit" size="lg">Create profile</x-ui.button>
</form>
