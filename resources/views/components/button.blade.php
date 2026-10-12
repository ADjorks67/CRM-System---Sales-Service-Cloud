@props([
    'variant' => 'primary',
    'type' => 'button',
    'href' => null,
    'loading' => false,
    'icon' => false,
])

@php
    $variantClass = match ($variant) {
        'secondary' => 'btn-secondary',
        'ghost' => 'btn-ghost',
        'danger' => 'btn-danger',
        'icon' => 'btn-icon',
        default => 'btn-primary',
    };

    $classes = trim('btn '.$variantClass.($icon ? ' btn-icon' : '').($loading ? ' is-loading' : ''));
    $disabled = $attributes->has('disabled') || $attributes->get('aria-disabled') === 'true' || $attributes->get('aria-disabled') === true;
    $title = $attributes->get('title');

    if ($disabled && ($title === null || $title === '')) {
        $attributes = $attributes->merge(['title' => 'This action is unavailable']);
    }
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        {{ $slot }}
    </a>
@else
    <button
        type="{{ $type }}"
        @if ($disabled) aria-disabled="true" @endif
        {{ $attributes->merge(['class' => $classes]) }}
    >
        {{ $slot }}
    </button>
@endif
