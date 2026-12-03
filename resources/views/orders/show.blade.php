@extends('layouts.app')

@php
    use App\Enums\PrintOrderStatus;
    use App\Enums\RoleSlug;
    use App\Support\RelataDate;

    $status = $order->status;
    $isClosed = in_array($status, [PrintOrderStatus::Completed, PrintOrderStatus::Cancelled], true);
    $isAccepting = in_array($status, [PrintOrderStatus::NewRequest, PrintOrderStatus::UnderReview], true);
    $isPreProduction = in_array($status, [
        PrintOrderStatus::NewRequest,
        PrintOrderStatus::UnderReview,
        PrintOrderStatus::NeedsInformation,
        PrintOrderStatus::AwaitingApproval,
        PrintOrderStatus::Confirmed,
        PrintOrderStatus::OnHold,
    ], true);
    $pickupInputValue = old(
        'confirmed_deadline_at',
        ($order->confirmed_deadline_at ?? $order->requested_deadline_at)?->format('Y-m-d\\TH:i')
    );
    $tabs = ['specifications' => 'Specifications'];
    $showProofs = ($needsProofs ?? false) && ! auth()->user()?->hasRole(RoleSlug::Cashier);
    if (auth()->user()?->can('reviewCustomerView', $order) || $showProofs) {
        $tabs['review'] = 'Review & send';
    }
    $tabs['activity'] = 'Activity';
    if (($showFiles ?? true)) {
        $tabs['files'] = 'Files ('.$order->files->count().')';
    }
    $stages = [
        PrintOrderStatus::NewRequest->value => 'New',
        PrintOrderStatus::NeedsInformation->value => 'Awaiting Customer',
        PrintOrderStatus::Confirmed->value => 'Accepted',
        PrintOrderStatus::AwaitingApproval->value => 'Design & Proof',
        PrintOrderStatus::Production->value => 'In Production',
        PrintOrderStatus::ReadyForCollection->value => 'Ready for Collection',
        PrintOrderStatus::Completed->value => 'Completed',
    ];
    $stageStatus = match ($status) {
        PrintOrderStatus::UnderReview => PrintOrderStatus::NewRequest,
        PrintOrderStatus::OnHold => PrintOrderStatus::Confirmed,
        default => $status,
    };
    $currentStage = array_search($stageStatus->value, array_keys($stages), true);
@endphp

@section('title', ($order->reference ?? 'Order').' · '.config('app.name'))

