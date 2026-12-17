<x-layouts.app title="Dashboard">
    <div class="top">
        <div><h1>{{ $greeting }}</h1><p class="sub">{{ now()->format('D j M y') }} · {{ $me->roleLabel() }} · {{ $me->department->name }}</p></div>
    </div>

    <div class="grid g4" style="margin-bottom:16px">
        <a class="card stat" href="{{ route('approvals') }}" style="text-decoration:none;color:inherit"><span>Waiting For You</span><b>{{ $waiting->count() }}</b><span>{{ $waiting->count() ? 'Open Approvals' : 'All clear' }}</span></a>
        <a class="card stat" href="{{ route('attendance') }}" style="text-decoration:none;color:inherit"><span>My Attendance Today</span><b style="font-size:18px">{{ $mine['status'] }}</b><span>{{ $mine['status'] === 'Not checked in' ? 'Check in from the top bar' : 'Open Attendance' }}</span></a>
        <a class="card stat" href="{{ route('leave') }}" style="text-decoration:none;color:inherit"><span>My Leave Left</span><b>{{ rtrim(rtrim(number_format($mine['annual'] ?? 0, 1), '0'), '.') ?: '0' }}</b><span>Annual Days · Sick {{ rtrim(rtrim(number_format($mine['sick'] ?? 0, 1), '0'), '.') ?: '0' }}</span></a>
        <a class="card stat" href="{{ route('claims') }}" style="text-decoration:none;color:inherit"><span>My Open Claims</span><b>{{ $mine['claims'] }}</b><span>{{ $mine['payslip'] ? 'Latest Payslip: '.$mine['payslip']->run->label() : 'No payslip yet' }}</span></a>
    </div>

    @if ($waiting->isNotEmpty())
        <div class="card" style="margin-bottom:16px">
            <h3 style="margin:0 0 8px">Waiting For You</h3>
            @foreach ($waiting->take(5) as $i)
                <a class="nrow" href="{{ $i['url'] }}" style="text-decoration:none;color:inherit"><span><span class="badge b-blue">{{ $i['kind'] }}</span> <b>{{ $i['title'] }}</b>@if ($i['who']) <span class="muted">· {{ $i['who']->name }}</span>@endif</span><span class="muted small">{{ $i['at']?->diffForHumans() }}</span></a>
            @endforeach
            @if ($waiting->count() > 5)<a class="lnk small" href="{{ route('approvals') }}" style="display:inline-block;margin-top:8px">See all {{ $waiting->count() }}</a>@endif
        </div>
    @endif

    @if ($stats)
        <div class="grid g4" style="margin-bottom:16px">
            <div class="card stat"><span>Headcount</span><b>{{ $stats['people'] }}</b><span>People Across {{ $stats['departments'] }} Departments</span></div>
            <div class="card stat"><span>Checked In Today</span><b>{{ $stats['checkedIn'] }}</b><span>{{ $stats['onLeave'] }} On Leave</span></div>
            <div class="card stat"><span>Open Claims</span><b>{{ $stats['openClaims'] }}</b><span>Waiting For A Step</span></div>
            <a class="card stat" href="{{ route('probation') }}" style="text-decoration:none;color:inherit"><span>Probation And Interns</span><b>{{ $stats['probation'] }}</b><span>Open Probation</span></a>
        </div>
        <div class="grid g2">
            <div class="card">
                <h3>Headcount By Department</h3>
                @php $max = max(1, $stats['byDepartment']->max('employees_count')); @endphp
                @foreach ($stats['byDepartment'] as $d)
                    <div class="hb"><span>{{ $d->name }}</span><div class="bar2"><i style="width:{{ max(3, $d->employees_count / $max * 100) }}%"></i></div><span>{{ $d->employees_count }}</span></div>
                @endforeach
            </div>
            <div style="display:grid;gap:16px;align-content:start">
                <div class="card">
                    <h3 style="margin-top:0">Payroll</h3>
                    @if ($stats['run'])<p style="margin:0"><b>{{ $stats['run']->label() }}</b> <span class="badge {{ $stats['run']->badge() }}">{{ $stats['run']->status }}</span> <a class="lnk" href="{{ route('payroll.show', $stats['run']->month) }}">Open</a></p>
                    @else<p class="muted" style="margin:0">No pay run yet.</p>@endif
                </div>
                <div class="card">
                    <h3 style="margin-top:0">Birthdays This Month</h3>
                    @forelse ($stats['birthdays'] as $b)<div class="nrow"><span>{{ $b->name }}</span><span class="muted">{{ $b->date_of_birth->format('j M') }}</span></div>@empty<p class="muted" style="margin:0">None.</p>@endforelse
                </div>
            </div>
        </div>
    @endif
</x-layouts.app>
