<x-mail::message>
# Subscription activated

Hi {{ $notifiable->name }},

Your Relata shop subscription is active.

- **Plan:** {{ $plan?->name }}
- **Amount:** {{ strtoupper($checkout->currency) }} {{ number_format((float) $checkout->amount, 2) }}
- **Reference:** {{ $checkout->reference }}
- **Status:** {{ $subscription->status }}
- **Period ends:** {{ $subscription->ends_at?->timezone('Africa/Accra')->format('j M Y') ?? '—' }}

<x-mail::button :url="route('billing.index')">
View billing
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
