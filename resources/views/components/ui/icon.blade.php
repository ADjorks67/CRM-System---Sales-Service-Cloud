@props([
    'name',
    'size' => 20,
])

<x-icon :name="$name" :size="$size" {{ $attributes }} />
