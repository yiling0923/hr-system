@php
    $badge = ['Present' => 'b-green', 'Late' => 'b-amber', 'Absent' => 'b-red', 'On leave' => 'b-purple', 'Half-day leave' => 'b-purple', 'Not checked in' => 'b-grey', 'Weekend' => 'b-grey', 'Holiday' => 'b-orange', '—' => 'b-grey'];
    $hm = fn ($m) => \App\Support\Attendance::hm($m);
    $decisionLabel = ['open' => 'Open', 'accepted' => 'Accepted', 'deducted' => 'Deducted'];
@endphp
<div>
    <div class="top"><div><h1>Attendance</h1><p class="sub">Today · {{ now()->format('D j M y') }} · one record for every working day. Flexible hours: arrive {{ config('hr.attendance.earliest') }}–{{ config('hr.attendance.latest') }} and work 8 hours.</p></div></div>

    {{-- my status today --}}
    <div class="card" style="margin-bottom:16px;display:flex;gap:16px;align-items:center;flex-wrap:wrap">
        <div style="flex:1;min-width:260px">
            <b>My status: <span class="badge {{ $badge[$card['status']] ?? 'b-grey' }}">{{ $card['status'] }}</span></b>
            <div class="small muted">Check-in {{ $card['rec']?->check_in ?? '—' }} · Check-out {{ $card['rec']?->check_out ?? '—' }} · late after {{ config('hr.attendance.latest') }}</div>
            @if ($card['workedNow'] !== null)
                <div class="bar2" style="margin-top:8px;max-width:420px"><i style="width:{{ min(100, max(3, $card['workedNow'] / max(1, $card['required']) * 100)) }}%;{{ $card['workedNow'] >= $card['required'] ? 'background:var(--green)' : '' }}"></i></div>
                <div class="small" style="margin-top:5px"><b>{{ $hm($card['workedNow']) }}</b> of {{ $hm($card['required']) }}
                    @if ($card['rec']->check_out){!! $card['workedNow'] >= $card['required'] ? ' <span class="badge b-green">Full day</span>' : ' <span class="badge b-amber">Short by '.$hm($card['required'] - $card['workedNow']).'</span>' !!}
                    @else so far · you can leave from <b>{{ $card['leaveFrom'] }}</b>@endif</div>
            @endif
        </div>
        @if ($card['canIn'])<button type="button" class="btn pri" wire:click="$dispatch('open-checkin')"><x-ic name="clock" :size="15" />Check In</button>
        @elseif ($card['canOut'])<button type="button" class="btn" wire:click="checkOut"><x-ic name="clock" :size="15" />Check Out</button>
        @elseif ($card['rec']?->check_out)<span class="badge b-green">Done For Today</span>@endif
    </div>

    <div class="tabs">
        <a class="{{ $tab === 'today' ? 'on' : '' }}" wire:click="setTab('today')">Today</a>
        <a class="{{ $tab === 'my' ? 'on' : '' }}" wire:click="setTab('my')">{{ $subject->is($me) ? 'My Attendance' : $subject->name }}</a>
        @if ($canTeam)<a class="{{ $tab === 'team' ? 'on' : '' }}" wire:click="setTab('team')">Team Summary</a>@endif
    </div>

    @if ($tab === 'today')
        @if ($scoped)
            <div class="grid g5" style="margin-bottom:16px">
                @foreach ($tiles as $label => $n)@if ($n !== null)<x-tile><x-slot name="label">{{ $label }}</x-slot> {{ $n }}</x-tile>@endif @endforeach
            </div>
            <div class="card">
                <div class="tb">
                    <div class="sbx"><x-ic name="search" :size="17" /><input wire:model.live.debounce.250ms="search" placeholder="Search by name or ID…" autocomplete="off"></div>
                    <div class="tbf">
                        @if ($departments->isNotEmpty())<select wire:model.live="dept" class="{{ $dept ? 'act' : '' }}"><option value="">All Departments</option>@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>@endif
                        <select wire:model.live="status" class="{{ $status ? 'act' : '' }}"><option value="">All Statuses</option>@foreach ($statuses as $s)<option>{{ $s }}</option>@endforeach</select>
                        <span class="cnt">{{ $rows->count() }} People</span>
                    </div>
                </div>
                <div class="tw">
                    <table class="cmp at-today">
                        <thead><tr><th>ID</th><th>Employee</th><th>Department</th><th>Status</th><th>Check In</th><th>Check Out</th><th>Hours</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($rows as $row)
                            @php $e = $row['e']; $r = $row['r']; @endphp
                            <tr wire:key="a{{ $e->id }}">
                                <td class="idc">{{ $e->code }}</td>
                                <td><a class="who" href="{{ route('people.show', $e) }}"><x-avatar :employee="$e" /><b>{{ $e->name }}</b></a></td>
                                <td>{{ $e->department->name }}</td>
                                <td><span class="badge {{ $badge[$row['status']] ?? 'b-grey' }}">{{ $row['status'] }}</span></td>
                                <td>{{ $r?->check_in ?? '—' }}@if ($canSeeWhere && $r?->in_lat !== null) <a class="pin" href="https://www.google.com/maps?q={{ $r->in_lat }},{{ $r->in_lng }}" target="_blank" rel="noopener" data-tip="Checked in here (about {{ $r->in_acc ?? '?' }} m). Open the map"><x-ic name="pin" :size="13" /></a>@elseif ($canSeeWhere && $r?->check_in) <span class="pin off" data-tip="No location was recorded"><x-ic name="pin" :size="13" /></span>@endif</td>
                                <td>{{ $r?->check_out ?? '—' }}</td>
                                <td data-sort="{{ $row['worked'] ?? '' }}">@if ($row['worked'] !== null){{ $hm($row['worked']) }}@if ($row['short'] > 0) <span class="badge b-amber">Short {{ $hm($row['short']) }}</span>@endif @elseif ($r?->check_in)<span class="muted">In progress</span>@else<span class="muted">—</span>@endif</td>
                                <td><div class="acts">
                                    @if ($isHr)
                                        <button type="button" class="ibtn" wire:click="openCorrect({{ $e->id }}, '{{ today()->format('Y-m-d') }}')" data-tip="Correct Entry"><x-ic name="edit" :size="15" /></button>
                                        @if ($row['short'] > 0)<button type="button" class="ibtn" wire:click="openDecide({{ $r->id }})" data-tip="Decide Short Day"><x-ic name="clock" :size="15" /></button>@endif
                                    @endif
                                </div></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @else
            <div class="card"><p class="muted" style="margin:0">Your own days are on the <a class="lnk" wire:click="setTab('my')">My Attendance</a> tab.</p></div>
        @endif

    @elseif ($tab === 'my' && $monthRows)
        @php
            $t = $monthRows['totals'];
            $tone = ['Present' => 'b-green', 'Late' => 'b-amber', 'Absent' => 'b-red', 'On leave' => 'b-purple', 'Half-day leave' => 'b-purple', 'Holiday' => 'b-teal'];
            $nav = fn () => '';
        @endphp
        <div class="card" style="margin-bottom:var(--gap)"><div class="calbar" style="margin:0">
            <div style="display:flex;gap:14px;align-items:center">
                <x-avatar :employee="$subject" />
                <div><h2 style="margin:0">{{ $subject->name }}</h2>
                    <div class="muted small">{{ $subject->department->name }} · {{ $subject->level }} · {{ $subject->code }}</div>
                    <div class="small" style="margin-top:3px">Worked <b>{{ $hm($t['minutes']) }}</b> of {{ $hm($t['required']) }} required on completed days</div></div>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                @if (! $subject->is($me))<button type="button" class="btn" wire:click="$set('person', ''); $set('tab', 'team')"><x-ic name="back" :size="15" />Back To Team</button>@endif
                <button type="button" class="btn sm" wire:click="exportPerson"><x-ic name="download" :size="14" />Export CSV</button>
            </div>
        </div></div>
        <div class="grid g6" style="margin-bottom:var(--gap)">
            <x-tile><x-slot name="label">Present</x-slot> <span style="color:#16a34a">{{ $t['present'] }}</span></x-tile>
            <x-tile><x-slot name="label">Late</x-slot> <span style="color:#d97706">{{ $t['late'] }}</span></x-tile>
            <x-tile><x-slot name="label">Absent</x-slot> <span style="color:{{ $t['absent'] ? '#dc2626' : 'inherit' }}">{{ $t['absent'] }}</span></x-tile>
            <x-tile><x-slot name="label">Short Of 8 Hours</x-slot> <span style="color:{{ $t['shortOpen'] ? '#c2410c' : 'inherit' }}">{{ $t['shortOpen'] }}</span></x-tile>
            <x-tile><x-slot name="label">On Leave</x-slot> <span style="color:#7c3aed">{{ rtrim(rtrim(number_format($t['leave'], 1), '0'), '.') ?: '0' }}</span></x-tile>
            <x-tile><x-slot name="label">Attendance Rate</x-slot> {{ $t['rate'] === null ? '—' : $t['rate'].'%' }}</x-tile>
        </div>
        <div class="card">
            <div class="calbar">
                <div class="calnav">
                    <button type="button" class="ibtn" wire:click="shiftMonth(-1)" data-tip="Previous Month"><x-ic name="back" :size="15" /></button>
                    <h3>{{ $monthDate->format("F 'y") }}</h3>
                    <button type="button" class="ibtn" wire:click="shiftMonth(1)" data-tip="Next Month"><span style="display:inline-block;transform:rotate(180deg);line-height:0"><x-ic name="back" :size="15" /></span></button>
                    <button type="button" class="btn sm" wire:click="thisMonth">This Month</button>
                </div>
                <span class="muted small">{{ $isHr ? 'Click a day to correct it or decide a short day (a reason is required).' : 'A full day is 8 hours (4 on a half-day leave). Only HR can correct a mistake.' }}</span>
            </div>
            <div class="mhead">@foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $dn)<div>{{ $dn }}</div>@endforeach</div>
            <div class="amg">
                @foreach ($cells as $c)
                    @php
                        $row = $c['row']; $r = $row['record'] ?? null; $ds = $c['date']->format('Y-m-d');
                        $st = $row['status'] ?? null;
                        $work = $row && ! in_array($st, ['Weekend', 'Holiday', '—'], true);
                        $fx = $isHr && $work;
                        $accepted = $r && $r->decision === 'accepted';
                        $shr = $row && $row['short'] > 0;
                    @endphp
                    @if (! $c['in'])
                        <div class="acell oth {{ ! \App\Support\WorkCalendar::isWorkWeekday($c['date']) ? 'we' : '' }}"></div>
                    @else
                        <div class="acell {{ ! \App\Support\WorkCalendar::isWorkWeekday($c['date']) ? 'we' : '' }} {{ $c['date']->isToday() ? 'td' : '' }} {{ $fx ? 'fx' : '' }} {{ $shr && ! $accepted ? 'shc' : '' }}" @if ($fx) wire:click="openCorrect({{ $subject->id }}, '{{ $ds }}')" title="Click to correct this day" @endif>
                            <b>{{ $c['date']->day }}</b>
                            @if ($c['holiday'] && ! $r)<span class="badge b-teal" title="{{ $c['holiday'] }}">{{ $c['holiday'] }}</span>
                            @elseif ($st && ! in_array($st, ['Weekend', '—'], true))<span class="badge {{ $tone[$st] ?? 'b-grey' }}" title="{{ $st }}">{{ $st }}</span>@endif
                            @if ($r && ($r->check_in || $r->check_out))<small>{{ $r->check_in ?? '—' }} – {{ $r->check_out ?? '—' }}</small>@endif
                            @if ($row && $row['worked'] !== null)<small class="{{ $shr ? ($accepted ? 'ok' : 'shr') : '' }}">{{ $hm($row['worked']) }}{{ $shr ? ' · −'.$hm($row['short']) : '' }}{{ $shr && $r->decision !== 'open' ? ($accepted ? ' ✓ accepted' : ' · deducted') : '' }}</small>@endif
                            @if ($r?->correction_reason)<small title="Corrected: {{ $r->correction_reason }}">✎ corrected</small>@endif
                        </div>
                    @endif
                @endforeach
            </div>
            <div class="leg2"><span><i style="background:#bbf7d0"></i>Present</span><span><i style="background:#fde68a"></i>Late (After {{ config('hr.attendance.latest') }})</span><span><i style="background:#fecaca"></i>Absent</span><span><i style="background:#ddd6fe"></i>On Leave / Half-Day</span><span><i style="background:#f59e0b"></i>Short Of 8 Hours</span><span><i class="holkey"></i>Public Holiday</span></div>
        </div>

    @elseif ($tab === 'team' && $canTeam)
        <div class="grid g5" style="margin-bottom:var(--gap)">
            <x-tile><x-slot name="label">Days Present</x-slot> <span style="color:#16a34a">{{ $teamTotals['present'] }}</span></x-tile>
            <x-tile><x-slot name="label">Late Arrivals</x-slot> <span style="color:#d97706">{{ $teamTotals['late'] }}</span></x-tile>
            <x-tile><x-slot name="label">Absent Days</x-slot> <span style="color:{{ $teamTotals['absent'] ? '#dc2626' : 'inherit' }}">{{ $teamTotals['absent'] }}</span></x-tile>
            <x-tile><x-slot name="label">Short Days</x-slot> <span style="color:{{ $teamTotals['short'] ? '#c2410c' : 'inherit' }}">{{ $teamTotals['short'] }}</span></x-tile>
            <x-tile><x-slot name="label">Leave Days</x-slot> <span style="color:#7c3aed">{{ rtrim(rtrim(number_format($teamTotals['leave'], 1), '0'), '.') ?: '0' }}</span></x-tile>
        </div>
        <div class="card">
            <div class="calbar">
                <div class="calnav">
                    <button type="button" class="ibtn" wire:click="shiftMonth(-1)" data-tip="Previous Month"><x-ic name="back" :size="15" /></button>
                    <h3>{{ $monthDate->format("F 'y") }}</h3>
                    <button type="button" class="ibtn" wire:click="shiftMonth(1)" data-tip="Next Month"><span style="display:inline-block;transform:rotate(180deg);line-height:0"><x-ic name="back" :size="15" /></span></button>
                    <button type="button" class="btn sm" wire:click="thisMonth">This Month</button>
                </div>
                <button type="button" class="btn sm" wire:click="exportCsv"><x-ic name="download" :size="14" />Export CSV</button>
            </div>
            <div class="tb">
                <div class="sbx"><x-ic name="search" :size="17" /><input wire:model.live.debounce.250ms="teamSearch" placeholder="Search by name, ID or department…" autocomplete="off"></div>
                <div class="tbf">
                    @if ($departments->isNotEmpty())<select wire:model.live="teamDept" class="{{ $teamDept ? 'act' : '' }}"><option value="">All Departments</option>@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>@endif
                    <span class="cnt">{{ $summary->count() }} People</span>
                </div>
            </div>
            <div class="tw">
                <table class="cmp at-sum">
                    <thead><tr><th>ID</th><th>Employee</th><th>Department</th><th>Working Days</th><th>Present</th><th>Late</th><th>Absent</th><th>Short</th><th>Leave</th><th>Hours Worked</th><th>Rate</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($summary as $row)
                        @php $e = $row['e']; $t = $row['t']; @endphp
                        <tr wire:key="t{{ $e->id }}">
                            <td class="idc">{{ $e->code }}</td>
                            <td><span class="who"><x-avatar :employee="$e" /><b>{{ $e->name }}</b></span></td>
                            <td>{{ $e->department->name }}</td>
                            <td>{{ $t['working'] }}</td><td>{{ $t['present'] }}</td>
                            <td>{!! $t['late'] ? '<span class="nb"><span class="badge b-amber">'.$t['late'].'</span></span>' : '<span class="muted">0</span>' !!}</td>
                            <td>{!! $t['absent'] ? '<span class="nb"><span class="badge b-red">'.$t['absent'].'</span></span>' : '<span class="muted">0</span>' !!}</td>
                            <td>{!! $t['shortOpen'] ? '<span class="nb"><span class="badge b-amber">'.$t['shortOpen'].'</span></span>' : '<span class="muted">0</span>' !!}</td>
                            <td>{{ rtrim(rtrim(number_format($t['leave'], 1), '0'), '.') ?: '0' }}</td>
                            <td data-sort="{{ $t['minutes'] }}">@if ($t['required']){{ $hm($t['minutes']) }} <span class="muted small">/ {{ $hm($t['required']) }}</span>@else<span class="muted">—</span>@endif</td>
                            <td data-sort="{{ $t['rate'] ?? -1 }}">@if ($t['rate'] === null)<span class="muted">—</span>@else<span class="badge {{ $t['rate'] >= 95 ? 'b-green' : ($t['rate'] >= 85 ? 'b-amber' : 'b-red') }}">{{ $t['rate'] }}%</span>@endif</td>
                            <td><div class="acts"><button type="button" class="ibtn" wire:click="$set('person', '{{ $e->code }}'); $set('tab', 'my')" data-tip="View Month Record"><x-ic name="eye" :size="15" /></button></div></td>
                        </tr>
                    @empty
                        <tr><td colspan="12" class="empty">No people in this view</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($correctPerson)
        <div class="ov" wire:key="correct"><form class="mdl" wire:submit="saveCorrect">
            <div class="mh"><div class="mt"><h3>Correct Attendance — {{ $correctPerson->name }}</h3><div class="ms">{{ \Carbon\Carbon::parse($correctDate)->format('D j M y') }}</div></div><button type="button" class="ibtn" wire:click="closeModals"><x-ic name="x" /></button></div>
            <div class="mb">
                <div class="fld"><label>Status</label>
                    <div class="tiles" style="grid-template-columns:repeat(2,minmax(0,1fr))">
                        <label class="tl2"><input type="radio" wire:model.live="cStatus" value="Present"><span><b>Present</b><small>Set the times (Late is worked out from the check-in)</small></span></label>
                        <label class="tl2"><input type="radio" wire:model.live="cStatus" value="Absent"><span><b>Absent</b><small>Clears the times</small></span></label>
                    </div></div>
                @if ($cStatus !== 'Absent')
                    <div class="row2">
                        <div class="fld"><label>Check In</label><input type="time" wire:model.live="cIn">@error('cIn')<div class="ferr">{{ $message }}</div>@enderror</div>
                        <div class="fld"><label>Check Out</label><input type="time" wire:model.live="cOut">@error('cOut')<div class="ferr">{{ $message }}</div>@enderror</div>
                    </div>
                    @if ($correctShort > 0)
                        <div class="note" style="margin:4px 0 12px"><x-ic name="alert" :size="14" /> <span>Short by <b>{{ $hm($correctShort) }}</b>.</span></div>
                        <div class="fld"><label>Short Hours Decision</label>
                            <div class="tiles" style="grid-template-columns:repeat(3,minmax(0,1fr))">
                                <label class="tl2"><input type="radio" wire:model="cDecision" value="open"><span><b>Leave Open</b></span></label>
                                <label class="tl2"><input type="radio" wire:model="cDecision" value="accepted"><span><b>Accept Day</b></span></label>
                                <label class="tl2"><input type="radio" wire:model="cDecision" value="deducted"><span><b>Deduct Pay</b></span></label>
                            </div></div>
                    @endif
                @endif
                <div class="fld"><label>Reason<span class="req">*</span> (Goes To Audit)</label><textarea wire:model="cReason" rows="2"></textarea>@error('cReason')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Cancel</button><button class="btn pri">Save Correction</button></div>
        </form></div>
    @endif

    @if ($decideRec)
        @php $short = \App\Support\Attendance::short($decideRec->employee, $decideRec); @endphp
        <div class="ov" wire:key="decide"><form class="mdl" wire:submit="saveDecide">
            <div class="mh"><div class="mt"><h3>Short Day — {{ $decideRec->employee->name }}</h3><div class="ms">{{ $decideRec->work_date->format('D j M y') }} · short by {{ $hm($short) }}</div></div><button type="button" class="ibtn" wire:click="closeModals"><x-ic name="x" /></button></div>
            <div class="mb">
                <div class="fld"><label>What Happens</label><select wire:model.live="dDecision"><option value="open">Leave Open</option><option value="accepted">Accept As A Full Day</option><option value="deducted">Deduct From Pay</option></select></div>
                @if ($dDecision === 'deducted')<p class="small muted" style="margin-top:0">{{ $hm($short) }} is deducted: the shortfall ÷ 8 hours of one day's pay.</p>@endif
                <div class="fld"><label>@if ($dDecision === 'deducted')Reason<span class="req">*</span>@else Note (Optional)@endif</label><textarea wire:model="dReason" rows="2"></textarea>@error('dReason')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Cancel</button><button class="btn pri">Save Decision</button></div>
        </form></div>
    @endif

    @if ($earlyFrom)
        <div class="ov"><div class="mdl cf">
            <div class="mb"><h3>Check Out Early?</h3><div class="cft">You can leave from <b>{{ $earlyFrom }}</b>. If you leave now the day will be flagged <b>short</b> and HR decides what happens.</div></div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Keep Working</button><button type="button" class="btn pri danger" wire:click="checkOut(true)">Check Out Now</button></div>
        </div></div>
    @endif
</div>
