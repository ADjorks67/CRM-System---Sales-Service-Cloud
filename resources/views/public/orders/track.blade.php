@php
    use App\Enums\PrintOrderStatus;
    use App\Support\RelataDate;
    use App\Support\RelataLabels;
    $steps = [
        PrintOrderStatus::NewRequest->value => 'Received',
        PrintOrderStatus::UnderReview->value => 'In review',
        PrintOrderStatus::Confirmed->value => 'Confirmed',
        PrintOrderStatus::Production->value => 'In production',
        PrintOrderStatus::ReadyForCollection->value => 'Ready',
        PrintOrderStatus::Completed->value => 'Completed',
    ];
    $current = $order->status instanceof PrintOrderStatus ? $order->status->value : (string) $order->status;
    $stepKeys = array_keys($steps);
    $currentIndex = array_search($current, $stepKeys, true);
    if ($currentIndex === false) {
        $currentIndex = 0;
    }
    $usesPickup = $jobType?->uses_pickup ?? true;
    $usesQuantity = $jobType?->uses_quantity ?? true;
    $deliveryLabel = $jobType?->delivery_label;
    $statusLabel = fn (string $value): string => $jobType?->statusLabel($value)
        ?? (PrintOrderStatus::tryFrom($value)?->label() ?? $value);
