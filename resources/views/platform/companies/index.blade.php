@extends('layouts.app')
@section('title', 'Platform companies — '.config('app.name'))
@section('content')
    <h1 class="mb-4 text-2xl font-semibold">Companies</h1>
    <p class="mb-4 text-sm text-secondary">Platform admin view — artwork is not listed here. Record Ghana DPC registration status before paid launch (RL-PRV-002).</p>
    <div class="overflow-x-auto rounded border border-border bg-surface">
        <table class="crm-table-cards min-w-full text-sm">
            <thead>
                <tr class="border-b border-border text-left text-muted">
                    <th class="px-3 py-3">Shop</th>
                    <th class="px-3 py-3">Slug</th>
                    <th class="px-3 py-3">Plan</th>
                    <th class="px-3 py-3">Status</th>
                    <th class="px-3 py-3">DPC</th>
                    <th class="px-3 py-3"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($companies as $company)
                    @php
                        $dpc = $company->settings['dpc_registration_status'] ?? 'not_started';
                    @endphp
                    <tr class="border-t border-border align-top">
                        <td class="px-3 py-3" data-label="Shop">{{ $company->name }}</td>
                        <td class="px-3 py-3" data-label="Slug">{{ $company->slug }}</td>
                        <td class="px-3 py-3" data-label="Plan">{{ $company->subscription?->plan?->name ?? '—' }}</td>
                        <td class="px-3 py-3" data-label="Status">
                            {{ $company->subscription?->status ?? '—' }}
                            @if ($company->orders_paused)
                                <span> · paused</span>
                            @endif
                        </td>
                        <td class="px-3 py-3" data-label="DPC">
                            <form method="post" action="{{ route('platform.companies.compliance', $company) }}" class="space-y-2">
                                @csrf
                                <select name="dpc_registration_status" class="crm-input text-sm" onchange="this.form.requestSubmit()">
                                    <option value="not_started" @selected($dpc === 'not_started')>Not started</option>
                                    <option value="submitted" @selected($dpc === 'submitted')>Submitted</option>
                                    <option value="confirmed" @selected($dpc === 'confirmed')>Confirmed</option>
                                </select>
                                <input type="text" name="dpc_registration_note" class="crm-input text-sm" maxlength="500" placeholder="Note / reference" value="{{ $company->settings['dpc_registration_note'] ?? '' }}">
                            </form>
                        </td>
                        <td class="px-3 py-3 space-x-2" data-label="Actions">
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
