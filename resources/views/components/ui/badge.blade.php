@props([
    'tone' => 'neutral',
])

@php
    $classes = match ($tone) {
        'success' => 'bg-success/12 text-success border-success/30',
        'warning' => 'bg-warning/15 text-warning border-warning/30',
        'danger', 'error' => 'bg-error/15 text-error border-error/30',
        'info', 'primary' => 'bg-secondary/12 text-secondary border-secondary/25',
        'violet', 'navy' => 'bg-sidebar text-sidebar-text border-border',
        default => 'bg-surface text-text-secondary border-border',
    };
@endphp

<span {{ $attributes->merge(['class' => "crm-badge {$classes}"]) }}>{{ $slot }}</span>
