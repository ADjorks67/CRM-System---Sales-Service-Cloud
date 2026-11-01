@extends('layouts.guest')

@section('title', 'Create your shop — '.config('app.name'))

@section('content')
    <h1 class="mb-2">Create your shop</h1>
    <p class="mb-6 text-sm text-muted">Open Relata for your printing business. Customers will order through your public link — they never need an account.</p>

    <form method="post" action="{{ route('register.shop.store') }}" class="space-y-4">
        @csrf

        <x-form-field name="name" label="Your name" :value="old('name')" required autocomplete="name" />
        <x-form-field name="shop_name" label="Shop name" :value="old('shop_name')" required autocomplete="organization" />
        <x-form-field name="phone" label="Phone (Ghana)" :value="old('phone')" required autocomplete="tel" help="Example: 0241234567" />
        <x-form-field name="email" label="Email" type="email" :value="old('email')" required autocomplete="username" />
        <x-form-field name="password" label="Password" type="password" required autocomplete="new-password" help="At least 8 characters, with upper, lower, and a number." />
        <x-form-field name="password_confirmation" label="Confirm password" type="password" required autocomplete="new-password" />

        <label class="flex items-start gap-2 text-sm">
            <input type="checkbox" name="consent" value="1" class="mt-1" @checked(old('consent')) required>
            <span>I agree to the Terms and Privacy Notice for Relata shop accounts.</span>
        </label>
        @error('consent')
            <p class="text-sm text-error">{{ $message }}</p>
        @enderror

        <div class="flex flex-wrap items-center gap-3 pt-2">
            <x-button variant="primary" type="submit">Create shop</x-button>
            <a href="{{ route('login') }}" class="text-sm">Already have an account? Log in</a>
        </div>
    </form>
@endsection
