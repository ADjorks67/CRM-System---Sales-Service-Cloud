@extends('layouts.guest')

@section('title', 'Access denied · '.config('app.name'))

@section('content')
    <p class="text-sm font-semibold uppercase tracking-wide text-muted">403</p>
    <h1 class="mt-2 text-2xl font-semibold">You don't have access to this page</h1>
    <p class="mt-3 text-sm text-secondary">Your account isn't allowed to do this. If you think it should be, ask your shop owner to check your role, or go back to a page you can use.</p>
    <div class="mt-6 flex flex-wrap gap-3">
        <a href="{{ url()->previous() === url()->current() ? route('welcome') : url()->previous() }}" class="btn btn-secondary">Go back</a>
        <a href="{{ auth()->check() ? route('today') : route('login') }}" class="btn btn-primary">{{ auth()->check() ? 'Go to Today' : 'Log in' }}</a>
    </div>
@endsection
