@props([
    'type' => 'bar',
    'config' => null,
    'height' => '16rem',
])

@php
    // HEX flags escape <, >, &, ' and " as \uXXXX so the JSON is safe inside
    // the single-quoted data attribute below.
    $chartConfig = is_string($config) ? json_decode($config, true) : $config;
    $json = $chartConfig === null
        ? null
        : json_encode($chartConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
@endphp

<div {{ $attributes->class(['relative w-full']) }} style="height: {{ $height }}">
    <canvas
        data-crm-chart="{{ $type }}"
        @if ($json) data-crm-chart-config='{!! $json !!}' @endif
        role="img"
        aria-label="{{ $attributes->get('aria-label', 'Chart') }}"
    ></canvas>
</div>

@once
    @push('scripts')
        @vite('resources/js/charts.js')
    @endpush
@endonce
