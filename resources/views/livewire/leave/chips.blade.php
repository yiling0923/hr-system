<div class="names">
    @foreach ($rows->take(8) as $r)<span class="chip"><x-avatar :employee="$r->employee" />{{ $r->employee->name }} <span class="muted small">{{ rtrim(rtrim(number_format($r->days, 1), '0'), '.') }}d</span></span>@endforeach
    @if ($rows->count() > 8)<span class="chip">+{{ $rows->count() - 8 }} more</span>@endif
</div>
