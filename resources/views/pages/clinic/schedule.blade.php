
@extends('layouts.app')

@section('content')
    <x-clinic.flash />
    <livewire:post.schedule-table :title="$title" />
@endsection

