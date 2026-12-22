@php
    $fmt = fn ($v) => rtrim(rtrim(number_format($v ?? 0, 1), '0'), '.') ?: '0';
    $inbox = function ($i) {
        return $i;
    };
@endphp
<x-layouts.app title="Dashboard">
    <div class="top">
        <div>
            <h1>{{ $greeting }}</h1>
            <p class="sub">{{ now()->format('D j M y') }} · {{ $me->roleLabel() }} · {{ $me->department->name }}@if ($mgr) · {{ $waiting->whereNotIn('kind', ['Leave Notice', 'Exit'])->count() ? $waiting->whereNotIn('kind', ['Leave Notice', 'Exit'])->count().' need your decision' : 'nothing waiting for you' }}@if ($waiting->whereIn('kind', ['Leave Notice', 'Exit'])->count()) · {{ $waiting->whereIn('kind', ['Leave Notice', 'Exit'])->count() }} {{ $waiting->whereIn('kind', ['Leave Notice', 'Exit'])->count() === 1 ? 'notice' : 'notices' }}@endif @endif</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            @unless ($me->isSystem())<a class="btn" href="{{ route('leave', ['request' => 1]) }}"><x-ic name="plus" :size="15" />Apply Leave</a>@endunless
            @if ($me->canRecruit())<a class="btn pri" href="{{ route('candidates.create') }}"><x-ic name="userplus" :size="15" />Add Candidate</a>@endif
        </div>
    </div>

    @unless ($me->isSystem())<livewire:announcements.card />@endunless

    @if (! $mgr)
        <div style="display:grid;gap:var(--gap,14px);grid-template-columns:1fr">
            <div class="card">
                <h3>Today</h3>
                @php $st = (string) $mine['status']; $tone = str_contains($st, 'Late') || str_contains($st, 'Short') ? 'am' : (str_contains($st, 'Not') || str_contains($st, 'Absent') ? 'gr' : (str_contains($st, 'Leave') ? 'bl' : 'ok')); @endphp
                <div class="today-c {{ $tone }}">
                    <span class="today-b">{{ $st }}</span>
                    <span class="today-x"><small>In</small> <b>{{ $mine['record']?->check_in ? substr($mine['record']->check_in, 0, 5) : '—' }}</b></span>
                    <span class="today-x"><small>Out</small> <b>{{ $mine['record']?->check_out ? substr($mine['record']->check_out, 0, 5) : '—' }}</b></span>
                    <a class="btn sm {{ $tone === 'gr' ? 'pri' : '' }}" href="{{ route('attendance') }}" style="margin-left:auto"><x-ic name="clock" :size="14" />Attendance</a>
                </div>
                @if ($waiting->isNotEmpty())
                    <h3 style="margin-top:18px">For You</h3>
                    @include('partials.inbox-rows', ['rows' => $waiting->take(5)])
                @endif
            </div>
            <div class="card">
                <h3>My Leave Balance</h3>
                <div class="grid g3">
                    @foreach (['Annual' => 'annual', 'Sick' => 'sick', 'Other' => 'other'] as $t => $k)
                        <div class="card" style="padding:14px;box-shadow:none"><span class="small muted">{{ $t }}</span><b style="display:block;font-size:22px">{{ $fmt($mine[$k]) }}<span class="muted small"> / {{ $fmt(\App\Support\Leave::entitlement($me, $t)) }}</span></b></div>
                    @endforeach
                </div>
                @if ($mine['period'])
                    @php $tot = max(1, $me->period_start->diffInDays($me->period_end)); $used = min($tot, max(0, (int) $me->period_start->diffInDays(today()))); $left = (int) today()->diffInDays($me->period_end, false); @endphp
                    <div class="pcard" style="margin-top:14px">
                        <div style="display:flex;justify-content:space-between;align-items:baseline;margin-bottom:10px"><b>{{ $me->status->value === 'Intern' ? 'Internship' : ($me->status->value === 'Promotion probation' ? 'Promotion Probation' : 'Probation') }}</b><b>{{ $left < 0 ? 'Overdue '.(-$left).' days' : $left.' days left' }}</b></div>
                        <div class="bar2 {{ $left <= 14 ? 'rd' : ($left <= 30 ? 'am' : '') }}"><i style="width:{{ round($used / $tot * 100) }}%"></i></div>
                        <div class="small muted" style="margin-top:8px">{{ $me->period_start->format('j M y') }} → {{ $me->period_end->format('j M y') }}</div>
                    </div>
                @endif
            </div>
        </div>
        <div class="card" style="margin-top:16px">
            <h3>Upcoming Public Holidays</h3>
            @forelse ($mine['holidays'] as $h)
                @php $d = (int) today()->diffInDays($h->date, false); @endphp
                <div class="li"><div class="t"><b>{{ $h->name }}</b><small>{{ $h->date->format('D j M y') }}</small></div><span class="badge {{ $d <= 14 ? 'b-amber' : 'b-blue' }}">{{ $d === 0 ? 'Today' : 'In '.$d.' days' }}</span></div>
            @empty
                <div class="empty">None upcoming</div>
            @endforelse
        </div>
    @else
        <div class="grid g4" style="margin-bottom:16px">
            <x-tile><x-slot name="label">{{ $me->seesAll() ? 'Headcount' : 'Team Size' }}</x-slot> <x-slot name="sub">{{ $me->seesAll() ? $stats['interns'].' Interns · '.$stats['probation'].' On Probation' : 'In Your Department' }}</x-slot> {{ $stats['people'] }}</x-tile>
            <x-tile :href="$me->canRecruit() ? route('recruitment') : null"><x-slot name="label">Open Roles</x-slot> <x-slot name="sub">{{ $stats['rolesPending'] }} Awaiting Approval</x-slot> {{ $stats['roles'] }}</x-tile>
            <x-tile :href="route('probation')"><x-slot name="label">Probation Ending ≤ 14 Days</x-slot> <x-slot name="sub">Intern / Probation</x-slot> {{ $stats['endingSoon'] }}</x-tile>
            <x-tile><x-slot name="label">On Leave Today</x-slot> <x-slot name="sub">{{ $stats['away']->take(2)->map(fn ($r) => explode(' ', $r->employee->name)[0])->join(', ') ?: 'Everyone Is In' }}</x-slot> {{ $stats['away']->count() }}</x-tile>
        </div>
        <div class="card" style="margin-bottom:var(--gap,14px)">
                <h3>Today</h3>
                @php $st = (string) $mine['status']; $tone = str_contains($st, 'Late') || str_contains($st, 'Short') ? 'am' : (str_contains($st, 'Not') || str_contains($st, 'Absent') ? 'gr' : (str_contains($st, 'Leave') ? 'bl' : 'ok')); @endphp
                <div class="today-c {{ $tone }}">
                    <span class="today-b">{{ $st }}</span>
                    <span class="today-x"><small>In</small> <b>{{ $mine['record']?->check_in ? substr($mine['record']->check_in, 0, 5) : '—' }}</b></span>
                    <span class="today-x"><small>Out</small> <b>{{ $mine['record']?->check_out ? substr($mine['record']->check_out, 0, 5) : '—' }}</b></span>
                    <a class="btn sm {{ $tone === 'gr' ? 'pri' : '' }}" href="{{ route('attendance') }}" style="margin-left:auto"><x-ic name="clock" :size="14" />Attendance</a>
                </div>
        </div>
        <div style="display:grid;gap:var(--gap,14px);grid-template-columns:minmax(0,1.5fr) minmax(0,1fr);align-items:start;margin-bottom:var(--gap,14px)">
            <div class="card">
                <h3>Approvals Inbox <a class="btn sm" href="{{ route('approvals') }}">View All {{ $waiting->count() }}</a></h3>
                @if ($waiting->isNotEmpty())@include('partials.inbox-rows', ['rows' => $waiting->take(5)])@else<div class="empty"><x-ic name="check" :size="28" /><br>All caught up.</div>@endif
            </div>
            <div class="card">
                <h3>Intern &amp; Probation Ending <a class="btn sm" href="{{ route('probation') }}">Open</a></h3>
                @forelse ($stats['ending']->take(4) as $e)
                    @php $tot = max(1, $e->period_start->diffInDays($e->period_end)); $pc = round(min($tot, max(0, (int) $e->period_start->diffInDays(today()))) / $tot * 100); $d = (int) today()->diffInDays($e->period_end, false); @endphp
                    <div style="margin-bottom:14px">
                        <div style="display:flex;gap:10px;align-items:center;margin-bottom:6px;cursor:pointer" onclick="Livewire.dispatch('peek', { code: '{{ $e->code }}' })"><x-avatar :employee="$e" /><b style="flex:1">{{ $e->name }}</b><span class="small muted">{{ $e->status->value === 'Intern' ? 'Intern' : 'Probation' }} · {{ $d < 0 ? 'overdue '.(-$d).'d' : $d.' days' }}</span></div>
                        <div class="bar2 {{ $d <= 14 ? 'rd' : ($d <= 30 ? 'am' : '') }}"><i style="width:{{ $pc }}%"></i></div>
                    </div>
                @empty
                    <div class="small muted">Nobody ending soon.</div>
                @endforelse
            </div>
        </div>
        <div class="grid g3">
            <div class="card">
                <h3>{{ $me->seesAll() ? 'Headcount By Department' : 'Team By Level' }}</h3>
                @php $max = max(1, collect($stats['bars'])->max(1)); @endphp
                @foreach ($stats['bars'] as [$l, $n])<div class="hb"><span>{{ $l }}</span><div class="bar2"><i style="width:{{ max(3, $n / $max * 100) }}%"></i></div><span>{{ $n }}</span></div>@endforeach
            </div>
            <div class="card">
                <h3>Hiring Funnel @if ($me->canRecruit())<a class="btn sm" href="{{ route('recruitment') }}">Recruitment</a>@endif</h3>
                @php $fmax = max(1, $stats['funnel'][0][1]); @endphp
                @foreach ($stats['funnel'] as [$l, $n])<div class="hb"><span>{{ $l }}</span><div class="bar2"><i style="width:{{ max(3, $n / $fmax * 100) }}%"></i></div><span>{{ $n }}</span></div>@endforeach
                <p class="small muted" style="margin:12px 0 0">{{ $stats['nextIv']->isNotEmpty() ? 'Next: '.$stats['nextIv']->map(fn ($iv) => $iv->candidate->name.' '.$iv->starts_at->format('j M y H:i'))->join(' · ') : 'No interviews scheduled.' }}</p>
            </div>
            <div class="card">
                <h3>Away This Week</h3>
                @foreach ($stats['week'] as $w)
                    <div class="li" style="padding:8px 0"><b style="width:56px">{{ $w['d']->format('D j') }}</b><span class="muted" style="flex:1">@if ($w['hol'])<span class="badge b-teal">Holiday</span> {{ $w['hol']->name }}@else{{ $w['names']->join(', ') ?: '—' }}@endif</span></div>
                @endforeach
                <small class="muted">* pending approval</small>
            </div>
        </div>
    @endif
</x-layouts.app>
