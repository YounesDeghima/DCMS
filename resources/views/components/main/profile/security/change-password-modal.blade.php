<x-ui.dialog.content class="max-w-[calc(100%-2rem)] rounded-3xl p-6 sm:max-w-146 sm:p-10">
    <x-ui.dialog.header class="gap-2 pe-14 text-start">
        <x-ui.dialog.title class="text-xl font-semibold text-gray-800 sm:text-2xl dark:text-white/90">
            Change Password
        </x-ui.dialog.title>
        <x-ui.dialog.description class="text-sm text-gray-500 dark:text-gray-400">
            Use a strong password to protect your account
        </x-ui.dialog.description>
    </x-ui.dialog.header>

    <form method="POST" action="{{ route('password.change') }}" class="space-y-5">
        @csrf
        @method('PUT')

        @foreach ([
            'current_password' => 'Current Password',
            'password' => 'New Password',
            'password_confirmation' => 'Confirm Password',
        ] as $name => $label)
            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="{{ $name }}">{{ $label }}</x-ui.field.label>
                <x-ui.input type="password" id="{{ $name }}" name="{{ $name }}" required />
                @error($name, 'password') <p class="text-sm text-red-500">{{ $message }}</p> @enderror
            </x-ui.field>
        @endforeach

        <x-ui.dialog.footer class="mx-0 mb-0 gap-3 p-0 pt-2 sm:justify-end">
            <x-ui.dialog.close as-child>
                <x-ui.button variant="outline" type="button">Close</x-ui.button>
            </x-ui.dialog.close>
            <x-ui.button type="submit">Save Changes</x-ui.button>
        </x-ui.dialog.footer>
    </form>
</x-ui.dialog.content>
