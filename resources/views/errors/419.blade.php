@extends('layouts.guest')

@section('title', 'Session expired · '.config('app.name'))

@section('content')
    <p class="text-sm font-semibold uppercase tracking-wide text-muted">419</p>
    <h1 class="mt-2 text-2xl font-semibold">Your session expired</h1>
    <p class="mt-3 text-sm text-secondary">This page was open too long, so the security token expired. Go back and try again — if you were filling in a form, copy anything important first, then resend it.</p>
    <div class="mt-6 flex flex-wrap gap-3">
        <a href="{{ url()->previous() === url()->current() ? route('welcome') : url()->previous() }}" class="btn btn-secondary">Go back</a>
        <a href="{{ route('login') }}" class="btn btn-primary">Log in again</a>
    </div>
@endsection
