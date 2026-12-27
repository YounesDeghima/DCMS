@extends('layouts.app')

@section('content')
    <x-common.page-breadcrumb pageTitle="Inventory" />

    <livewire:post.inventory-item-table />
@endsection