@endphp
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Track {{ $order->reference }} · {{ $shop->name }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/css/welcome.css'])
</head>
<body class="welcome-page min-h-screen antialiased">
    <main class="mx-auto w-full max-w-6xl px-4 py-10">
        <p class="text-sm text-[var(--accent)]">{{ $shop->name }}</p>
        <h1 class="mt-2 text-2xl font-semibold">{{ $order->reference }}</h1>
        <p class="mt-2 text-sm text-[var(--text-secondary)]">Hello {{ $order->customer?->name }}. Here is the status of your order only.</p>
        @if ($order->customer_note)
            <p class="mt-4 rounded-lg border border-[var(--border)] bg-[var(--surface)] p-3 text-sm text-[var(--text-secondary)]">{{ $order->customer_note }}</p>
        @endif

        @if (session('success'))
            <p class="mt-4 rounded border border-[var(--border)] bg-[var(--surface)] px-3 py-2 text-sm text-[var(--accent)]" role="status">{{ session('success') }}</p>
        @endif

        <ol class="mt-8 flex flex-col gap-2 sm:flex-row sm:flex-wrap" aria-label="Order progress">
            @foreach ($steps as $value => $label)
                @php $idx = array_search($value, $stepKeys, true); @endphp
                <li @class([
                    'rounded-full border px-3 py-1 text-xs',
                    'border-[var(--accent)] bg-[var(--accent)]/15 text-[var(--accent)]' => $idx <= $currentIndex,
                    'border-[var(--border)] text-[var(--text-muted)]' => $idx > $currentIndex,
                ])>{{ $jobType?->statusLabel($value) ?? $label }}</li>
            @endforeach
        </ol>

        <div class="mt-8 grid gap-6 lg:grid-cols-[minmax(0,0.9fr)_minmax(0,1.1fr)]">
            <div class="min-w-0 space-y-6 lg:order-2">
                <dl class="payment-summary">
                    <div class="payment-summary__item">
                        <dt>Quoted price</dt>
                        <dd>{{ $order->quoted_amount !== null ? 'GH₵ '.number_format((float) $order->quoted_amount, 2) : 'TBC' }}</dd>
                    </div>
                    <div class="payment-summary__item">
                        <dt>Deposit required</dt>
                        <dd>{{ ($depositRequired ?? 0) > 0 ? 'GH₵ '.number_format($depositRequired, 2) : 'None' }}</dd>
                    </div>
                    <div class="payment-summary__item">
                        <dt>Amount paid</dt>
                        <dd>GH₵ {{ $order->amountPaidFormatted() }}</dd>
                    </div>
                    <div class="payment-summary__item">
                        <dt>Balance due</dt>
                        <dd>GH₵ {{ $order->balanceDue() }}</dd>
                    </div>
                </dl>
                <p class="text-xs text-[var(--text-muted)]">Payment: {{ ucfirst($order->payment_status) }}</p>

                @if ($paidInFull)
                    <section class="form-section text-sm">
                        <header class="form-section__header">
                            <h2>Payment completed</h2>
                            <p>Payment completed. No further payment is required.</p>
                        </header>
                        @if (($latestReceipt ?? null) && ! $latestReceipt->isVoided())
                            <div class="flex flex-wrap gap-2">
                                <a class="btn btn-primary" href="{{ route('public.orders.receipts.show', ['shop' => $shop->slug, 'token' => $order->tracking_token]) }}">View receipt</a>
                                <a class="btn btn-secondary" href="{{ route('public.orders.receipts.show', ['shop' => $shop->slug, 'token' => $order->tracking_token]) }}">Print</a>
                                <a class="btn btn-secondary" href="{{ route('public.orders.receipts.pdf', ['shop' => $shop->slug, 'token' => $order->tracking_token]) }}">Download PDF</a>
                            </div>
                        @endif
                    </section>
                @else
                    @if ((float) $order->amount_paid > 0)
                        <section class="form-section text-sm">
                            <header class="form-section__header">
                                <h2>Payment received</h2>
                                <p>
                                    GH₵ {{ $order->amountPaidFormatted() }} of GH₵ {{ number_format((float) ($order->quoted_amount ?? 0), 2) }} received —
                                    <strong>Partially paid</strong>, balance GH₵ {{ $order->balanceDue() }}.
                                </p>
                            </header>
                            <ul class="space-y-2">
                                @foreach (($receiptPayments ?? collect()) as $received)
                                    <li class="flex items-center justify-between gap-3 text-sm">
                                        <span>{{ $received->paid_at?->format('j M Y') }} · {{ $received->method?->label() ?? 'Payment' }}@if ($received->reference) · {{ $received->reference }}@endif</span>
                                        <span class="font-medium tabular-nums">GH₵ {{ number_format((float) $received->amount, 2) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                @endif

                @php
                    $pay = $shop->settings ?? [];
                    $methods = $pay['payment_methods'] ?? ['cash' => true, 'mobile_money' => true];
                    if (! ($hasGrowth ?? false)) {
                        // Starter shops only offer cash and Mobile Money.
                        $methods['bank_transfer'] = false;
                        $methods['paystack_link'] = false;
                    }
                    $showPay = ($methods['mobile_money'] ?? false) && ! empty($pay['momo_number'])
                        || ($methods['bank_transfer'] ?? false) && ! empty($pay['bank_details'])
                        || ($methods['paystack_link'] ?? false) && ! empty($pay['paystack_payment_link'])
                        || ($methods['cash'] ?? false);
                @endphp
                @if (! $paidInFull && $showPay)
                    <section class="form-section text-sm">
                        <header class="form-section__header">
                            <h2>How to pay</h2>
                            <p>Pay the shop directly. Relata does not take or hold your money.</p>
                        </header>
                        @if (($methods['mobile_money'] ?? false) && ! empty($pay['momo_number']))
                            <p class="text-[var(--text-secondary)]">
                                {{ $pay['momo_network'] ?? 'Mobile money' }}:
                                <strong id="momo-number">{{ $pay['momo_number'] }}</strong>
                                @if (! empty($pay['momo_account_name']))
                                    ({{ $pay['momo_account_name'] }})
                                @endif
                            </p>
                            <button type="button" class="btn mt-3" id="copy-momo">Copy MoMo number</button>
                        @endif
                        @if (($methods['bank_transfer'] ?? false) && ! empty($pay['bank_details']))
                            <div class="mt-4 whitespace-pre-line text-[var(--text-secondary)]">{{ $pay['bank_details'] }}</div>
                        @endif
                        @if (($methods['paystack_link'] ?? false) && ! empty($pay['paystack_payment_link']))
                            <p class="mt-4">
                                <a class="btn btn-primary" href="{{ $pay['paystack_payment_link'] }}" target="_blank" rel="noopener noreferrer">
                                    {{ $pay['paystack_payment_label'] ?? 'Pay online' }}
                                </a>
                            </p>
                            <p class="mt-2 text-xs text-[var(--text-muted)]">Opens the shop’s own payment page. Relata does not process this payment.</p>
                        @endif
                        @if ($methods['cash'] ?? false)
                            <p class="mt-4 text-[var(--text-secondary)]">Cash is accepted at pickup.</p>
                        @endif
                        @if ($order->quoted_amount !== null)
                            <p class="mt-2 text-[var(--text-secondary)]">Exact amount due: <strong>GH₵ {{ $order->balanceDue() }}</strong>. Use order code <strong>{{ $order->reference }}</strong> as the reference when you can.</p>
                        @endif
                    </section>
                @endif

                @if (! $paidInFull)
                <section class="form-section">
                    <header class="form-section__header">
                        <h2>I have paid</h2>
                        <p>Tell the shop you sent money. They confirm before it counts toward your balance.</p>
                    </header>
                    <form method="post" action="{{ route('public.orders.payments.claim', ['shop' => $shop->slug, 'token' => $order->tracking_token]) }}" class="space-y-3" id="claim-payment-form">
                        @csrf
                        <div>
                            <label class="form-label" for="claim_amount">Amount (GH₵) <span class="req">*</span></label>
                            <input id="claim_amount" type="number" step="0.01" min="0.01" name="amount" required value="{{ old('amount', $order->balanceDue() > 0 ? $order->balanceDue() : '') }}" class="crm-input" placeholder="Amount (GH₵)">
                            @error('amount')<p class="form-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="form-label" for="claim_method">Method <span class="req">*</span></label>
                            <select id="claim_method" name="method" required class="crm-input">
                                <option value="mobile_money" @selected(old('method', 'mobile_money') === 'mobile_money')>Mobile money</option>
                                <option value="cash" @selected(old('method') === 'cash')>Cash</option>
                                @if ($hasGrowth ?? false)
                                    <option value="bank_transfer" @selected(old('method') === 'bank_transfer')>Bank transfer</option>
                                    <option value="other" @selected(old('method') === 'other')>Other</option>
                                @endif
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="claim_reference">Reference <span class="opt">(optional)</span></label>
                            <input id="claim_reference" name="reference" value="{{ old('reference') }}" class="crm-input" placeholder="MoMo / bank reference">
                        </div>
                        <button class="btn btn-primary w-full" type="submit" id="claim-submit">Submit payment claim</button>
                    </form>
                </section>
                @endif
            </div>

            <div class="min-w-0 space-y-6">
                <dl class="space-y-4 rounded-[var(--radius-md)] border border-[var(--border)] bg-[var(--surface)] p-5 text-sm">
                    <div>
                        <dt class="text-[var(--text-muted)]">Status</dt>
                        <dd class="mt-1 font-medium">{{ $statusLabel($current) }}</dd>
                    </div>
                    <div>
                        <dt class="text-[var(--text-muted)]">Job</dt>
                        <dd class="mt-1">{{ $jobType?->name ?? RelataLabels::label('job_type', $order->job_type) }}@if ($usesQuantity) · qty {{ $order->quantity }}@endif</dd>
                    </div>
                    @if ($usesPickup && $order->fulfillment_preference)
                        <div>
                            <dt class="text-[var(--text-muted)]">Fulfillment</dt>
                            <dd class="mt-1">{{ $order->fulfillment_preference === 'delivery' ? 'Delivery requested' : 'Collect from shop' }}</dd>
                        </div>
                    @endif
                    @if ($usesPickup)
                        <div>
                            <dt class="text-[var(--text-muted)]">{{ $deliveryLabel ?? 'Requested pickup' }}</dt>
                            <dd class="mt-1">{{ $order->requested_deadline_at ? RelataDate::friendly($order->requested_deadline_at) : 'Not set' }}</dd>
                        </div>
                        <div>
                            <dt class="text-[var(--text-muted)]">{{ $deliveryLabel ? $deliveryLabel.' (confirmed)' : 'Confirmed pickup' }}</dt>
                            <dd class="mt-1">{{ $order->confirmed_deadline_at ? RelataDate::friendly($order->confirmed_deadline_at) : 'Waiting for the shop' }}</dd>
                        </div>
                        @if ($order->requested_deadline_at && $order->confirmed_deadline_at && ! $order->requested_deadline_at->equalTo($order->confirmed_deadline_at))
                            <div class="rounded-lg border border-[var(--border)] px-3 py-2" role="status">
                                Pickup moved to {{ RelataDate::friendly($order->confirmed_deadline_at) }}
                            </div>
                        @endif
                    @endif
                </dl>

                @if (! empty($specRows))
                    <dl class="space-y-4 rounded-[var(--radius-md)] border border-[var(--border)] bg-[var(--surface)] p-5 text-sm">
                        @foreach ($specRows as $label => $value)
                            <div>
                                <dt class="text-[var(--text-muted)]">{{ $label }}</dt>
                                <dd class="mt-1 whitespace-pre-line">{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @endif

                @if ($latestProof)
                    <section class="space-y-4">
                        <h2 class="text-sm font-semibold uppercase text-[var(--text-muted)]">Proof from {{ $shop->name }}</h2>
                        <div class="form-section text-sm">
                            <p class="font-medium">Proof v{{ $latestProof->version }}</p>
                            @if ($latestProof->note)
                                <p class="mt-1 whitespace-pre-line text-[var(--text-secondary)]">{{ $latestProof->note }}</p>
                            @endif
                            @if ($latestProof->preview_url)
                                <p class="mt-3">
                                    <a class="btn btn-primary" href="{{ $latestProof->preview_url }}" target="_blank" rel="noopener noreferrer">View preview</a>
                                </p>
                            @endif
                            @if ($latestProof->files->isNotEmpty())
                                <ul class="mt-3 space-y-3">
                                    @foreach ($latestProof->files as $file)
                                        @include('public.orders.partials.tracking-file', ['file' => $file, 'shop' => $shop, 'order' => $order])
                                    @endforeach
                                </ul>
                            @elseif (! in_array($latestProof->path, ['', 'pending', 'preview-only'], true))
                                <p class="mt-3">
                                    <a class="underline" href="{{ route('public.orders.proofs.file', ['shop' => $shop->slug, 'token' => $order->tracking_token, 'proof' => $latestProof]) }}">Download proof ({{ $latestProof->original_name }})</a>
                                </p>
                            @endif
                            @if ($latestProof->status === 'pending')
                                <form method="post" action="{{ route('public.orders.proofs.respond', ['shop' => $shop->slug, 'token' => $order->tracking_token, 'proof' => $latestProof]) }}" class="mt-3 space-y-2">
                                    @csrf
                                    <textarea name="comment" rows="2" placeholder="Optional comment" class="crm-input min-h-[4rem] py-2">{{ old('comment') }}</textarea>
                                    <div class="flex gap-2">
                                        <button class="btn btn-primary" type="submit" name="decision" value="approved">Approve</button>
                                        <button class="btn" type="submit" name="decision" value="changes_requested">Request changes</button>
                                    </div>
                                </form>
                            @else
                                <p class="mt-3 text-[var(--text-secondary)]">
                                    Your response: <strong>{{ $latestProof->status === 'approved' ? 'Approved' : 'Changes requested' }}</strong>
                                    @if ($latestProof->responded_at) · {{ $latestProof->responded_at->format('j M Y, H:i') }} @endif
                                </p>
                                @if ($latestProof->customer_comment)
                                    <p class="mt-1 text-[var(--text-secondary)]">“{{ $latestProof->customer_comment }}”</p>
                                @endif
                            @endif
                        </div>
                        @php $earlierProofs = $order->proofs->where('id', '!=', $latestProof->id)->sortByDesc('version'); @endphp
                        @if ($earlierProofs->isNotEmpty())
                            <p class="text-xs text-[var(--text-muted)]">
                                Earlier versions:
                                @foreach ($earlierProofs as $earlier)
                                    v{{ $earlier->version }} ({{ str_replace('_', ' ', $earlier->status) }}){{ $loop->last ? '' : ', ' }}
                                @endforeach
                            </p>
                        @endif
                    </section>
                @endif

                <section class="form-section space-y-5">
                    <div>
                        <h2 class="text-sm font-semibold uppercase text-[var(--text-muted)]">Your files</h2>
                        <ul class="mt-3 space-y-3">
                            @forelse ($customerFiles as $file)
                                @include('public.orders.partials.tracking-file', ['file' => $file, 'shop' => $shop, 'order' => $order])
                            @empty
                                <li class="text-sm text-[var(--text-secondary)]">No files uploaded yet.</li>
                            @endforelse
                        </ul>
                    </div>
                    <div>
                        <h2 class="text-sm font-semibold uppercase text-[var(--text-muted)]">From the shop</h2>
                        <ul class="mt-3 space-y-3">
                            @forelse ($sharedFiles as $file)
                                @include('public.orders.partials.tracking-file', ['file' => $file, 'shop' => $shop, 'order' => $order])
                            @empty
                                <li class="text-sm text-[var(--text-secondary)]">The shop has not shared any files.</li>
                            @endforelse
                        </ul>
                    </div>
                </section>
            </div>
        </div>
    </main>
    <script>
        document.getElementById('copy-momo')?.addEventListener('click', async function () {
            const value = document.getElementById('momo-number')?.textContent?.trim();
            if (!value) return;
            try {
                await navigator.clipboard.writeText(value);
                this.textContent = 'Copied';
            } catch (e) {
                this.textContent = 'Copy failed';
            }
        });
        document.getElementById('claim-payment-form')?.addEventListener('submit', function () {
            const btn = document.getElementById('claim-submit');
            if (btn) { btn.disabled = true; btn.textContent = 'Submitting…'; }
        });
    </script>
    @include('partials.live-refresh', ['url' => route('public.orders.version', ['shop' => $shop->slug, 'token' => $order->tracking_token])])
    @include('partials.legal-footer')
</body>
</html>
