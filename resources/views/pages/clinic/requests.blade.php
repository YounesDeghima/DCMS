@extends('layouts.app')

@section('content')
    <h1 class="mb-4 text-xl font-semibold text-gray-800 dark:text-white/90">Booking requests</h1>

    <livewire:post.requests-table />
@endsection
