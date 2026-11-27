<div>
    <!-- Life is available only in the present moment. - Thich Nhat Hanh -->
</div>
@extends('layouts.app')

@section('title', ($order->reference ?: 'Completed job').' · History · '.config('app.name'))

@section('content')
    @php
        $completedEvent = $order->statusHistories->first(fn ($event) => $event->to_status === \App\Enums\PrintOrderStatus::Completed);
    @endphp
    <div class="mx-auto max-w-6xl space-y-5">
        <header class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <a href="{{ route('history.index') }}" class="text-sm text-secondary underline">← History</a>
                <h1 class="mt-2 text-2xl font-semibold">{{ $order->reference ?: '#'.$order->id }}</h1>
                <p class="mt-1 text-sm text-secondary">
                    <a class="underline" href="{{ route('customers.show', $order->customer) }}">{{ $order->customer?->name ?: 'Customer' }}</a>
                    · {{ \App\Support\RelataLabels::label('job_type', $order->job_type) }}
                    · Completed {{ $completedEvent ? \App\Support\RelataDate::friendly($completedEvent->created_at) : 'date unavailable' }}
                </p>
            </div>
            @if (auth()->user()?->isShopOwner() || auth()->user()?->hasRole(\App\Enums\RoleSlug::ShopAssistant))
                <form method="post" action="{{ route('history.reorder', $order) }}">
                    @csrf
                    <button class="btn btn-secondary" type="submit">Reorder</button>
                </form>
            @endif
        </header>

        <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <main class="space-y-5">
                <section class="rounded-xl border border-border bg-card p-5">
                    <h2 class="text-lg font-semibold">Job specifications</h2>
                    <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
                        <div><dt class="text-xs text-muted">Job type</dt><dd class="mt-1">{{ \App\Support\RelataLabels::label('job_type', $order->job_type) }}</dd></div>
                        <div><dt class="text-xs text-muted">Quantity</dt><dd class="mt-1">{{ number_format((int) $order->quantity) }}</dd></div>
                        @foreach (($order->specifications ?? []) as $key => $value)
                            @if (is_scalar($value) && filled((string) $value))
                                <div><dt class="text-xs text-muted">{{ \Illuminate\Support\Str::headline(str_replace('_other', '', $key)) }}</dt><dd class="mt-1">{{ \App\Support\RelataLabels::label((string) $key, (string) $value) }}</dd></div>
                            @endif
                        @endforeach
                        <div class="sm:col-span-2"><dt class="text-xs text-muted">Instructions</dt><dd class="mt-1 whitespace-pre-line">{{ $order->instructions ?: 'No additional instructions' }}</dd></div>
                    </dl>
                </section>

                <section class="rounded-xl border border-border bg-card p-5" aria-label="Files">
                    <h2 class="text-lg font-semibold">Artwork and files · {{ $order->files->count() }}</h2>
                    <ul class="mt-3 space-y-2">
                        @forelse ($order->files as $file)
                            <li class="flex flex-wrap items-center justify-between gap-2 border-t border-border pt-2 text-sm first:border-0 first:pt-0">
                                <span>{{ $file->original_name }} <span class="text-xs text-muted">({{ $file->source === 'customer' ? 'Customer upload' : 'Shop artwork' }})</span></span>
                                @can('downloadFiles', $order)
                                    <a class="underline" href="{{ route('orders.files.download', [$order, $file]) }}">Download</a>
                                @endcan
                            </li>
                        @empty
                            <li class="text-sm text-secondary">No files were retained for this job.</li>
                        @endforelse
                    </ul>
                </section>

                <section class="rounded-xl border border-border bg-card p-5">
                    <h2 class="text-lg font-semibold">Payments</h2>
                    <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-3">
                        <div><dt class="text-xs text-muted">Total</dt><dd class="mt-1">{{ \App\Support\RelataLabels::money($order->quoted_amount !== null ? (float) $order->quoted_amount : null) }}</dd></div>
                        <div><dt class="text-xs text-muted">Paid</dt><dd class="mt-1">GH₵ {{ $order->amountPaidFormatted() }}</dd></div>
                        <div><dt class="text-xs text-muted">Balance</dt><dd class="mt-1">GH₵ {{ $order->balanceDue() }}</dd></div>
                    </dl>
                    <div class="mt-4 divide-y divide-border">
                        @forelse ($order->payments as $payment)
                            <article class="py-3 text-sm first:pt-0">
                                <p class="font-medium">GH₵ {{ number_format((float) $payment->amount, 2) }} · {{ $payment->method?->label() }} · {{ $payment->recording_status?->label() }}</p>
                                <p class="mt-1 text-xs text-muted">{{ \App\Support\RelataDate::friendly($payment->paid_at) }}@if ($payment->reference) · Ref {{ $payment->reference }}@endif</p>
                                @foreach ($payment->histories as $paymentHistory)
                                    <p class="mt-1 text-xs text-secondary">{{ $paymentHistory->to_status }} · {{ \App\Support\RelataDate::friendly($paymentHistory->created_at) }}@if ($paymentHistory->rejection_reason) · {{ $paymentHistory->rejection_reason }}@endif</p>
                                @endforeach
                            </article>
                        @empty
                            <p class="py-3 text-sm text-secondary">No payments were recorded.</p>
                        @endforelse
                    </div>
                </section>

                <section class="rounded-xl border border-border bg-card p-5">
                    <h2 class="text-lg font-semibold">Timeline</h2>
                    <ol class="mt-3 space-y-3">
                        @forelse ($order->statusHistories as $event)
                            @php
                                $from = $event->from_status?->label();
                                $to = $event->to_status?->label() ?? (string) $event->to_status;
                                $wording = $event->note ?: ($from && $from !== $to ? "Moved from {$from} to {$to}" : "Marked {$to}");
                            @endphp
                            <li class="border-t border-border pt-3 first:border-0 first:pt-0">
                                <p class="text-sm font-medium">{{ $wording }}</p>
                                <p class="mt-1 text-xs text-muted">{{ \App\Support\RelataDate::friendly($event->created_at) }}@if ($event->changedBy) · {{ $event->changedBy->name }}@endif</p>
                            </li>
                        @empty
                            <li class="text-sm text-secondary">No timeline events were saved.</li>
                        @endforelse
                    </ol>
                </section>
            </main>

            <aside class="space-y-5">
                <section class="rounded-xl border border-border bg-card p-5">
                    <h2 class="font-semibold">Customer</h2>
                    <p class="mt-3 text-sm font-medium">{{ $order->customer?->name ?: 'Customer' }}</p>
                    <p class="mt-1 text-sm text-secondary">{{ $order->customer?->phone ?: 'No phone' }}</p>
                    <p class="text-sm text-secondary">{{ $order->customer?->email ?: 'No email' }}</p>
                    <a class="mt-3 inline-block text-sm underline" href="{{ route('customers.show', $order->customer) }}">Customer profile</a>
                </section>
                <section class="rounded-xl border border-border bg-card p-5">
                    <h2 class="font-semibold">Completion</h2>
                    <p class="mt-2 text-sm text-secondary">Completed on {{ $completedEvent ? \App\Support\RelataDate::friendly($completedEvent->created_at) : 'date unavailable' }}</p>
                    <p class="mt-2 text-sm text-secondary">This archive entry is read-only.</p>
                </section>
            </aside>
        </div>
    </div>
@endsection
