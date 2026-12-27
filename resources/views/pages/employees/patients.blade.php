@extends('layouts.app')

@section('content')
    <x-common.page-breadcrumb pageTitle="Patients" />

    <livewire:post.patients-table />
@endsection
