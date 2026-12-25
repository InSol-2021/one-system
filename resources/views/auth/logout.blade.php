@extends('layouts.auth')

@section('title', 'Sign out')

@section('content')
<div class="w-full max-w-sm">
    <div class="os-card os-card-pad">
        <div class="flex flex-col items-center text-center">
            <span class="os-icon-tile os-icon-tile-ink">
                <i class="fa-solid fa-right-from-bracket"></i>
            </span>
            <h2 class="mt-5 text-2xl font-semibold tracking-tight">Sign out of One System?</h2>
            <p class="mt-1.5 text-sm text-[var(--color-muted)]">
                You are signed in as {{ auth()->user()->username }}. Applications that you opened through One System stay signed in until you sign out there as well.
            </p>
        </div>

        <form class="mt-7 space-y-3" method="POST" action="{{ route('logout') }}">
            @csrf

            <button type="submit" class="os-btn os-btn-primary os-btn-block os-btn-lg">Sign out</button>
            <a href="{{ route(auth()->user()->isAdmin() ? 'admin.dashboard' : 'user.dashboard') }}" class="os-btn os-btn-secondary os-btn-block">Stay signed in</a>
        </form>
    </div>
</div>
@endsection
