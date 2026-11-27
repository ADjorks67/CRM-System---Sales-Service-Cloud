@php
    $activityByDate = $order->statusHistories->groupBy(fn ($event) => $event->created_at->toDateString());
@endphp

<section class="rounded-xl border border-border bg-card p-5">
    <h2 class="text-lg font-semibold">Activity</h2>
    <p class="mt-1 text-sm text-secondary">Order updates and staff notes, grouped by day.</p>
    <div class="mt-4 space-y-5">
        @forelse ($activityByDate as $date => $events)
            <section>
                <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-muted">{{ \Illuminate\Support\Carbon::parse($date)->format('l, j F Y') }}</h3>
                <ol class="space-y-3 border-l border-border pl-4">
                    @foreach ($events as $event)
                        @php
                            $from = $event->from_status?->label();
                            $to = $event->to_status?->label() ?? (string) $event->to_status;
                            $message = match ($event->note) {
                                'Manual order entry' => 'Order created',
                                default => $event->note ?: ($from && $from !== $to ? "Moved from {$from} to {$to}" : "Marked {$to}"),
                            };
                        @endphp
                        <li class="relative text-sm">
                            <span class="absolute -left-[1.31rem] top-1.5 size-2 rounded-full bg-accent" aria-hidden="true"></span>
                            <p class="font-medium whitespace-pre-line">{{ $message }}</p>
                            <p class="mt-1 text-xs text-muted">{{ $event->created_at->format('g:i A') }}@if ($event->changedBy) · {{ $event->changedBy->name }}@endif</p>
                        </li>
                    @endforeach
                </ol>
            </section>
        @empty
            <p class="text-sm text-secondary">No activity has been recorded yet.</p>
        @endforelse
    </div>
</section>
