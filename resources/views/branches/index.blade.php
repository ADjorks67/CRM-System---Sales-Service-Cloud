@extends('layouts.app')
@section('title', 'Branches · '.config('app.name'))
@section('content')
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold">Branches</h1>
            <p class="mt-1 text-sm text-secondary">Each live branch can have its own order link, hours and slots.</p>
        </div>
    </div>

    <x-toast type="success" />
    <x-toast type="error" />

    <ul class="space-y-3">
        @foreach ($branches as $branch)
            <li class="flex flex-wrap items-start justify-between gap-3 rounded-xl border border-border bg-card p-4">
                <div>
                    <p class="font-medium text-primary">
                        {{ $branch->name }}
                        @if ($branch->is_primary)<span class="ml-2 text-xs text-accent">Primary</span>@endif
                        <span class="ml-2 rounded-full border border-border px-2 py-0.5 text-xs">{{ ucfirst($branch->status) }}</span>
                    </p>
                    <p class="text-sm text-secondary">{{ $branch->city }} · {{ $branch->phone }}</p>
                    @if ($branch->isLive())
                        <p class="text-xs text-muted break-all">{{ route('public.orders.create', auth()->user()->company->slug) }}?branch={{ $branch->id }}</p>
                    @elseif ($branch->isPending())
                        <p class="text-xs text-secondary">Pending verified payment — cannot take orders until Paystack confirms.</p>
                    @else
                        <p class="text-xs text-secondary">Deactivated — history preserved; not counted toward live capacity.</p>
                    @endif
                </div>
                <div class="flex flex-wrap gap-2">
                    @if ($branch->isPending() && auth()->user()?->isShopOwner())
                        <a class="btn btn-primary" href="{{ route('branches.confirm-payment.show', $branch) }}">
                            Pay GH₵{{ number_format($extraBranchPrice, 0) }} to activate
                        </a>
                    @endif
                    <a class="btn btn-secondary" href="{{ route('branches.edit', $branch) }}">Edit</a>
                </div>
            </li>
        @endforeach
    </ul>

    <section class="mt-6 rounded-xl border border-dashed border-accent/40 bg-card p-5">
        <h2 class="text-lg font-semibold text-primary">Need another location?</h2>
        <p class="mt-1 text-sm text-secondary">
            @if ($isGrowth)
                Growth includes {{ $includedBranches }} branches. Extra live branches are GH₵{{ number_format($extraBranchPrice, 0) }}/month after verified Paystack payment.
            @else
                Starter includes 1 branch. Extra branches are GH₵{{ number_format($extraBranchPrice, 0) }}/month (up to {{ $maxExtras }} extras) after verified Paystack payment.
            @endif
        </p>
        @if ($canAddBranch)
            <a class="btn btn-primary mt-4" href="{{ route('branches.create') }}">Add branch</a>
        @else
            <p class="mt-4 text-sm text-secondary">Branch limit reached. Upgrade to Growth or pay for an extra branch capacity.</p>
        @endif
    </section>
@endsection
