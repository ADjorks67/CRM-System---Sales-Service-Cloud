@extends('layouts.app')

@php
    use App\Support\RelataDate;
    use App\Support\RelataLabels;
    $tabs = [
        'details' => 'Details',
        'files' => 'Files',
        'payments' => 'Payments',
        'proofs' => 'Proofs',
        'history' => 'History',
    ];
    if (! ($needsProofs ?? false)) {
        unset($tabs['proofs']);
    }
@endphp

@section('title', ($order->reference ?? 'Order').' · '.config('app.name'))

@section('content')
    <div class="sticky top-14 z-10 mb-4 rounded-xl border border-border bg-card/95 p-4 shadow-sm backdrop-blur">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="text-xs uppercase tracking-wide text-muted">Order</p>
                <h1 class="truncate text-xl font-semibold text-primary sm:text-2xl">{{ $order->reference }}</h1>
                <p class="mt-1 text-sm text-secondary">
                    {{ $order->customer?->name }}
                    @if ($order->customer?->phone)
                        · <a class="text-accent no-underline hover:underline" href="tel:{{ $order->customer->phone }}">{{ $order->customer->phone }}</a>
                    @endif
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="rounded-full border border-border bg-surface px-3 py-1 text-sm">{{ $order->status?->label() }}</span>
                <span class="rounded-full border border-border bg-surface px-3 py-1 text-sm">{{ ucfirst((string) $order->payment_status) }}</span>
                <span class="rounded-full border border-border bg-surface px-3 py-1 text-sm">
                    {{ $order->confirmed_deadline_at ? RelataDate::friendly($order->confirmed_deadline_at) : 'Deadline not confirmed' }}
                </span>
                @if (! empty($whatsappUrl))
                    <a class="btn btn-secondary" href="{{ $whatsappUrl }}" target="_blank" rel="noopener">WhatsApp</a>
                @endif
            </div>
        </div>
    </div>

    <section class="form-section mb-6" aria-labelledby="next-step-heading">
        <header class="form-section__header">
            <h2 id="next-step-heading">Next step</h2>
            <p>{{ $nextStep['description'] }}</p>
        </header>
        <div class="flex flex-wrap items-end gap-4">
            <div class="min-w-0 flex-1">
                <p class="text-lg font-semibold text-primary">{{ $nextStep['title'] }}</p>
            </div>
            @if (! empty($nextStep['primary_status']) && collect($allowedTransitions)->contains(fn ($s) => $s->value === $nextStep['primary_status']))
                <form method="post" action="{{ route('orders.status', $order) }}">
                    @csrf
                    <input type="hidden" name="status" value="{{ $nextStep['primary_status'] }}">
                    <button class="btn btn-primary" type="submit">{{ $nextStep['primary_label'] }}</button>
                </form>
            @endif
        </div>
        <div class="mt-4 grid gap-4 lg:grid-cols-3">
            <div>
                <h3 class="mb-2 text-sm font-semibold text-muted">Update status</h3>
                @if (count($allowedTransitions) === 0)
                    <p class="text-sm text-secondary">No further status changes.</p>
                @else
                    <form method="post" action="{{ route('orders.status', $order) }}" class="space-y-2">
                        @csrf
                        <select name="status" class="crm-input" required>
                            @foreach ($allowedTransitions as $status)
                                <option value="{{ $status->value }}">{{ $status->label() }}</option>
                            @endforeach
                        </select>
                        <input name="note" class="crm-input" placeholder="Optional note">
                        <button class="btn btn-secondary" type="submit">Save status</button>
                    </form>
                @endif
            </div>
            <div>
                <h3 class="mb-2 text-sm font-semibold text-muted">Confirm pickup time</h3>
                <form method="post" action="{{ route('orders.confirm-deadline', $order) }}" class="space-y-2">
                    @csrf
                    <input type="datetime-local" name="confirmed_deadline_at" required class="crm-input" value="{{ old('confirmed_deadline_at', $order->confirmed_deadline_at?->format('Y-m-d\TH:i')) }}">
                    <button class="btn btn-secondary" type="submit">Confirm time</button>
                </form>
            </div>
            <div>
                <h3 class="mb-2 text-sm font-semibold text-muted">Confirm price</h3>
                <form method="post" action="{{ route('orders.confirm-price', $order) }}" class="space-y-2">
                    @csrf
                    <input type="number" step="0.01" min="0" name="quoted_amount" required class="crm-input" value="{{ old('quoted_amount', $order->quoted_amount) }}" placeholder="0.00">
                    <button class="btn btn-secondary" type="submit">Confirm price</button>
                </form>
            </div>
        </div>
    </section>

    <div class="mb-4 border-b border-border" role="tablist" aria-label="Order sections" data-order-tabs>
        @foreach ($tabs as $id => $label)
            <button
                type="button"
                role="tab"
                id="tab-{{ $id }}"
                class="order-tab px-4 py-2 text-sm font-medium text-secondary hover:text-primary data-[active=true]:border-b-2 data-[active=true]:border-accent data-[active=true]:text-primary"
                data-tab="{{ $id }}"
                aria-controls="panel-{{ $id }}"
                aria-selected="{{ $loop->first ? 'true' : 'false' }}"
                data-active="{{ $loop->first ? 'true' : 'false' }}"
            >{{ $label }}</button>
        @endforeach
    </div>

    @foreach ($tabs as $id => $label)
        <div
            id="panel-{{ $id }}"
            role="tabpanel"
            aria-labelledby="tab-{{ $id }}"
            class="order-tab-panel {{ $loop->first ? '' : 'hidden' }}"
            data-panel="{{ $id }}"
            @if (! $loop->first) hidden @endif
        >
            @include('orders.partials.tab-'.$id)
        </div>
    @endforeach
@endsection

@push('scripts')
<script>
(() => {
    const root = document.querySelector('[data-order-tabs]');
    if (!root) return;
    const tabs = [...root.querySelectorAll('[data-tab]')];
    const panels = [...document.querySelectorAll('[data-panel]')];

    const activate = (id, pushHash = true) => {
        tabs.forEach((tab) => {
            const on = tab.dataset.tab === id;
            tab.setAttribute('aria-selected', on ? 'true' : 'false');
            tab.dataset.active = on ? 'true' : 'false';
            tab.tabIndex = on ? 0 : -1;
        });
        panels.forEach((panel) => {
            const on = panel.dataset.panel === id;
            panel.classList.toggle('hidden', !on);
            panel.hidden = !on;
        });
        if (pushHash) {
            history.replaceState(null, '', '#' + id);
        }
    };

    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => activate(tab.dataset.tab));
        tab.addEventListener('keydown', (event) => {
            let next = null;
            if (event.key === 'ArrowRight') next = tabs[(index + 1) % tabs.length];
            if (event.key === 'ArrowLeft') next = tabs[(index - 1 + tabs.length) % tabs.length];
            if (event.key === 'Home') next = tabs[0];
            if (event.key === 'End') next = tabs[tabs.length - 1];
            if (next) {
                event.preventDefault();
                next.focus();
                activate(next.dataset.tab);
            }
        });
    });

    const fromHash = (location.hash || '#details').replace('#', '');
    const initial = tabs.some((t) => t.dataset.tab === fromHash) ? fromHash : tabs[0]?.dataset.tab;
    if (initial) activate(initial, false);
    window.addEventListener('hashchange', () => {
        const id = (location.hash || '#details').replace('#', '');
        if (tabs.some((t) => t.dataset.tab === id)) activate(id, false);
    });
})();
</script>
@endpush
