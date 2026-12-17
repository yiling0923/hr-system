<x-layouts.app title="Dashboard">
    <div class="top">
        <div><h1>{{ $greeting }}</h1><p class="sub">{{ now()->format('j M y') }} · {{ $me->roleLabel() }} · {{ $me->department->name }}</p></div>
    </div>

    @if ($stats)
        <div class="grid g4" style="margin-bottom:16px">
            <div class="card stat"><span>Headcount</span><b>{{ $stats['people'] }}</b><span>People Across {{ $stats['departments'] }} Departments</span></div>
        </div>
        <div class="card" style="max-width:520px">
            <h3>Headcount By Department</h3>
            @php $max = max(1, $stats['byDepartment']->max('employees_count')); @endphp
            @foreach ($stats['byDepartment'] as $d)
                <div class="hb"><span>{{ $d->name }}</span><div class="bar2"><i style="width:{{ max(3, $d->employees_count / $max * 100) }}%"></i></div><span>{{ $d->employees_count }}</span></div>
            @endforeach
        </div>
    @else
        <div class="card" style="max-width:520px">
            <h3>Welcome</h3>
            <p class="muted">Your leave, attendance and records will appear here as each part of the system is added.</p>
        </div>
    @endif
</x-layouts.app>
