@php
    $band = \App\Support\Leave::band($me);
    $yr = (int) today()->format('Y');
    $sy = \App\Support\Leave::serviceYear($me, $yr);
    $row = $sy <= 2 ? 0 : ($sy <= 4 ? 1 : 2);
    $f = fn ($n) => rtrim(rtrim(number_format($n, 1), '0'), '.') ?: '0';
    $rules = [
        ['Who Gets Annual Leave', 'All confirmed employees with a continuous employment record with the company.'],
        ['How Many Days', 'It depends on your level and years of service (see the table above).'],
        ['Calendar Year', 'Annual leave is given by calendar year. If you did not join on 1 January, it is pro-rated from your joining date.'],
        ['Joining Month', 'Join before the 15th: that month counts. Join on the 15th or later: that month does not count.'],
        ['Joining In October To December', 'The year you join and the next year together are your first year of service.'],
        ['When You Can Start Using It', 'After you are confirmed from probation.'],
        ['Carry Forward', 'You can carry forward at most 6 days into the next year. Use them before 31 March, then they are forfeited.'],
        ['Planning', 'Department leaders plan and manage their department\'s annual leave clearance early, to suit the business. The Planning tab on the Leave page helps with this.'],
        ['How To Apply', 'Up to 3 days: apply at least 3 days ahead and inform your department leader. More than 3 days: apply at least 1 week ahead and inform your leader. The leader must approve in the system before you take the leave.'],
        ['Emergency', 'Annual leave is not emergency leave. With a valid reason, your manager informed and a supporting document, it can be granted (tick Emergency when you apply). Otherwise it can become unpaid leave and may involve disciplinary action.'],
        ['Half Day', 'You may take a half day. You must still work at least 4 hours excluding the lunch break, for example 10am to 2pm.'],
        ['Absent Without Approval', 'If you are absent without approval before or after your annual leave, you are not entitled to that annual leave. HR can change it to unpaid leave.'],
        ['Clashes', 'Enough staff must be on duty at all times. Requests are first come, first served. When requests clash, the department leader considers the company\'s staffing needs.'],
        ['If You Resign', 'Your annual leave left is used up against your notice (contra) or paid back, as management decides.'],
    ];
@endphp
<x-layouts.app title="Leave Policy">
    <div class="top"><div><h1>Leave Policy</h1><p class="sub">The company's annual leave rules, and what they mean for you.</p></div><a class="btn" href="{{ route('leave') }}"><x-ic name="back" :size="15" />Back To Leave</a></div>

    <div class="card" style="margin-bottom:var(--gap,14px)">
        <h3>Annual Leave Days A Year</h3>
        <div class="tw"><table class="rules-t">
            <thead><tr><th>Year Of Service</th><th>Managerial</th><th>Senior</th><th>Junior</th></tr></thead>
            <tbody>
            @foreach (['2 Years & Below', '3 – 4 Years', '5 Years & Above'] as $i => $lab)
                <tr><td><b>{{ $lab }}</b></td>
                    @foreach (['Managerial', 'Senior', 'Junior'] as $b)
                        <td @if ($b === $band && $i === $row) style="background:#dbeafe;font-weight:700" @endif>{{ \App\Support\Leave::ANNUAL[$b][$i] }} days</td>
                    @endforeach</tr>
            @endforeach
            </tbody>
        </table></div>
        @unless ($me->isSystem())
            <p class="small" style="margin:10px 0 0">You: <b>{{ $band }}</b>, year {{ $sy }} of service, so this year you get <b>{{ $f(\App\Support\Leave::entitlement($me, 'Annual', $yr)) }} days</b>@if (\App\Support\Leave::carried($me, $yr) > 0 && today()->format('md') <= '0331') plus <b>{{ $f(\App\Support\Leave::carried($me, $yr)) }} carried</b> until 31 March @endif. Days left now: <b>{{ $f(\App\Support\Leave::left($me, 'Annual') ?? 0) }}</b>.</p>
        @endunless
    </div>

    <div class="card">
        <h3>The Rules</h3>
        @foreach ($rules as $i => [$h, $t])
            <div class="li" style="align-items:flex-start;gap:12px"><span class="badge b-blue" style="min-width:26px;justify-content:center">{{ $i + 1 }}</span><div class="t"><b>{{ $h }}</b><span style="display:block;font-size:13px;color:var(--muted,#6b7280)">{{ $t }}</span></div></div>
        @endforeach
    </div>
</x-layouts.app>
