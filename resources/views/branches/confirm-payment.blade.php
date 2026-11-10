@extends('layouts.app')
@section('title', 'Confirm branch add-on · '.config('app.name'))
@section('content')
    <div class="mx-auto max-w-lg">
        <h1 class="mb-2 text-2xl font-semibold">Confirm extra branch</h1>
        <p class="mb-6 text-sm text-secondary">
            Activating <strong>{{ $branch->name }}</strong> adds
            <strong>GH₵{{ number_format($extraBranchPrice, 2) }}/month</strong> to your Relata subscription.
            You will be charged this amount now via Paystack (no silent activation).
        </p>

        <div class="mb-6 rounded-xl border border-border bg-card p-4 text-sm">
            <p>Current estimated monthly total: <strong>GH₵{{ number_format($summary['subscription_monthly_ghs'], 2) }}</strong></p>
            <p class="mt-2">After this branch is live: <strong>GH₵{{ number_format($projectedMonthly, 2) }}</strong></p>
        </div>

        <form method="post" action="{{ route('branches.confirm-payment', $branch) }}" class="space-y-4">
            @csrf
            <label class="flex items-start gap-2 text-sm">
                <input type="checkbox" name="confirm" value="1" required class="mt-1">
                <span>I understand this is a recurring monthly add-on of GH₵{{ number_format($extraBranchPrice, 2) }} and want to proceed to Paystack.</span>
            </label>
            @error('payment')
                <p class="text-sm text-error">{{ $message }}</p>
            @enderror
            <div class="flex flex-wrap gap-3">
                <x-button type="submit" variant="primary">Pay GH₵{{ number_format($extraBranchPrice, 2) }} with Paystack</x-button>
                <a class="btn btn-secondary" href="{{ route('branches.index') }}">Cancel</a>
            </div>
        </form>
    </div>
@endsection
