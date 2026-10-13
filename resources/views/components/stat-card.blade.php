@props([
    'label',
    'value' => 0,
    'caption' => null,
    'href' => null,
    'icon' => 'home',
    'format' => 'number',
    'trend' => null,
    'trendLabel' => null,
    'hint' => null,
    'hintHref' => null,
    'loading' => false,
])

@php
    $numeric = is_numeric($value) ? (float) $value : 0.0;
    $isZero = abs($numeric) < 0.00001;

    if ($loading) {
        $display = '';
    } elseif ($isZero) {
        $display = '0';
    } elseif ($format === 'currency') {
        $display = \Illuminate\Support\Number::currency($numeric, 'USD');
    } else {
        $display = \Illuminate\Support\Number::format($numeric);
    }

    $trendKey = in_array($trend, ['up', 'down', 'neutral'], true) ? $trend : null;
@endphp

@if ($loading)
    <div {{ $attributes->merge(['class' => 'stat-card stat-card-loading']) }} aria-busy="true" aria-label="Loading {{ $label }}">
        <span class="skeleton skeleton-line"></span>
        <span class="skeleton skeleton-value"></span>
        <span class="skeleton skeleton-line skeleton-line-short"></span>
    </div>
@else
    <article {{ $attributes->merge(['class' => 'stat-card']) }}>
        @if ($href)
            <a class="stat-card-stretch" href="{{ $href }}">
                <span class="sr-only">{{ $label }}</span>
            </a>
        @endif
        <div class="stat-card-top">
            <p class="stat-card-label">{{ $label }}</p>
            <span class="stat-card-tile" aria-hidden="true">
                <x-icon :name="$icon" :size="22" />
            </span>
        </div>
        <p class="stat-card-value">{{ $display }}</p>
        <div class="stat-card-bottom">
            @if ($caption)
                <p class="stat-card-caption">{{ $caption }}</p>
            @endif
            @if ($isZero && $hint && $hintHref)
                <a class="stat-card-hint" href="{{ $hintHref }}">{{ $hint }}</a>
            @endif
            @if ($trendKey && $trendLabel)
                <span class="stat-chip stat-chip-{{ $trendKey }}">{{ $trendLabel }}</span>
            @endif
        </div>
    </article>
@endif
