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
@if ($href)<a class="card ov-tile" href="{{ $href }}">@else<div class="card ov-tile">@endif
    <span class="ov-ic t-{{ $tone }}"><x-ic :name="$icon" /></span>
    <div><b>{{ $slot }}</b><span class="small muted">{{ $label ?? '' }}</span>@isset($sub)<span class="small muted" style="opacity:.8">{{ $sub }}</span>@endisset</div>
@if ($href)</a>@else</div>@endif
