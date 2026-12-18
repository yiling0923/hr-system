@props(['href' => null, 'icon' => null, 'tone' => null])
@php
    $text = mb_strtolower(strip_tags((string) ($label ?? '')));
    $map = [
        ['not checked', 'clock', 'red'], ['late', 'clock', 'amber'], ['checked in', 'clock', 'green'], ['attendance', 'clock', 'green'], ['present', 'check', 'green'],
        ['short', 'alert', 'amber'], ['unpaid', 'calendar', 'red'], ['birthday', 'heart', 'vio'], ['on leave', 'calendar', 'sky'], ['leave', 'calendar', 'blue'],
        ['waiting', 'inbox', 'amber'], ['claim', 'receipt', 'blue'], ['probation', 'clock', 'amber'], ['headcount', 'users', 'blue'], ['people', 'users', 'blue'],
        ['gross', 'wallet', 'green'], ['net pay', 'wallet', 'green'], ['employer', 'wallet', 'vio'], ['open', 'briefcase', 'blue'], ['candidate', 'users', 'blue'], ['interview', 'calendar', 'sky'], ['offer', 'check', 'green'], ['intern', 'users', 'vio'],
    ];
    foreach ($map as [$k, $i, $t]) { if (str_contains($text, $k)) { $icon ??= $i; $tone ??= $t; break; } }
    $icon ??= 'check';
    $tone ??= 'blue';
@endphp
@php $val = trim(strip_tags((string) $slot)); $long = mb_strlen($val) > 7; @endphp
@if ($href)<a class="card kt" href="{{ $href }}">@else<div class="card kt">@endif
    <div class="kt-top"><span class="kt-l">{{ $label ?? '' }}</span><span class="ov-ic t-{{ $tone }}"><x-ic :name="$icon" /></span></div>
    <b class="kt-v{{ $long ? ' kt-long' : '' }}">{{ $slot }}</b>
    <span class="kt-s">@isset($sub){{ $sub }}@else&nbsp;@endisset</span>
@if ($href)</a>@else</div>@endif
