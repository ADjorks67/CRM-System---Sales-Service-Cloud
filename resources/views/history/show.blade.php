@extends('layouts.app')

@section('title', $customer->name.' history · '.config('app.name'))

@section('content')
    @php
        use App\Enums\PrintOrderStatus;
        use App\Support\RelataDate;
        use App\Support\RelataLabels;
    @endphp
    <div class="mx-auto max-w-5xl space-y-6">
        <header>
            <a href="{{ route('history.index') }}" class="text-sm text-secondary hover:text-primary">← Customer history</a>
            <div class="mt-2 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold">{{ $customer->name ?: 'Customer' }}</h1>
                    <p class="mt-1 text-sm text-secondary">{{ $customer->phone ?: 'No phone provided' }} · {{ $customer->email ?: 'No email provided' }}</p>
                </div>
                <a class="btn btn-secondary" href="{{ route('customers.show', $customer) }}">Customer profile</a>
            </div>
        </header>

        <p class="text-sm text-secondary">{{ $orders->count() }} {{ \Illuminate\Support\Str::plural('completed order', $orders->count()) }}</p>

        @foreach ($orders as $order)
            @php
                $completedEvent = $order->statusHistories->first(
                    fn ($history) => $history->to_status === PrintOrderStatus::Completed
                );
            @endphp
            <article class="space-y-5 rounded-xl border border-border bg-surface p-4 sm:p-5">
                <header class="flex flex-wrap items-start justify-between gap-3 border-b border-border pb-4">
                    <div>
                        <a class="text-lg font-semibold text-primary hover:underline" href="{{ route('orders.show', $order) }}">{{ $order->reference ?: '#'.$order->id }}</a>
                        <p class="mt-1 text-sm text-secondary">{{ RelataLabels::label('job_type', $order->job_type) }} · {{ number_format((int) $order->quantity) }} copies</p>
                        <p class="mt-1 text-xs text-muted">
                            Received {{ RelataDate::friendly($order->created_at) }}
                            @if ($completedEvent) · Completed {{ RelataDate::friendly($completedEvent->created_at) }} @endif
                            @if ($order->branch) · {{ $order->branch->name }} @endif
                        </p>
                    </div>
                    @if ($order->assignedTo)
                        <p class="text-sm text-secondary">Assigned to {{ $order->assignedTo->name }}</p>
                    @endif
                </header>

                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs text-muted">Specifications</dt>
                        <dd class="mt-1">{{ collect($order->specifications ?? [])->map(fn ($value, $key) => is_scalar($value) ? RelataLabels::label($key, (string) $value) : null)->filter()->implode(' · ') ?: 'No specifications saved' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted">Instructions</dt>
                        <dd class="mt-1 whitespace-pre-line">{{ $order->instructions ?: 'No additional instructions' }}</dd>
                    </div>
                </dl>

                @if ($order->files->isNotEmpty())
                    <section>
                        <h2 class="text-sm font-semibold">Retained files</h2>
                        <ul class="mt-2 flex flex-wrap gap-2">
                            @foreach ($order->files as $file)
                                @can('downloadFiles', $order)
                                    <li><a class="text-sm text-accent underline underline-offset-2" href="{{ route('orders.files.download', [$order, $file]) }}">{{ $file->original_name }}</a></li>
                                @else
                                    <li class="text-sm text-secondary">{{ $file->original_name }}</li>
                                @endcan
                            @endforeach
                        </ul>
                    </section>
                @endif

                <section>
                    <h2 class="text-sm font-semibold">Production progress</h2>
                    <ol class="mt-2 space-y-2">
                        @forelse ($order->statusHistories as $history)
                            <li class="text-sm">
                                <span class="font-medium">{{ $history->to_status?->label() ?? (string) $history->to_status }}</span>
                                @if ($history->note) · {{ $history->note }} @endif
                                <span class="text-xs text-muted"> · {{ RelataDate::friendly($history->created_at) }}@if ($history->changedBy) · {{ $history->changedBy->name }} @endif</span>
                            </li>
                        @empty
                            <li class="text-sm text-secondary">No progress history was saved.</li>
                        @endforelse
                    </ol>
                </section>

                <section>
                    <h2 class="text-sm font-semibold">Payment history</h2>
                    <div class="mt-2 divide-y divide-border">
                        @forelse ($order->payments as $payment)
                            <div class="py-3 first:pt-0 last:pb-0">
                                <p class="text-sm font-medium">
                                    GH₵ {{ number_format((float) $payment->amount, 2) }} · {{ $payment->method?->label() }} · <x-ui.status-badge :status="$payment->recording_status" kind="payment">{{ $payment->recording_status?->label() }}</x-ui.status-badge>
                                </p>
                                <p class="mt-1 text-xs text-muted">
                                    {{ RelataDate::friendly($payment->paid_at) }}
                                    @if ($payment->reference) · Ref {{ $payment->reference }} @endif
                                    @if ($payment->recordedBy) · {{ $payment->recordedBy->name }} @endif
                                </p>
                                @foreach ($payment->histories as $history)
                                    <p class="mt-1 text-xs text-secondary">
                                        {{ $history->to_status }} · {{ RelataDate::friendly($history->created_at) }}
                                        @if ($history->changedBy) · {{ $history->changedBy->name }} @endif
                                        @if ($history->rejection_reason) · {{ $history->rejection_reason }} @endif
                                    </p>
                                @endforeach
                            </div>
                        @empty
                            <p class="py-3 text-sm text-secondary">No payments were recorded for this order.</p>
                        @endforelse
                    </div>
                </section>
            </article>
        @endforeach
    </div>
@endsection
