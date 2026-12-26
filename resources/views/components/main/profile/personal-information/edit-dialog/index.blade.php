@php
    $user = auth()->user();
    [$firstName, $lastName] = array_pad(explode(' ', $user->name, 2), 2, '');
    $avatar = $user->avatar_path
        ? asset('storage/'.$user->avatar_path)
        : asset('assets/images/user/owner.png');
    $fields = [
        ['first_name', 'First Name', 'text', $user->first_name],
        ['last_name', 'Last Name', 'text', $user->last_Name],
        ['email', 'Email Address', 'email', $user->email],
        ['phone_number', 'Phone', 'tel', $user->phone_number],
    ];
@endphp
<x-ui.dialog.content class="max-h-[90vh] w-full overflow-hidden p-0 sm:max-w-2xl">
    <x-ui.scroll-area class="max-h-[90vh]" viewport-class="max-h-[90vh]">
        <div class="p-6 sm:p-8">
            <x-ui.dialog.header class="gap-1 sm:gap-2">
                <x-ui.dialog.title class="text-xl font-semibold text-gray-800 sm:text-2xl dark:text-white/90">
                    Edit Personal Information
                </x-ui.dialog.title>
                <x-ui.dialog.description class="text-sm text-gray-500 dark:text-gray-400">
                    Update your details to keep your profile up-to-date.
                </x-ui.dialog.description>
            </x-ui.dialog.header>

            <form method="POST" action="{{route('profile.update')}}"
                class="mt-4 space-y-6"
                  enctype="multipart/form-data" class="mt-4 space-y-6">
                @csrf


                <x-main.profile.personal-information.edit-dialog.avatar-upload-section/>

                <x-main.profile.personal-information.edit-dialog.personal-details-fields />



                <!-- Footer Actions -->
                <div class="flex flex-col-reverse justify-end gap-3 pt-3 sm:flex-row">
                    <x-ui.button type="button" variant="outline" @click="close()">
                        Close
                    </x-ui.button>
                    <x-ui.button type="submit">Save Changes</x-ui.button>
                </div>
            </form>
        </div>
    </x-ui.scroll-area>
</x-ui.dialog.content>
