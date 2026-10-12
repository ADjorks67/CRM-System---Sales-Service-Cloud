@props([
    'variant' => 'primary',
    'type' => 'button',
    'href' => null,
])

@php
    $variant = match ($variant) {
        'violet', 'success' => 'secondary',
        default => $variant,
    };
@endphp

<x-button :variant="$variant" :type="$type" :href="$href" {{ $attributes }}>
    {{ $slot }}
</x-button>
