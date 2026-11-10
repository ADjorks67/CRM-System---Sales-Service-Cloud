@extends('layouts.guest')

@section('title', 'Verify email — '.config('app.name'))

@section('content')
    <h1 class="mb-4">Verify your email</h1>
    <p class="mb-6 text-sm text-muted">
        We sent a 6-digit code to <strong>{{ auth()->user()?->email }}</strong>.
        Enter it below before billing checkout and shop setup.
    </p>

    <x-toast type="success" />
    <x-toast type="error" />

    <form method="post" action="{{ route('verification.verify') }}" class="space-y-4">
        @csrf
        <label class="block text-sm">
            <span class="mb-1 block font-medium">Verification code</span>
            <input
                type="text"
                name="code"
                inputmode="numeric"
                pattern="[0-9]*"
                maxlength="6"
                required
                autocomplete="one-time-code"
                class="min-h-11 w-full rounded border border-border bg-page px-3 py-2 text-sm tracking-widest"
                autofocus
            >
        </label>
        @error('code')
            <p class="text-sm text-error">{{ $message }}</p>
        @enderror
        <x-button variant="primary" type="submit" class="w-full">
            Verify email
        </x-button>
    </form>

    <form method="post" action="{{ route('verification.send') }}" class="mt-4">
        @csrf
        <button type="submit" class="text-sm text-secondary underline">
            Resend verification code
        </button>
    </form>

    <form method="post" action="{{ route('logout') }}" class="mt-6">
        @csrf
        <button type="submit" class="text-sm text-muted underline">Sign out</button>
    </form>
@endsection
