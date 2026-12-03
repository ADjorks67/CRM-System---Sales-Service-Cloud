{{ $shopName }} — daily summary for {{ $date }}

Orders received: {{ $stats['orders_received'] }}
Orders completed: {{ $stats['orders_completed'] }}
Payments confirmed: {{ $stats['payments_confirmed'] }}
Money collected: GH₵ {{ number_format($stats['money_collected'], 2) }}
Outstanding balances: GH₵ {{ number_format($stats['outstanding_balance'], 2) }}

@if (! empty($stats['branches']))
By branch:
@foreach ($stats['branches'] as $branch)
- {{ $branch['name'] }}: {{ $branch['orders_received'] }} orders received, GH₵ {{ number_format($branch['money_collected'], 2) }} collected
@endforeach
@endif

— Relata
