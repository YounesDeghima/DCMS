@extends('layouts.fullscreen-layout')

@section('content')
    <div class="flex min-h-screen items-center justify-center p-6 dark:bg-gray-900">
        <div class="w-full max-w-md rounded-2xl border border-gray-200 bg-white p-8 text-center dark:border-gray-800 dark:bg-white/3">
            <div class="mx-auto mb-5 flex h-16 w-16 items-center justify-center rounded-full bg-yellow-100 text-yellow-600">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
                    <circle cx="12" cy="12" r="9" />
                    <path d="M12 7v5l3 2" />
                </svg>
            </div>

            <h1 class="mb-2 text-2xl font-semibold text-gray-800 dark:text-white/90">
                Waiting for approval
            </h1>

            <p class="mb-6 text-sm text-gray-500 dark:text-gray-400">
                @if (auth()->user()->role === 'patient')
                    Hi {{ auth()->user()->name }}, your request was sent. Reception will call you.
                @else
                    Hi {{ auth()->user()->name }}, your account was created.
                    An administrator still needs to give you access.
                @endif
            </p>

            <div class="space-y-3">
                @if (auth()->user()->role === 'patient')
                    <a href="{{ route('patient.home') }}" class="block text-sm text-brand-500">Back to my home</a>
                @endif

                <a href="{{ route('pending') }}" class="block text-sm text-brand-500 hover:text-brand-600">
                    Check again
                </a>

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <x-ui.button type="submit" class="w-full">Log out</x-ui.button>
                </form>
            </div>
        </div>
    </div>
@endsection
