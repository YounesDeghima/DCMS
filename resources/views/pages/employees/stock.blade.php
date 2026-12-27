@extends('layouts.app')

@section('content')
    <x-common.page-breadcrumb pageTitle="Stock" />

    <livewire:post.stock-table />
@endsection
