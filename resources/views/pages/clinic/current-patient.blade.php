@extends('layouts.app')

@section('content')
    <livewire:post.dentist-workspace :patient-id="$patientId" />
@endsection
