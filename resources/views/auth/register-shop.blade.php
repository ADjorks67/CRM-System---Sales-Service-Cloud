@extends('layouts.guest')

@section('title', 'Create your shop — '.config('app.name'))

@section('forceDarkTheme')
    <script>document.documentElement.dataset.theme = 'dark';</script>
@endsection

@push('styles')
    <style>
        .relata-register .field-group { margin-bottom: 20px; }
        @media (max-width: 320px) {
            .relata-register h1 { font-size: 1.375rem; }
        }
        .plan-card {
            border: 1px solid var(--border);
            border-radius: var(--radius-md);
            background: var(--surface);
            padding: 1rem;
            cursor: pointer;
        }
        .plan-card:has(input:checked) {
            border-color: var(--accent);
            box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--accent) 40%, transparent);
        }
    </style>
@endpush

@section('content')
    <div class="relata-register min-w-0 w-full">
        <h1 class="mb-2 text-text">Create your shop</h1>
        <p class="mb-6 text-sm text-muted">Pick a plan, create your shop once, then pay with Paystack. Choosing a plan does not activate paid features.</p>

        <form method="post" action="{{ route('register.shop.store') }}" class="min-w-0 w-full">
            @csrf

            <fieldset class="mb-6 space-y-3">
                <legend class="mb-2 text-sm font-medium text-text">Choose a plan <span class="text-error">*</span></legend>

                <label class="plan-card block">
                    <div class="flex items-start gap-3">
                        <input type="radio" name="plan_code" value="starter" class="mt-1" required @checked(old('plan_code', 'starter') === 'starter')>
                        <div>
                            <p class="font-medium text-text">Starter @if($starter?->formattedPrice()) — {{ $starter->formattedPrice() }}/month @endif</p>
                            <p class="mt-1 text-xs text-muted">One branch, public orders, artwork uploads, manual cash/MoMo, tracking, basic dashboard.</p>
                        </div>
                    </div>
                </label>

                <label class="plan-card block {{ $growthAvailable ? '' : 'opacity-70' }}">
                    <div class="flex items-start gap-3">
                        <input type="radio" name="plan_code" value="growth" class="mt-1" @checked(old('plan_code') === 'growth') @disabled(! $growthAvailable)>
                        <div>
                            <p class="font-medium text-text">
                                Growth
                                @if ($growthAvailable)
                                    — {{ $growth->formattedPrice() }}/month
                                @else
                                    — not available for purchase yet
                                @endif
                            </p>
                            <p class="mt-1 text-xs text-muted">Everything in Starter, plus extra branches, formal quotations, and Growth entitlements when configured.</p>
                        </div>
                    </div>
                </label>
                @error('plan_code')<p class="text-sm text-error">{{ $message }}</p>@enderror
            </fieldset>

            <x-form-field class="field-group" name="name" label="Your name" :value="old('name')" required autocomplete="name" />
            <x-form-field class="field-group" name="shop_name" label="Shop name" :value="old('shop_name')" required autocomplete="organization" />
            <x-form-field class="field-group" name="phone" label="Phone (Ghana)" :value="old('phone')" required autocomplete="tel" help="Example: 0241234567" />
            <x-form-field class="field-group" name="email" label="Email" type="email" :value="old('email')" required autocomplete="username" />
            <x-form-field class="field-group" name="password" label="Password" type="password" required autocomplete="new-password" help="At least 8 characters, with upper, lower, and a number." />
            <x-form-field class="field-group" name="password_confirmation" label="Confirm password" type="password" required autocomplete="new-password" />

            <label class="mb-5 flex items-start gap-2 text-sm text-text">
                <input type="checkbox" name="consent" value="1" class="mt-1" @checked(old('consent')) required>
                <span>I agree to the <a href="{{ route('legal.terms') }}" class="text-accent underline" target="_blank" rel="noopener">Terms</a> and <a href="{{ route('legal.privacy') }}" class="text-accent underline" target="_blank" rel="noopener">Privacy Policy</a> for Relata shop accounts.</span>
            </label>
            @error('consent')
                <p class="mb-5 text-sm text-error">{{ $message }}</p>
            @enderror

            <div class="flex flex-wrap items-center gap-3 pt-2">
                <x-button variant="primary" type="submit">Create shop</x-button>
                <a href="{{ route('login') }}" class="text-sm">Already have an account? Log in</a>
            </div>
        </form>
    </div>
@endsection
