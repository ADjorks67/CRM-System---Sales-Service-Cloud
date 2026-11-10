@php
    use App\Support\RelataDate;
@endphp

<section class="form-section">
    <header class="form-section__header">
        <h2>History</h2>
        <p>What happened on this order, in plain words.</p>
    </header>
    <ul class="space-y-2 text-sm">
        @forelse ($order->statusHistories as $history)
            @php
                $from = $history->from_status?->label() ?? null;
                $to = $history->to_status?->label() ?? (string) $history->to_status;
                $message = $history->note
                    ?: ($from && $from !== $to ? "Status changed from {$from} to {$to}" : "Status set to {$to}");
            @endphp
            <li class="border-t border-border py-2 first:border-0">
                <span class="text-muted">{{ RelataDate::friendly($history->created_at) }}:</span>
                {{ $message }}
            </li>
        @empty
            <li class="text-secondary">No history yet.</li>
        @endforelse
    </ul>
</section>
