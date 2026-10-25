@extends('layouts.guest')

@section('title', 'Set up Relata — '.config('app.name'))

@section('content')
    <h1 class="mb-4">Set up Relata</h1>
    <p class="mb-6 text-sm text-muted">Create the company and the first administrator account. Later staff are added from inside Relata.</p>

    <form method="post" action="{{ route('setup.store') }}" class="space-y-4">
        @csrf

        <x-form-field name="company_name" label="Company name" :value="old('company_name')" required autocomplete="organization" />

        <x-form-field name="name" label="Your name" :value="old('name')" required autocomplete="name" />

        <x-form-field name="email" label="Email" type="email" :value="old('email')" required autocomplete="username" />

        <x-form-field name="password" label="Password" type="password" required autocomplete="new-password" help="At least 8 characters, with an uppercase letter, a lowercase letter, and a number." />

        <x-form-field name="password_confirmation" label="Confirm password" type="password" required autocomplete="new-password" />

        <div class="flex flex-wrap items-center gap-3 pt-2">
            <x-button variant="primary" type="submit">
                Create administrator
            </x-button>
            <a href="{{ route('welcome') }}" class="text-sm">Back</a>
        </div>
    </form>
@endsection
