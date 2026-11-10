@extends('layouts.guest')

@section('title', 'Shop setup · '.config('app.name'))

@section('content')
    <h1 class="mb-2">Set up your shop</h1>
    <p class="mb-6 text-sm text-muted">Guided first-run: shop link, hours, prices tip, payment details, then your QR poster.</p>

    <form method="post" action="{{ route('setup.wizard.update') }}" class="form-section space-y-4">
        @csrf

        <h2 class="text-sm font-semibold uppercase text-muted">Shop name and link</h2>
        <x-form-field name="shop_name" label="Shop name" :value="old('shop_name', $company->name)" required />
        <x-form-field
            name="slug"
            label="Order link name"
            :value="old('slug', $company->slug)"
            required
            help="Customers will open /order/your-link-name"
        />
        <x-form-field name="branch_name" label="Primary branch name" :value="old('branch_name', $branch?->name ?? 'Main')" required />
        <x-form-field name="branch_phone" label="Branch phone" :value="old('branch_phone', $branch?->phone)" />
        <x-form-field name="branch_city" label="City" :value="old('branch_city', $branch?->city ?? 'Accra')" />

        <h2 class="pt-2 text-sm font-semibold uppercase text-muted">Opening hours</h2>
        <x-form-field
            name="opening_hours"
            label="Opening hours"
            :value="old('opening_hours', $company->settings['opening_hours'] ?? 'Mon–Sat 8am–6pm')"
            help="Shown to your team and used for pickup slots."
        />

        <h2 class="pt-2 text-sm font-semibold uppercase text-muted">Payment details</h2>
        <x-form-field name="momo_network" label="Mobile money network" :value="old('momo_network', $company->settings['momo_network'] ?? 'MTN')" />
        <x-form-field name="momo_number" label="MoMo number" :value="old('momo_number', $company->settings['momo_number'] ?? '')" />
        <x-form-field name="momo_account_name" label="Account name" :value="old('momo_account_name', $company->settings['momo_account_name'] ?? '')" />

        <div class="rounded border border-border bg-page p-3 text-sm text-secondary">
            <p class="font-medium text-text">Prices and QR poster</p>
            <p class="mt-1">After you finish, add your price list and print the QR poster from Today. Your public order link will be ready immediately.</p>
            @if ($orderUrl)
                <p class="mt-2 break-all text-accent">{{ $orderUrl }}</p>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-3 pt-2">
            <x-button variant="primary" type="submit">Finish setup</x-button>
        </div>
    </form>
@endsection