@section('content')
    <header class="mb-5 rounded-xl border border-border bg-card p-4 sm:p-5">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <p class="text-xs uppercase tracking-wide text-muted">Order</p>
                <h1 class="text-xl font-semibold sm:text-2xl">{{ $order->reference ?: '#'.$order->id }}</h1>
                <a class="mt-1 inline-block text-sm text-primary underline" href="{{ route('customers.show', $order->customer) }}">{{ $order->customer?->name ?: 'Customer' }}</a>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <x-ui.status-badge :status="$order->status" />
                <span class="rounded-full border border-border bg-surface px-3 py-1 text-sm">{{ $order->confirmed_deadline_at ? RelataDate::friendly($order->confirmed_deadline_at) : ($order->requested_deadline_at ? 'Requested '.RelataDate::friendly($order->requested_deadline_at) : 'No deadline set') }}</span>
            </div>
        </div>

        @if ($status === PrintOrderStatus::Completed)
            <p class="mt-3 text-sm text-secondary">Completed on {{ $completedAt ? RelataDate::friendly($completedAt) : 'date unavailable' }}.</p>
        @elseif ($status === PrintOrderStatus::Cancelled)
            <p class="mt-3 text-sm text-secondary">Cancelled on {{ $order->statusHistories->last()?->created_at ? RelataDate::friendly($order->statusHistories->last()->created_at) : 'date unavailable' }}.</p>
        @endif

        @if ($status !== PrintOrderStatus::Cancelled)
            <ol class="mt-5 grid grid-cols-2 gap-2 text-xs sm:grid-cols-4 lg:grid-cols-7" aria-label="Order progress">
                @foreach ($stages as $stageStatusValue => $stageLabel)
                    @php($isReached = $currentStage !== false && $loop->index <= $currentStage)
                    <li class="rounded-lg border border-border px-2 py-2 {{ $isReached ? 'bg-surface-raised text-primary' : 'text-muted' }}">
                        <span class="mr-1" aria-hidden="true">{{ $isReached ? '✓' : $loop->iteration }}</span>{{ $stageLabel }}
                    </li>
                @endforeach
            </ol>
        @endif

        @if ($isAccepting && ! auth()->user()?->hasRole(RoleSlug::Designer) && ! auth()->user()?->hasRole(RoleSlug::Cashier) && $canEditPrice)
            <section class="mt-4 border-t border-border pt-4" aria-labelledby="accept-order-heading">
                <div><h2 id="accept-order-heading" class="font-semibold">Review and confirm</h2><p class="mt-1 text-sm text-secondary">Set the price and confirm the requested pickup before accepting.</p></div>
                <form method="post" action="{{ route('orders.accept', $order) }}" class="mt-3 grid gap-3 sm:grid-cols-2">@csrf
                    <div><label class="form-label" for="accept_quoted_amount">Price (GH₵)</label><input id="accept_quoted_amount" class="crm-input" type="number" min="0" step="0.01" name="quoted_amount" value="{{ old('quoted_amount', $order->quoted_amount) }}" data-quote-input data-initial-quote="{{ $order->quoted_amount ?? '' }}" required></div>
                    @if ($order->quoted_amount !== null)
                        <div><label class="form-label" for="accept_change_reason">Reason for price change</label><input id="accept_change_reason" class="crm-input" name="change_reason" maxlength="1000" data-quote-reason placeholder="Required only if the price changes"></div>
                    @endif
                    <div><label class="form-label" for="accept_confirmed_deadline_at">Confirmed pickup</label><input id="accept_confirmed_deadline_at" class="crm-input" type="datetime-local" name="confirmed_deadline_at" value="{{ $pickupInputValue }}"></div>
                    <div><label class="form-label" for="customer_note">Optional note to customer</label><input id="customer_note" class="crm-input" name="customer_note" maxlength="2000" value="{{ old('customer_note', $order->customer_note) }}"></div>
                    <div class="sm:col-span-2"><button class="btn btn-primary" type="submit">Accept order</button></div>
                </form>
            </section>
        @endif

        @if (! $isClosed && ! auth()->user()?->hasRole(RoleSlug::Designer) && ! auth()->user()?->hasRole(RoleSlug::Cashier))
            <div class="mt-4 border-t border-border pt-4">
                <div><h2 class="font-semibold">{{ $nextStep['title'] }}</h2><p class="mt-1 text-sm text-secondary">{{ $nextStep['description'] }}</p></div>
                <div class="mt-3 flex flex-wrap items-center gap-3">
                    @if (! empty($nextStep['primary_status']) && collect($allowedTransitions)->contains(fn ($transition) => $transition->value === $nextStep['primary_status']))
                        <form method="post" action="{{ route('orders.status', $order) }}" class="flex flex-wrap items-center gap-3">
                            @csrf
                            <input type="hidden" name="status" value="{{ $nextStep['primary_status'] }}">
                            @if ($nextStep['primary_status'] === PrintOrderStatus::Completed->value)
                                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="collection_confirmed" value="1" required> Customer collected this order</label>
                            @endif
                            <button class="btn btn-primary" type="submit">{{ $nextStep['primary_label'] }}</button>
                        </form>
                    @elseif (! empty($nextStep['primary_href']))
                        <a class="btn btn-primary" href="{{ $nextStep['primary_href'] }}">{{ $nextStep['primary_label'] }}</a>
                    @elseif (! empty($nextStep['primary_anchor']) && $nextStep['primary_anchor'] === '#review')
                        <button class="btn btn-primary" type="button" data-open-tab="review">{{ $nextStep['primary_label'] }}</button>
                    @elseif (! empty($nextStep['primary_anchor']))
                        <a class="btn btn-primary" href="{{ $nextStep['primary_anchor'] }}">{{ $nextStep['primary_label'] }}</a>
                    @elseif ($status === PrintOrderStatus::Confirmed && $order->quoted_amount === null && $canEditPrice)
                        <form method="post" action="{{ route('orders.confirm-price', $order) }}" class="flex flex-wrap items-end gap-2">
                            @csrf
                            <div><label class="form-label" for="confirmed_quote">Price (GH₵)</label><input id="confirmed_quote" class="crm-input" type="number" name="quoted_amount" min="0" step="0.01" required></div>
                            <button class="btn btn-primary" type="submit">Confirm price</button>
                        </form>
                    @endif
                    @if ($isAccepting && collect($allowedTransitions)->contains(fn ($transition) => $transition === PrintOrderStatus::NeedsInformation))
                        <form method="post" action="{{ route('orders.status', $order) }}">
                            @csrf
                            <input type="hidden" name="status" value="{{ PrintOrderStatus::NeedsInformation->value }}">
                            <input type="hidden" name="note" value="Asked customer for more information">
                            <button class="btn btn-secondary" type="submit">Ask customer for information</button>
                        </form>
                    @endif
                </div>
                @if ($menuTransitions->isNotEmpty())
                    <details class="mt-3">
                        <summary class="cursor-pointer text-sm font-medium text-secondary">Change status</summary>
                        <form method="post" action="{{ route('orders.status', $order) }}" class="mt-3 flex flex-wrap items-end gap-3">
                            @csrf
                            <div>
                                <label class="form-label" for="change_status">Move to</label>
                                <select id="change_status" name="status" class="crm-input" required>
                                    @foreach ($menuTransitions as $transition)
                                        <option value="{{ $transition->value }}">{{ $transition->label() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="min-w-[14rem] flex-1">
                                <label class="form-label" for="status_note">Note</label>
                                <input id="status_note" name="note" class="crm-input" maxlength="2000">
                            </div>
                            <div class="min-w-[14rem] flex-1">
                                <label class="form-label" for="override_reason">Override reason</label>
                                <input id="override_reason" name="override_reason" class="crm-input" maxlength="2000" placeholder="Required to skip steps or start production without an approved proof">
                            </div>
                            <label class="flex items-center gap-2 pb-2 text-sm"><input type="checkbox" name="collection_confirmed" value="1"> Customer collected</label>
                            <button class="btn btn-secondary" type="submit">Update status</button>
                        </form>
                    </details>
                @endif
            </div>
        @endif

        @if (! $isClosed && ! $isAccepting && auth()->user()?->can('confirmDeadline', $order))
            <form method="post" action="{{ route('orders.confirm-deadline', $order) }}" class="mt-4 flex flex-wrap items-end gap-3 border-t border-border pt-4">@csrf
                <div class="min-w-[15rem] flex-1"><label class="form-label" for="confirmed_deadline_at">Confirmed pickup</label><input id="confirmed_deadline_at" class="crm-input" type="datetime-local" name="confirmed_deadline_at" value="{{ $order->confirmed_deadline_at?->format('Y-m-d\\TH:i') }}"></div>
                <button class="btn btn-secondary" type="submit">Save pickup</button>
            </form>
        @endif

        @if ($status === PrintOrderStatus::ReadyForCollection && $whatsappUrl)
            <p class="mt-3"><a class="btn btn-secondary" href="{{ $whatsappUrl }}" target="_blank" rel="noopener">Notify customer</a></p>
        @endif
        @can('reopen', $order)
            <form method="post" action="{{ route('orders.reopen', $order) }}" class="mt-3 flex flex-wrap gap-2 border-t border-border pt-3">
                @csrf<input class="crm-input min-w-0 flex-1" name="note" maxlength="2000" placeholder="Reopen reason (optional)">
                <button class="btn btn-secondary" type="submit">Reopen order</button>
            </form>
        @endcan
    </header>

    <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <main class="min-w-0">
            <div class="mb-4 flex gap-1 overflow-x-auto border-b border-border pb-px" role="tablist" aria-label="Order details" data-order-tabs>
                @foreach ($tabs as $id => $label)
                    <button type="button" role="tab" id="tab-{{ $id }}" class="order-tab inline-flex min-h-11 shrink-0 items-center px-3 text-sm font-medium text-secondary hover:text-primary data-[active=true]:border-b-2 data-[active=true]:border-accent data-[active=true]:text-primary" data-tab="{{ $id }}" aria-controls="panel-{{ $id }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" data-active="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </div>
            @foreach ($tabs as $id => $label)
                <section id="panel-{{ $id }}" role="tabpanel" aria-labelledby="tab-{{ $id }}" class="order-tab-panel {{ $loop->first ? '' : 'hidden' }}" data-panel="{{ $id }}" @if (! $loop->first) hidden @endif>
                    @include('orders.partials.tab-'.$id)
                </section>
            @endforeach
        </main>

        <aside class="space-y-4">
            <section class="rounded-xl border border-border bg-card p-4">
                <h2 class="font-semibold">Customer</h2>
                <a class="mt-2 inline-block text-sm font-medium underline" href="{{ route('customers.show', $order->customer) }}">{{ $order->customer?->name ?: 'Customer' }}</a>
                <p class="mt-1 text-sm text-secondary">{{ $order->customer?->phone ?: 'No phone provided' }}</p>
                <p class="text-sm text-secondary">{{ $order->customer?->email ?: 'No email provided' }}</p>
            </section>

            @can('managePayments', $order)
                <section class="rounded-xl border border-border bg-card p-4" aria-label="Payment summary">
                    <h2 class="font-semibold">Payment summary</h2>
                    <dl class="mt-3 space-y-2 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-secondary">Total</dt><dd>{{ $order->quoted_amount !== null ? 'GH₵ '.number_format((float) $order->quoted_amount, 2) : 'Not set' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-secondary">Paid</dt><dd>GH₵ {{ $order->amountPaidFormatted() }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-secondary">Balance</dt><dd><x-ui.status-badge :status="$order->balanceDue()" kind="balance">GH₵ {{ $order->balanceDue() }}</x-ui.status-badge></dd></div>
                    </dl>
                    <div class="mt-3">
                        @if ($order->isFullyPaid())
                            <x-ui.status-badge :status="'paid'" kind="payment">Paid in full</x-ui.status-badge>
                        @else
                            <x-ui.status-badge :status="$order->payment_status" kind="payment">{{ ucfirst((string) $order->payment_status) }}</x-ui.status-badge>
                            <a class="btn btn-secondary mt-3 w-full" href="{{ route('payments.record.order', $order) }}">Record payment</a>
                        @endif
                    </div>
                    <a class="mt-3 inline-block text-sm text-accent hover:underline" href="{{ route('payments.index', ['order' => $order->id]) }}">View payments</a>
                    @if (($latestReceipt ?? null))
                        <div class="mt-3 border-t border-border pt-3">
                            @if ($latestReceipt->isVoided())
                                <p class="text-xs text-muted">Receipt {{ $latestReceipt->receipt_number }} · voided</p>
                                <a class="mt-1 inline-block text-sm text-accent hover:underline" href="{{ route('payments.index', ['order' => $order->id]) }}">View payments</a>
                            @else
                                <p class="text-xs text-muted">Receipt {{ $latestReceipt->receipt_number }}</p>
                                <div class="mt-2 flex flex-wrap gap-2">
                                    <a class="btn btn-secondary" href="{{ route('orders.receipts.show', $order) }}">View</a>
                                    <a class="btn btn-secondary" href="{{ route('orders.receipts.show', $order) }}" target="_blank" rel="noopener">Print</a>
                                    <a class="btn btn-secondary" href="{{ route('orders.receipts.pdf', $order) }}">Download PDF</a>
                                </div>
                                @if ($whatsappUrl)
                                    <a class="btn btn-secondary mt-2 w-full" href="{{ $receiptWhatsAppUrl ?? $whatsappUrl }}" target="_blank" rel="noopener">Receipt ready — send on WhatsApp</a>
                                @endif
                            @endif
                        </div>
                    @endif
                </section>
            @endcan

            @if (($hasGrowth ?? false) && auth()->user()?->isShopOwner())
                <section class="rounded-xl border border-border bg-card p-4" aria-label="Quotation and invoice">
                    <h2 class="font-semibold">Quotation &amp; invoice</h2>
                    <div class="mt-3 flex flex-col gap-2">
                        <a class="btn btn-secondary w-full" href="{{ route('quotations.create', ['print_order_id' => $order->id]) }}">New quotation</a>
                        <a class="btn btn-secondary w-full" href="{{ route('invoices.create', ['print_order_id' => $order->id]) }}">Create invoice</a>
                    </div>
                </section>
            @endif

            @if ($showFiles ?? true)
                <section class="rounded-xl border border-border bg-card p-4">
                    <h2 class="font-semibold">Files · {{ $order->files->count() }}</h2>
                    <p class="mt-1 text-sm text-secondary">Open the Files tab for downloads and uploads.</p>
                    <button type="button" class="btn btn-secondary mt-3 w-full" data-open-tab="files">Open Files</button>
                </section>
            @endif
        </aside>
    </div>
@endsection

@push('scripts')
<script>
(() => {
    const root = document.querySelector('[data-order-tabs]');
    if (!root) return;
    const tabs = [...root.querySelectorAll('[data-tab]')];
    const panels = [...document.querySelectorAll('[data-panel]')];
    const activate = (id, updateHash = true) => {
        tabs.forEach((tab) => {
            const active = tab.dataset.tab === id;
            tab.setAttribute('aria-selected', active ? 'true' : 'false');
            tab.dataset.active = active ? 'true' : 'false';
            tab.tabIndex = active ? 0 : -1;
        });
        panels.forEach((panel) => {
            const active = panel.dataset.panel === id;
            panel.classList.toggle('hidden', !active);
            panel.hidden = !active;
        });
        if (updateHash) history.replaceState(null, '', '#'+id);
    };
    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => activate(tab.dataset.tab));
        tab.addEventListener('keydown', (event) => {
            const next = event.key === 'ArrowRight' ? tabs[(index + 1) % tabs.length]
                : event.key === 'ArrowLeft' ? tabs[(index - 1 + tabs.length) % tabs.length]
                    : event.key === 'Home' ? tabs[0] : event.key === 'End' ? tabs[tabs.length - 1] : null;
            if (next) { event.preventDefault(); next.focus(); activate(next.dataset.tab); }
        });
    });
    document.querySelectorAll('[data-open-tab]').forEach((button) => button.addEventListener('click', () => activate(button.dataset.openTab)));
    document.querySelectorAll('[data-copy-text]').forEach((button) => button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(button.dataset.copyText);
            const original = button.textContent;
            button.textContent = 'Copied';
            setTimeout(() => { button.textContent = original; }, 1500);
        } catch (e) { /* clipboard unavailable */ }
    }));
    const initial = (location.hash || '#specifications').slice(1);
    activate(tabs.some((tab) => tab.dataset.tab === initial) ? initial : tabs[0]?.dataset.tab, false);
})();
</script>
@include('partials.live-refresh', ['url' => route('orders.version', $order)])
@endpush
