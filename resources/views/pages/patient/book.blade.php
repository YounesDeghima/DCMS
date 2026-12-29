@extends('layouts.app')

@section('content')
    <h1 class="mb-4 text-2xl font-semibold text-gray-800 dark:text-white/90">Book an appointment</h1>

    <livewire:post.booking-form :services="$services" :dentists="$dentists" :free-days="$freeDays" />
@endsection
