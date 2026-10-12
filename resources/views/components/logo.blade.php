@props([
    'variant' => 'full',
    'theme' => 'light',
    'size' => 'md',
    'tagline' => false,
])

@php
    $sizes = [
        'sm' => ['mark' => 32, 'text' => 22],
        'md' => ['mark' => 56, 'text' => 36],
        'lg' => ['mark' => 120, 'text' => 84],
    ];
    $spec = $sizes[$size] ?? $sizes['md'];
    $mark = $spec['mark'];
    $text = $spec['text'];
    $dark = $theme === 'dark';
    $tile = $dark ? '#0176d3' : '#032d60';
    $stroke = '#ffffff';
    $left = '#ffffff';
    $right = $dark ? '#ffffff' : '#4aa8f0';
    $bottom = '#ffffff';
@endphp

<span
    role="img"
    aria-label="Relata"
    {{ $attributes->class([
        'relata-logo',
        'relata-logo--'.$size,
        'relata-logo--'.$theme,
    ]) }}
    style="--relata-mark: {{ $mark }}px; --relata-text: {{ $text }}px; --relata-gap: {{ 0.33 * $text }}px; --relata-tagline: {{ 0.214 * $text }}px;"
>
    <svg class="relata-logo__mark" viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
        <rect width="64" height="64" rx="16" fill="{{ $tile }}"/>
        <path d="M20 22 L44 22 L32 46 Z" fill="none" stroke="{{ $stroke }}" stroke-width="3" stroke-linejoin="round"/>
        <circle cx="20" cy="22" r="7" fill="{{ $left }}"/>
        <circle cx="44" cy="22" r="7" fill="{{ $right }}"/>
        <circle cx="32" cy="46" r="7" fill="{{ $bottom }}"/>
    </svg>
    @if ($variant === 'full')
        <span class="relata-logo__copy">
            <span class="relata-logo__word">Relata</span>
            @if ($tagline)
                <span class="relata-logo__tagline">Every relationship, in one place</span>
            @endif
        </span>
    @endif
</span>
