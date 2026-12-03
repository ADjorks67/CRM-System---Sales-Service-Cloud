@extends('layouts.app')
@section('title', 'Job types — '.config('app.name'))
@section('content')
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold">Job types</h1>
            <p class="mt-1 text-sm text-secondary">Each job type decides which questions the public order form asks and how orders are summarised.</p>
        </div>
        <a href="{{ route('shop.job-types.create') }}" class="btn btn-primary">New job type</a>
    </div>

    @if (session('success'))
        <p class="mb-4 rounded border border-border bg-surface px-3 py-2 text-sm text-accent" role="status">{{ session('success') }}</p>
    @endif
    @if (session('error'))
        <p class="mb-4 rounded border border-[var(--danger)] bg-surface px-3 py-2 text-sm text-[var(--danger)]" role="alert">{{ session('error') }}</p>
    @endif

    <div class="overflow-x-auto rounded border border-border bg-surface">
        <table class="crm-table-cards min-w-full text-sm">
            <thead class="border-b border-border text-left text-muted">
                <tr>
                    <th class="px-3 py-3">Name</th>
                    <th class="px-3 py-3">Key</th>
                    <th class="px-3 py-3">Fields</th>
                    <th class="px-3 py-3">Pickup / qty</th>
                    <th class="px-3 py-3">Orders</th>
                    <th class="px-3 py-3">Status</th>
                    <th class="px-3 py-3"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($types as $type)
                    <tr class="border-t border-border">
                        <td class="px-3 py-3 font-medium" data-label="Name">{{ $type->name }}{{ $type->is_system ? '' : ' ' }}@if (! $type->is_system)<span class="text-xs text-muted">(custom)</span>@endif</td>
                        <td class="px-3 py-3 text-muted" data-label="Key"><code class="text-xs">{{ $type->key }}</code></td>
                        <td class="px-3 py-3" data-label="Fields">{{ count($type->fields ?? []) }}</td>
                        <td class="px-3 py-3 text-secondary" data-label="Pickup / qty">
                            {{ $type->uses_pickup ? 'Pickup' : 'No pickup' }} · {{ $type->uses_quantity ? 'Qty' : 'No qty' }}
                        </td>
                        <td class="px-3 py-3" data-label="Orders">{{ $type->orders_count }}</td>
                        <td class="px-3 py-3" data-label="Status">
                            @if ($type->is_active)
                                <span class="rounded-full border border-border bg-page px-2 py-0.5 text-xs">Active</span>
                            @else
                                <span class="rounded-full border border-border bg-page px-2 py-0.5 text-xs text-muted">Inactive</span>
                            @endif
                        </td>
                        <td class="px-3 py-3 text-right" data-label="">
                            <a class="text-accent underline" href="{{ route('shop.job-types.edit', $type) }}">Edit</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
