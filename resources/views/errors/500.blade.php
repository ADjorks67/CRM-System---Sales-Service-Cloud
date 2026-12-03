@extends('layouts.guest')

@section('title', 'Something went wrong · '.config('app.name'))

@section('content')
    <p class="text-sm font-semibold uppercase tracking-wide text-muted">500</p>
    <h1 class="mt-2 text-2xl font-semibold">Something went wrong on our side</h1>
    <p class="mt-3 text-sm text-secondary">The request couldn't be completed. Please try again in a moment — if it keeps happening, contact support and tell them what you were doing.</p>
    <div class="mt-6 flex flex-wrap gap-3">
        <a href="{{ url()->previous() === url()->current() ? route('welcome') : url()->previous() }}" class="btn btn-secondary">Go back</a>
        <a href="{{ auth()->check() ? route('today') : route('welcome') }}" class="btn btn-primary">{{ auth()->check() ? 'Go to Today' : 'Go home' }}</a>
    </div>
@endsection
