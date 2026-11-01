@extends('layouts.guest')

@section('title', 'Shop setup — '.config('app.name'))

@section('content')
    <h1 class="mb-2">Set up your shop</h1>
    <p class="mb-6 text-sm text-muted">A few details so customers can find your order form. You can refine hours and prices later.</p>

    <form method="post" action="{{ route('setup.wizard.update') }}" class="space-y-4">
        @csrf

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

        <div class="flex flex-wrap items-center gap-3 pt-2">
            <x-button variant="primary" type="submit">Finish setup</x-button>
        </div>
    </form>
@endsection
