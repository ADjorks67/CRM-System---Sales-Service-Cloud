@extends('layouts.guest')

@section('title', 'Page not found · '.config('app.name'))

@section('content')
    <p class="text-sm font-semibold uppercase tracking-wide text-muted">404</p>
    <h1 class="mt-2 text-2xl font-semibold">We couldn't find that page</h1>
    <p class="mt-3 text-sm text-secondary">The link may be old or mistyped, or the record may have been removed. Check the address, or head back and try again.</p>
    <div class="mt-6 flex flex-wrap gap-3">
        <a href="{{ url()->previous() === url()->current() ? route('welcome') : url()->previous() }}" class="btn btn-secondary">Go back</a>
        <a href="{{ auth()->check() ? route('today') : route('welcome') }}" class="btn btn-primary">{{ auth()->check() ? 'Go to Today' : 'Go home' }}</a>
    </div>
@endsection
