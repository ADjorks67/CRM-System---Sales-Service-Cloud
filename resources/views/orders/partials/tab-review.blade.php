@php
    use App\Enums\PrintOrderStatus;
    use App\Enums\RoleSlug;
    use App\Support\RelataDate;

    $trackingUrl = $order->tracking_token
        ? route('public.orders.track', ['shop' => $shopSlug ?? 'shop', 'token' => $order->tracking_token])
        : null;
    $isClosed = in_array($order->status, [PrintOrderStatus::Completed, PrintOrderStatus::Cancelled], true);
    $reviewedAt = $order->customer_view_reviewed_at;
    $reviewedBy = $order->customerViewReviewedBy;
    $showProofs = ($needsProofs ?? false) && ! auth()->user()?->hasRole(RoleSlug::Cashier);
    $canMessageTracking = auth()->user()->can('sendCustomerView', $order) && $trackingUrl !== null;

    $whatsAppOptions = [];
    if ($canMessageTracking) {
        $whatsAppOptions[] = ['key' => 'tracking', 'label' => 'Order update & tracking link', 'url' => $whatsappUrl ?? $trackingUrl];
    }
    if (($proofWhatsAppUrl ?? null)) {
        $whatsAppOptions[] = ['key' => 'proof', 'label' => 'Proof ready for review', 'url' => $proofWhatsAppUrl];
    }
    if (($receiptWhatsAppUrl ?? null) && ($latestReceipt ?? null) && ! $latestReceipt->isVoided()
        && auth()->user()->can('managePayments', $order)) {
        $whatsAppOptions[] = ['key' => 'receipt', 'label' => 'Receipt ready', 'url' => $receiptWhatsAppUrl];
    }
@endphp

<div class="space-y-6">
    @can('reviewCustomerView', $order)
    <section class="rounded-xl border border-border bg-card p-5" aria-labelledby="customer-view-heading">
        <h2 id="customer-view-heading" class="text-lg font-semibold">What the customer sees</h2>
        <p class="mt-1 text-sm text-secondary">Check exactly what the customer sees on the tracking page before sharing the link.</p>

        @if ($isClosed)
            <p class="mt-4 text-sm text-secondary">This order is closed, so its customer view can no longer be sent.</p>
        @else
            <div class="mt-4 space-y-4">
                <div class="flex flex-wrap items-center gap-3">
                    @if ($customerViewIsCurrent)
                        <x-ui.status-badge status="confirmed" kind="payment">Customer view approved</x-ui.status-badge>
                    @else
                        <x-ui.status-badge status="pending" kind="payment">Needs review</x-ui.status-badge>
                    @endif
                    @if ($reviewedAt)
                        <p class="text-xs text-muted">
                            Last approved {{ RelataDate::friendly($reviewedAt) }}@if ($reviewedBy) by {{ $reviewedBy->name }}@endif
                            @unless ($customerViewIsCurrent) · details changed since then, review again @endunless
                        </p>
                    @endif
                </div>

                @if ($trackingUrl)
                    <p class="text-sm">
                        <a class="text-primary underline" href="{{ $trackingUrl }}" target="_blank" rel="noopener">Preview customer view</a>
                        <span class="text-muted">— this is what the customer will see.</span>
                    </p>
                @else
                    <p class="text-sm text-secondary">No tracking link exists for this order yet.</p>
                @endif

                <div class="flex flex-wrap items-center gap-3">
                    @can('reviewCustomerView', $order)
                        <form method="post" action="{{ route('orders.customer-view.approve', $order) }}">
                            @csrf
                            <button class="btn btn-secondary" type="submit">
                                {{ $customerViewIsCurrent ? 'Approve again' : 'Approve customer view' }}
                            </button>
                        </form>
                    @endcan
                </div>
                @unless ($customerViewIsCurrent)
                    <p class="text-xs text-muted">Approve the customer view to enable sending the tracking link.</p>
                @endunless
                @error('customer_view')<p class="form-error text-sm">{{ $message }}</p>@enderror
                @error('tracking_token')<p class="form-error text-sm">{{ $message }}</p>@enderror
            </div>
        @endif
    </section>
    @endcan

    @if ($showProofs)
        @include('orders.partials.tab-proofs')
    @endif

    @if ($whatsAppOptions !== [] || $trackingUrl)
        <section class="rounded-xl border border-border bg-card p-5" aria-labelledby="message-customer-heading">
            <h2 id="message-customer-heading" class="text-lg font-semibold">Message the customer</h2>
            <div class="mt-3 flex flex-wrap items-center gap-3">
                @if ($whatsAppOptions !== [])
                    <label class="form-label" for="wa-message">WhatsApp message</label>
                    <select id="wa-message" class="crm-input w-auto">
                        @foreach ($whatsAppOptions as $option)
                            <option value="{{ $option['key'] }}" data-url="{{ $option['url'] }}">{{ $option['label'] }}</option>
                        @endforeach
                    </select>
                    <a id="wa-open" class="btn btn-secondary" href="{{ $whatsAppOptions[0]['url'] }}" target="_blank" rel="noopener">Open WhatsApp</a>
                    @if ($canMessageTracking)
                        <button id="wa-send-view" class="btn btn-secondary" type="submit" form="customer-view-send" hidden>Send on WhatsApp</button>
                    @endif
                @endif
                @if ($trackingUrl)
                    <button class="btn btn-secondary" type="button" data-copy-text="{{ $trackingUrl }}">Copy tracking link</button>
                @endif
            </div>
            @if ($canMessageTracking)
                <form id="customer-view-send" method="post" action="{{ route('orders.customer-view.send', $order) }}">@csrf</form>
                <p class="mt-2 text-xs text-muted">“Order update &amp; tracking link” records the send in the order history before opening WhatsApp.</p>
            @endif
        </section>
    @endif
</div>

@if ($whatsAppOptions !== [])
<script>
(() => {
    const select = document.getElementById('wa-message');
    const open = document.getElementById('wa-open');
    const sendView = document.getElementById('wa-send-view');
    if (!select || !open) return;
    const apply = () => {
        const option = select.selectedOptions[0];
        const isTracking = option.value === 'tracking' && sendView !== null;
        open.hidden = isTracking;
        open.href = option.dataset.url || open.href;
        if (sendView) sendView.hidden = !isTracking;
    };
    select.addEventListener('change', apply);
    apply();
})();
</script>
@endif
