<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

new class extends Component {
    public string $password = '';

    public function delete()
    {
        $this->validate(['password' => ['required', 'current_password']]);


        $user = Auth::user();

        if ($user->hasClinicRecords()) {
            throw ValidationException::withMessages(['password' => 'Your account is linked to clinic records, so it can’t be deleted.']);
        } else {
            Auth::guard('web')->logout();
            $user->deleteAccount();

            session()->invalidate();
            session()->regenerateToken();

            return $this->redirect('/');
        }


    }
};
?>

<div>
    <x-ui.dialog>
        <x-ui.button type="button" variant="outline" class="border-red-300 text-red-500" @click="show()">
            <x-svg.trash-bin class="size-5"/>
            <span>Delete</span>
        </x-ui.button>

        <x-ui.dialog.content class="sm:max-w-md">
            <x-ui.dialog.header>
                <x-ui.dialog.title>Delete account?</x-ui.dialog.title>
                <x-ui.dialog.description>This can't be undone. Enter your password to confirm.</x-ui.dialog.description>
            </x-ui.dialog.header>

            <form wire:submit="delete" class="space-y-4">
                <x-ui.input type="password" wire:model="password" placeholder="Password" required/>
                @error('password') <p class="text-sm text-red-500">{{ $message }}</p> @enderror
                <x-ui.button type="submit" variant="outline" class="border-red-300 text-red-500">Yes, delete it
                </x-ui.button>
            </form>
        </x-ui.dialog.content>
    </x-ui.dialog>
</div>
