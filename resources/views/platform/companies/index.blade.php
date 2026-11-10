@extends('layouts.app')
@section('title', 'Platform companies — '.config('app.name'))
@section('content')
    <h1 class="mb-4 text-2xl font-semibold">Companies</h1>
    <p class="mb-4 text-sm text-secondary">Platform admin view — artwork is not listed here.</p>
    <div class="overflow-x-auto rounded border border-border bg-surface">
        <table class="min-w-full text-sm">
            <thead>
                <tr class="border-b border-border text-left text-muted">
                    <th class="px-3 py-3">Shop</th>
                    <th class="px-3 py-3">Slug</th>
                    <th class="px-3 py-3">Plan</th>
                    <th class="px-3 py-3">Status</th>
                    <th class="px-3 py-3"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($companies as $company)
                    <tr class="border-t border-border">
                        <td class="px-3 py-3">{{ $company->name }}</td>
                        <td class="px-3 py-3">{{ $company->slug }}</td>
                        <td class="px-3 py-3">{{ $company->subscription?->plan?->name ?? '—' }}</td>
                        <td class="px-3 py-3">
                            {{ $company->subscription?->status ?? '—' }}
                            @if ($company->orders_paused)
                                <span> · paused</span>
                            @endif
                        </td>
                        <td class="px-3 py-3 space-x-2">
                            <form class="inline" method="post" action="{{ route('platform.companies.suspend', $company) }}">
                                @csrf
                                <button class="btn" type="submit">Suspend</button>
                            </form>
                            <form class="inline" method="post" action="{{ route('platform.companies.reactivate', $company) }}">
                                @csrf
                                <button class="btn btn-primary" type="submit">Reactivate</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $companies->links() }}</div>
@endsection
