@extends('layouts.app')

@section('content')
    <x-ui.card class="max-w-xl">
        <a class="text-sm text-brand-500" href="{{ route('users') }}">Back to users</a>
        <div class="flex items-center gap-4">
            <img src="{{ $user->avatar_url }}" alt="" class="size-16 rounded-full object-cover">
            <x-ui.card.title class="mb-0">{{ $user->first_name }} {{ $user->last_name }}</x-ui.card.title>
        </div>
        <div class="text-sm text-gray-700 dark:text-gray-300">
            <p>Email: {{ $user->email }}</p>
            <p>Phone: {{ $user->phone_number ?: 'not recorded' }}</p>
            <p>Role: {{ ucfirst($user->role ?? 'guest') }}</p>
        </div>
        @if ($user->role === 'dentist' && $user->dentist)
            <a class="text-brand-500" href="{{ route('dentists.show', $user->dentist) }}">Open dentist profile</a>
        @endif
        @if ($user->patient)
            <a class="text-brand-500" href="{{ route('patients.show', $user->patient) }}">Open patient record</a>
        @endif
    </x-ui.card>
@endsection
