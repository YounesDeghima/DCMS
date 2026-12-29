<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($token) ? 'Set your password' : 'Forgot password' }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-screen items-center justify-center bg-gray-50 p-4">
@php($input = 'h-11 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800')

<form method="POST" action="{{ isset($token) ? route('password.update') : route('password.email') }}"
      class="w-full max-w-sm space-y-4 rounded-2xl border border-gray-200 bg-white p-6">
    @csrf
    <h1 class="text-xl font-semibold text-gray-800">{{ isset($token) ? 'Set your password' : 'Forgot password' }}</h1>

    @if (session('status'))
        <p role="status" class="text-sm text-green-600">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <p role="alert" class="text-sm text-red-500">{{ $errors->first() }}</p>
    @endif

    <input type="email" name="email" value="{{ old('email', $email ?? '') }}" placeholder="Email" aria-label="Email" required class="{{ $input }}">

    @isset($token)
        <input type="hidden" name="token" value="{{ $token }}">
        <input type="password" name="password" placeholder="New password (8+ characters)" aria-label="New password" required class="{{ $input }}">
        <input type="password" name="password_confirmation" placeholder="Repeat password" aria-label="Repeat password" required class="{{ $input }}">
    @endisset

    <button type="submit" class="h-11 w-full rounded-lg bg-brand-500 text-sm font-medium text-white">
        {{ isset($token) ? 'Save password' : 'Send link' }}
    </button>
</form>
</body>
</html>
