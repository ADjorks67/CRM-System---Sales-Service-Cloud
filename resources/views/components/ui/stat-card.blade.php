@props([
    'label',
    'value',
    'hint' => null,
    'tone' => 'primary',
    'icon' => null,
])

@php
    $accent = match ($tone) {
        'success' => 'bg-success/15 text-success border border-success/40',
        'warning' => 'bg-warning/15 text-warning border border-warning/40',
        'danger' => 'bg-error/15 text-error border border-error/40',
        default => 'bg-secondary/15 text-secondary border border-secondary/40',
    };

    $resolvedIcon = $icon ?? match ($tone) {
        'navy', 'violet' => 'chart-pie',
        'espresso', 'warning' => 'list-check',
        'info' => 'calendar-event',
        'success' => 'circle-check',
        default => 'currency-dollar',
    };
@endphp

<div {{ $attributes->merge(['class' => 'crm-card flex flex-col justify-between p-4 sm:p-5']) }}>
    <div class="flex items-start justify-between gap-3 pb-2">
        <p class="crm-stat-label">{{ $label }}</p>
        <span class="flex size-9 shrink-0 items-center justify-center rounded-lg {{ $accent }}" aria-hidden="true">
            @if ($slot->isNotEmpty())
                {{ $slot }}
            @else
                <x-ui.icon :name="$resolvedIcon" :size="20" />
            @endif
        </span>
    </div>
    <div>
        <p class="crm-stat-value tabular-metrics truncate font-headline text-3xl font-semibold tracking-tight">{{ $value }}</p>
        @if ($hint)
            <p class="crm-stat-hint mt-1 text-xs">{{ $hint }}</p>
        @endif
    </div>
</div>
