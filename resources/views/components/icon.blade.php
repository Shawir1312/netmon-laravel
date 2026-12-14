@props(['name', 'size' => 16])
@php
  static $cache = [];
  $cache[$name] ??= (function ($n) {
      $f = resource_path("icons/$n.svg");
      if (! is_file($f)) return '';
      preg_match('#<svg[^>]*>(.*)</svg>#s', file_get_contents($f), $m);
      return trim($m[1] ?? '');
  })($name);
@endphp
<svg {{ $attributes->merge(['class' => 'ic']) }} xmlns="http://www.w3.org/2000/svg" width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">{!! $cache[$name] !!}</svg>
