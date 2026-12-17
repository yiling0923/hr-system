@php
    $person = function ($e, $cls = 'pr') use ($me) {
        $tag = $me->canView($e) ? 'a' : 'span';
        $href = $me->canView($e) ? ' href="'.route('people.show', $e).'"' : '';
        return compact('tag', 'href');
    };
@endphp
<x-layouts.app title="Org Chart">
    <div class="top"><div><h1>Org Chart</h1><p class="sub">{{ $total }} people · {{ $depts->count() }} departments · click a person to open their profile</p></div></div>

    <div class="grid g6" style="margin-bottom:var(--gap)">
        @foreach ($tiles as $label => $n)<div class="card stat"><b>{{ $n }}</b><span>{{ $label }}</span></div>@endforeach
    </div>

    <div class="org-top">
        @foreach (array_filter([$ceo, ...$gms->all()]) as $e)
            @php $p = $person($e); @endphp
            <{{ $p['tag'] }}{!! $p['href'] !!} class="nd"><x-avatar :employee="$e" /><div><b>{{ $e->name }}</b><div class="small muted">{{ $e->roleLabel() }}</div></div></{{ $p['tag'] }}>
            <div class="vline"></div>
        @endforeach
    </div>

    <div class="orgs">
        @foreach ($depts as $row)
            <div class="card dept">
                <h3>{{ $row['dept']->name }}<span>{{ $row['count'] }} {{ $row['count'] === 1 ? 'person' : 'people' }}</span></h3>
                @if ($row['head'])
                    @php $e = $row['head']; $p = $person($e); @endphp
                    <{{ $p['tag'] }}{!! $p['href'] !!} class="pr"><x-avatar :employee="$e" class="sm" /><span>{{ $e->name }}</span><span class="lv">Head</span></{{ $p['tag'] }}>
                @else
                    <div class="small muted" style="padding:4px">No head — reports to GM</div>
                @endif
                @foreach ($row['teams'] as $team => $members)
                    <div class="tm">{{ $team }}</div>
                    @foreach ($members as $e)
                        @php $p = $person($e); @endphp
                        <{{ $p['tag'] }}{!! $p['href'] !!} class="pr"><x-avatar :employee="$e" class="sm" /><span>{{ $e->name }}</span>@if ($e->status->value !== 'Active')<span class="badge {{ $e->status->badge() }}">{{ $e->status->value === 'Promotion probation' ? 'Promo prob.' : $e->status->value }}</span>@endif<span class="lv">{{ $e->level->value }}</span></{{ $p['tag'] }}>
                    @endforeach
                @endforeach
            </div>
        @endforeach
    </div>
</x-layouts.app>
