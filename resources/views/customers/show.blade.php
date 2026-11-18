@extends('layouts.app')

@section('title', $customer->name.' — '.config('app.name'))

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold">{{ $customer->name }}</h1>
            <p class="text-sm text-secondary">{{ $customer->phone }} @if($customer->email)· {{ $customer->email }}@endif</p>
        </div>
        <form method="post" action="{{ route('customers.order-again', $customer) }}">@csrf<button class="btn btn-primary" type="submit">Order again</button></form>
    </div>

    @php
        $wa = app(\App\Services\Messaging\WhatsAppLinkBuilder::class);
        $latest = $customer->printOrders->first();
        $shopPhone = auth()->user()->company?->phone ?? auth()->user()->company?->settings['momo_number'] ?? '';
    @endphp
    @if ($latest && $shopPhone)
        <p class="mb-4"><a class="btn" href="{{ $wa->forOrder($latest, $shopPhone) }}" target="_blank" rel="noopener">Prepared WhatsApp message</a></p>
    @endif

    <section class="mb-8 rounded-xl border border-border bg-card p-5">
        <h2 class="mb-2 text-sm font-semibold uppercase text-muted">Follow-up reminders</h2>
        <p class="mb-4 text-sm text-secondary">Due reminders also show on Today.</p>

        <ul class="mb-4 divide-y divide-border">
            @forelse ($reminders as $reminder)
                <li class="flex flex-wrap items-start justify-between gap-3 py-3 text-sm">
                    <div>
                        <p class="font-medium text-primary">{{ $reminder->message }}</p>
                        <p class="text-secondary">
                            Due {{ $reminder->due_at ? \App\Support\RelataDate::friendly($reminder->due_at) : 'whenever ready' }}
                        </p>
                    </div>
                    <form method="post" action="{{ route('customers.reminders.complete', $reminder) }}">
                        @csrf
                        <button class="btn btn-secondary" type="submit">Mark done</button>
                    </form>
                </li>
            @empty
                <li class="py-2 text-sm text-secondary">No open reminders.</li>
            @endforelse
        </ul>

        <form method="post" action="{{ route('customers.reminders.store', $customer) }}" class="grid gap-3 sm:grid-cols-2">
            @csrf
            <div class="sm:col-span-2">
                <label class="form-label" for="reminder_message">Reminder</label>
                <input id="reminder_message" name="message" required maxlength="500" class="crm-input" placeholder="Call about balance, ask for artwork…">
            </div>
            <div>
                <label class="form-label" for="reminder_due_at">Due</label>
                <input id="reminder_due_at" type="datetime-local" name="due_at" class="crm-input" value="{{ now('Africa/Accra')->addDay()->format('Y-m-d\TH:i') }}">
            </div>
            <div class="flex items-end">
                <button class="btn btn-secondary" type="submit">Add reminder</button>
            </div>
        </form>
    </section>

    <h2 class="mb-2 text-sm font-semibold uppercase text-muted">Order history</h2>
    <ul class="mb-8 rounded border border-border bg-surface divide-y divide-border">
        @forelse ($customer->printOrders as $order)
            <li class="flex justify-between px-4 py-3 text-sm">
                <a class="text-accent underline" href="{{ route('orders.show', $order) }}">{{ $order->reference }}</a>
                <span>{{ $order->status?->label() }}</span>
            </li>
        @empty
            <li class="px-4 py-3 text-sm text-secondary">No orders yet.</li>
        @endforelse
    </ul>

    @if (($mergeCandidates ?? collect())->isNotEmpty())
        <section class="rounded-xl border border-border bg-card p-5">
            <h2 class="mb-2 text-sm font-semibold uppercase text-muted">Merge duplicate</h2>
            <p class="mb-4 text-sm text-secondary">
                Move the other customer’s orders and reminders onto this profile, then delete the duplicate.
            </p>
            <form method="post" action="{{ route('customers.merge') }}" class="flex flex-wrap items-end gap-3" onsubmit="return confirm('Merge the selected customer into this profile? This cannot be undone.')">
                @csrf
                <input type="hidden" name="keep_id" value="{{ $customer->id }}">
                <div class="min-w-[16rem] flex-1">
                    <label class="form-label" for="merge_id">Customer to merge in</label>
                    <select id="merge_id" name="merge_id" required class="crm-input">
                        <option value="">Select…</option>
                        @foreach ($mergeCandidates as $candidate)
                            <option value="{{ $candidate->id }}">{{ $candidate->name }} · {{ $candidate->phone }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="btn btn-secondary" type="submit">Merge into this customer</button>
            </form>
        </section>
    @endif
@endsection
