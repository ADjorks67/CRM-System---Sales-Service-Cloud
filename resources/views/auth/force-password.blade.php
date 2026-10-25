@extends('layouts.guest')

@section('title', 'Change password — '.config('app.name'))

@section('content')
    <h1 class="mb-4">Change your password</h1>
    <p class="mb-6 text-sm text-muted">Your administrator set a temporary password. Choose a new one before you continue. It must be at least 8 characters and include upper, lower, and a number. You cannot reuse the temporary password.</p>

    <form method="post" action="{{ route('password.force.store') }}" class="space-y-4">
        @csrf

        <x-form-field name="password" label="New password" type="password" required autocomplete="new-password" />
        <x-form-field name="password_confirmation" label="Confirm password" type="password" required autocomplete="new-password" />

        <div class="flex flex-wrap items-center gap-3 pt-2">
            <x-button variant="primary" type="submit">
                Save password
            </x-button>
        </div>
    </form>

    <form method="post" action="{{ route('logout') }}" class="mt-4">
        @csrf
        <button type="submit" class="text-sm text-secondary">Sign out</button>
    </form>
@endsection
