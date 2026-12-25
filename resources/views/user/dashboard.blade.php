@extends('user.layouts.app')

@section('title', 'My Dashboard - CAS User')

@section('content')
    @include('partials.page-error')
    <livewire:user.user-dashboard />
@endsection