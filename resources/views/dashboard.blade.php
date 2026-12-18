<x-layouts.app title="Dashboard">
    <div class="top">
        <div><h1>{{ $greeting }}</h1><p class="sub">{{ now()->format('D j M y') }} · {{ $me->roleLabel() }} · {{ $me->department->name }}</p></div>
    </div>

    <div class="grid g4" style="margin-bottom:16px">
        <x-tile :href="route('approvals')"><x-slot name="label">Waiting For You</x-slot> <x-slot name="sub">{{ $waiting->count() ? 'Open Approvals' : 'All clear' }}</x-slot> {{ $waiting->count() }}</x-tile>
        <x-tile :href="route('attendance')"><x-slot name="label">My Attendance Today</x-slot> <x-slot name="sub">{{ $mine['status'] === 'Not checked in' ? 'Check in from the top bar' : 'Open Attendance' }}</x-slot> {{ $mine['status'] }}</x-tile>
        <x-tile :href="route('leave')"><x-slot name="label">My Leave Left</x-slot> <x-slot name="sub">Annual Days · Sick {{ rtrim(rtrim(number_format($mine['sick'] ?? 0, 1), '0'), '.') ?: '0' }}</x-slot> {{ rtrim(rtrim(number_format($mine['annual'] ?? 0, 1), '0'), '.') ?: '0' }}</x-tile>
        <x-tile :href="route('claims')"><x-slot name="label">My Open Claims</x-slot> <x-slot name="sub">{{ $mine['payslip'] ? 'Latest Payslip: '.$mine['payslip']->run->label() : 'No payslip yet' }}</x-slot> {{ $mine['claims'] }}</x-tile>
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
            <x-tile><x-slot name="label">Headcount</x-slot> <x-slot name="sub">People Across {{ $stats['departments'] }} Departments</x-slot> {{ $stats['people'] }}</x-tile>
            <x-tile><x-slot name="label">Checked In Today</x-slot> <x-slot name="sub">{{ $stats['onLeave'] }} On Leave</x-slot> {{ $stats['checkedIn'] }}</x-tile>
            <x-tile><x-slot name="label">Open Claims</x-slot> <x-slot name="sub">Waiting For A Step</x-slot> {{ $stats['openClaims'] }}</x-tile>
            <x-tile :href="route('probation')"><x-slot name="label">Probation And Interns</x-slot> <x-slot name="sub">Open Probation</x-slot> {{ $stats['probation'] }}</x-tile>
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
