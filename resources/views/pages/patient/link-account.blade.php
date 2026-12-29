@extends('layouts.app')

@section('content')
    @php
        $input = 'h-11 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';
        $fields = $child
            ? ['email' => ["{$child->first_name}'s email", 'email'], 'phone_number' => ['Phone number we can call', 'tel']]
            : ['first_name' => ['First name', 'text'], 'last_name' => ['Last name', 'text'],
               'birth_date' => ['Birth date', 'date'], 'phone_number' => ['Phone number you gave the clinic', 'tel']];
    @endphp

    <div class="mx-auto max-w-md rounded-2xl border border-gray-200 bg-white p-6 text-sm text-gray-700 dark:border-gray-800 dark:bg-white/3 dark:text-gray-300">
        <h1 class="mb-2 text-lg font-semibold text-gray-800 dark:text-white/90">
            {{ $child ? "Give {$child->first_name} their own account" : 'Link my existing patient file' }}
        </h1>
        <p class="mb-4">Reception will call you to check your identity before anything changes.</p>

        @error('request') <p class="mb-3 text-red-500">{{ $message }}</p> @enderror

        <form method="POST" action="{{ route('link.store') }}" class="space-y-4">
            @csrf
            @if ($child) <input type="hidden" name="patient_id" value="{{ $child->id }}"> @endif

            @foreach ($fields as $name => [$label, $type])
                <label class="block">{{ $label }}
                    <input type="{{ $type }}" name="{{ $name }}" value="{{ old($name) }}" required class="{{ $input }} mt-1">
                    @error($name) <span class="text-red-500">{{ $message }}</span> @enderror
                </label>
            @endforeach

            <x-ui.button type="submit" class="w-full">Send request</x-ui.button>
        </form>
    </div>
@endsection
