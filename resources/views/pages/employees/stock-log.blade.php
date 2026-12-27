@extends('layouts.app')

@section('content')
    <x-common.page-breadcrumb pageTitle="Stock log" />

    <livewire:post.stock-log-table />
@endsection
