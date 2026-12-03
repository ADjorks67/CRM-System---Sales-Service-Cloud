@extends('layouts.guest')

@section('title', 'Too many attempts · '.config('app.name'))

@section('content')
    <p class="text-sm font-semibold uppercase tracking-wide text-muted">429</p>
    <h1 class="mt-2 text-2xl font-semibold">Too many attempts</h1>
    <p class="mt-3 text-sm text-secondary">You've made this request too many times in a short period. Wait a minute, then try again. If you keep seeing this, contact your shop owner.</p>
    <div class="mt-6">
        <a href="{{ url()->previous() === url()->current() ? route('welcome') : url()->previous() }}" class="btn btn-secondary">Go back</a>
    </div>
@endsection
