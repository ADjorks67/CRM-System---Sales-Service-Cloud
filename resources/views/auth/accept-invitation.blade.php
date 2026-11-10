@extends('layouts.guest')

@section('title', 'Accept invitation — '.config('app.name'))

@section('content')
    <h1 class="mb-2">Join {{ $invitation->tenant?->name }}</h1>
    <p class="mb-6 text-sm text-muted">
        Hi {{ $invitation->name }}. Set a password to join as
        <strong>{{ $invitation->role?->name }}</strong>.
    </p>

    <form method="post" action="{{ route('invitations.accept.store', ['token' => $token]) }}" class="space-y-4">
        @csrf
        <x-form-field name="password" label="Password" type="password" required autocomplete="new-password" help="Min. 8 characters with upper, lower, and a number." />
        <x-form-field name="password_confirmation" label="Confirm password" type="password" required autocomplete="new-password" />
        <x-button variant="primary" type="submit">Create account</x-button>
    </form>
@endsection
