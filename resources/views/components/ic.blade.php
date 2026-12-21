@props(['name', 'size' => 16])
@php
    static $paths = null;
    $paths ??= json_decode(file_get_contents(resource_path('data/icons.json')), true);
@endphp
<svg data-ic="{{ $name }}" width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" {{ $attributes }}>{!! $paths[$name] ?? '' !!}</svg>
