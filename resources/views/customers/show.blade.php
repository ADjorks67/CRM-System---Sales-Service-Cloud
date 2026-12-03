@extends('layouts.app')

@section('title', $customer->name.' · '.config('app.name'))

@section('content')
    @php
        $latest = $openOrders->first() ?? $completedOrders->first();
        $shopPhone = auth()->user()->company?->phone ?? auth()->user()->company?->settings['momo_number'] ?? '';
    @endphp
    <div class="mx-auto max-w-6xl space-y-5">
        <header class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <a href="{{ route('customers.index') }}" class="text-sm text-secondary underline">← Customers</a>
                <h1 class="mt-2 text-2xl font-semibold">{{ $customer->name }}</h1>
                <p class="mt-1 text-sm text-secondary">{{ $customer->phone ?: 'No phone' }} @if ($customer->email) · {{ $customer->email }} @endif</p>
                @if ($customer->notes)<p class="mt-3 max-w-2xl whitespace-pre-line text-sm text-secondary">{{ $customer->notes }}</p>@endif
            </div>
            <div class="flex flex-wrap gap-2">
                @if ($latest && $shopPhone)
                    <a class="btn btn-secondary" href="{{ app(\App\Services\Messaging\WhatsAppLinkBuilder::class)->forOrder($latest, $shopPhone) }}" target="_blank" rel="noopener">Prepared WhatsApp message</a>
                @endif
                <form method="post" action="{{ route('customers.order-again', $customer) }}">@csrf<button class="btn btn-primary" type="submit">Order again</button></form>
            </div>
        </header>

        <dl class="grid gap-3 sm:grid-cols-3">
            <div class="rounded-xl border border-border bg-card p-4"><dt class="text-xs text-muted">Open orders</dt><dd class="mt-1 text-xl font-semibold">{{ $openOrders->count() }}</dd></div>
            <div class="rounded-xl border border-border bg-card p-4"><dt class="text-xs text-muted">Total spent</dt><dd class="mt-1 text-xl font-semibold">{{ \App\Support\RelataLabels::money($totalSpent) }}</dd></div>
            <div class="rounded-xl border border-border bg-card p-4"><dt class="text-xs text-muted">Balance owed</dt><dd class="mt-1 text-xl font-semibold">{{ \App\Support\RelataLabels::money($balanceDue) }}</dd></div>
        </dl>

        <section class="rounded-xl border border-border bg-card p-5">
            <h2 class="mb-1 text-lg font-semibold">Open orders</h2><p class="mb-3 text-sm text-secondary">Jobs that are still in progress.</p>
            <div class="overflow-x-auto"><table class="crm-table-cards min-w-full text-sm">
                <thead class="text-left text-muted"><tr><th class="py-2 pr-4">Reference</th><th class="py-2 pr-4">Job</th><th class="py-2 pr-4">Status</th><th class="py-2 pr-4">Deadline</th><th class="py-2">Balance</th></tr></thead>
                <tbody>
                    @forelse ($openOrders as $order)
                        <tr class="border-t border-border"><td class="py-3 pr-4" data-label="Reference"><a class="underline" href="{{ route('orders.show', $order) }}">{{ $order->reference ?: '#'.$order->id }}</a></td><td class="py-3 pr-4" data-label="Job">{{ \App\Support\RelataLabels::label('job_type', $order->job_type) }}</td><td class="py-3 pr-4" data-label="Status"><x-ui.status-badge :status="$order->status" /></td><td class="py-3 pr-4" data-label="Deadline">{{ \App\Support\RelataDate::friendly($order->confirmed_deadline_at ?? $order->requested_deadline_at) }}</td><td class="py-3" data-label="Balance">GH₵ {{ $order->balanceDue() }}</td></tr>
                    @empty
                        <tr><td class="py-3 text-secondary" colspan="5">No open orders.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>

        <section class="rounded-xl border border-border bg-card p-5">
            <h2 class="mb-1 text-lg font-semibold">Notes and reminders</h2><p class="mb-3 text-sm text-secondary">Keep customer context and follow-ups together.</p>
            <ul class="mb-4 divide-y divide-border">
                @forelse ($reminders as $reminder)
                    <li class="flex flex-wrap items-start justify-between gap-3 py-3 text-sm"><div><p class="font-medium">{{ $reminder->message }}</p><p class="text-secondary">Due {{ $reminder->due_at ? \App\Support\RelataDate::friendly($reminder->due_at) : 'whenever ready' }}</p></div><form method="post" action="{{ route('customers.reminders.complete', $reminder) }}">@csrf<button class="btn btn-secondary" type="submit">Mark done</button></form></li>
                @empty
                    <li class="py-2 text-sm text-secondary">No open reminders.</li>
                @endforelse
            </ul>
            <form method="post" action="{{ route('customers.reminders.store', $customer) }}" class="grid gap-3 sm:grid-cols-2">
                @csrf
                <div class="sm:col-span-2"><label class="form-label" for="reminder_message">Reminder</label><input id="reminder_message" name="message" required maxlength="500" class="crm-input" placeholder="Call about balance, ask for artwork…"></div>
                <div><label class="form-label" for="reminder_due_at">Due</label><input id="reminder_due_at" type="datetime-local" name="due_at" class="crm-input" value="{{ now('Africa/Accra')->addDay()->format('Y-m-d\TH:i') }}"></div>
                <div class="flex items-end"><button class="btn btn-secondary" type="submit">Add reminder</button></div>
            </form>
        </section>

        <section class="rounded-xl border border-border bg-card p-5">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3"><div><h2 class="text-lg font-semibold">Completed jobs</h2><p class="text-sm text-secondary">The five most recent finished jobs.</p></div><a class="text-sm underline" href="{{ route('history.index', ['customer_id' => $customer->id]) }}">View all in History</a></div>
            <ul class="divide-y divide-border">
                @forelse ($completedOrders as $order)
                    @php($completedEvent = $order->statusHistories->first(fn ($event) => $event->to_status === \App\Enums\PrintOrderStatus::Completed))
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm"><div><a class="font-medium underline" href="{{ route('history.order', $order) }}">{{ $order->reference ?: '#'.$order->id }}</a><p class="text-secondary">{{ \App\Support\RelataLabels::label('job_type', $order->job_type) }} · {{ \App\Support\RelataDate::friendly($completedEvent?->created_at) }}</p></div><span>{{ \App\Support\RelataLabels::money($order->quoted_amount !== null ? (float) $order->quoted_amount : null) }}</span></li>
                @empty
                    <li class="py-3 text-sm text-secondary">No completed jobs yet.</li>
                @endforelse
            </ul>
        </section>

        @if (($mergeCandidates ?? collect())->isNotEmpty())
            <section class="rounded-xl border border-border bg-card p-5"><h2 class="mb-2 text-sm font-semibold uppercase text-muted">Merge duplicate</h2><p class="mb-4 text-sm text-secondary">Move the other customer’s orders and reminders onto this profile, then delete the duplicate.</p>
                <form method="post" action="{{ route('customers.merge') }}" class="flex flex-wrap items-end gap-3" onsubmit="return confirm('Merge the selected customer into this profile? This cannot be undone.')">
                    @csrf<input type="hidden" name="keep_id" value="{{ $customer->id }}"><div class="min-w-[16rem] flex-1"><label class="form-label" for="merge_id">Customer to merge in</label><select id="merge_id" name="merge_id" required class="crm-input"><option value="">Select…</option>@foreach ($mergeCandidates as $candidate)<option value="{{ $candidate->id }}">{{ $candidate->name }} · {{ $candidate->phone }}</option>@endforeach</select></div><button class="btn btn-secondary" type="submit">Merge into this customer</button>
                </form>
            </section>
        @endif
    </div>
@endsection
