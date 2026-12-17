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
        @if ($card['canIn'])<button type="button" class="btn pri" wire:click="checkIn"><x-ic name="clock" :size="15" />Check In</button>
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
                @foreach ($tiles as $label => $n)@if ($n !== null)<div class="card stat"><b>{{ $n }}</b><span>{{ $label }}</span></div>@endif @endforeach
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
                    <table>
                        <thead><tr><th>ID</th><th>Employee</th><th>Department</th><th>Status</th><th>Check In</th><th>Check Out</th><th>Hours</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($rows as $row)
                            @php $e = $row['e']; $r = $row['r']; @endphp
                            <tr wire:key="a{{ $e->id }}">
                                <td class="idc">{{ $e->code }}</td>
                                <td><a class="who" href="{{ route('people.show', $e) }}"><x-avatar :employee="$e" /><b>{{ $e->name }}</b></a></td>
                                <td>{{ $e->department->name }}</td>
                                <td><span class="badge {{ $badge[$row['status']] ?? 'b-grey' }}">{{ $row['status'] }}</span></td>
                                <td>{{ $r?->check_in ?? '—' }}</td>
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
        @php $t = $monthRows['totals']; @endphp
        <div class="card">
            <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;flex-wrap:wrap">
                <button type="button" class="ibtn" wire:click="shiftMonth(-1)"><x-ic name="back" :size="15" /></button>
                <h3 style="margin:0;min-width:160px;text-align:center">{{ $monthDate->format('F Y') }}</h3>
                <button type="button" class="ibtn" wire:click="shiftMonth(1)"><x-ic name="arrow" :size="15" /></button>
                @if (! $subject->is($me))<span class="badge b-blue">{{ $subject->name }}</span><button type="button" class="btn sm" wire:click="$set('person', '')">Back To Me</button>@endif
                <span class="muted small" style="margin-left:auto">{{ $t['present'] }} of {{ $t['working'] }} working days · {{ $t['late'] }} late · {{ $t['absent'] }} absent · {{ $t['short'] }} short · {{ round($t['minutes'] / 60, 1) }} hours</span>
            </div>
            <div class="tw">
                <table>
                    <thead><tr><th>Date</th><th>Day</th><th>Status</th><th>Check In</th><th>Check Out</th><th>Hours</th><th>Short Day</th><th></th></tr></thead>
                    <tbody>
                    @forelse (array_reverse($monthRows['rows']) as $row)
                        @php $r = $row['record']; @endphp
                        <tr wire:key="m{{ $row['date']->format('Ymd') }}">
                            <td style="white-space:nowrap" data-sort="{{ $row['date']->format('Y-m-d') }}">{{ $row['date']->format('j M y') }}</td>
                            <td>{{ $row['date']->format('D') }}</td>
                            <td><span class="badge {{ $badge[$row['status']] ?? 'b-grey' }}">{{ $row['status'] }}</span></td>
                            <td>{{ $r?->check_in ?? '—' }}</td>
                            <td>{{ $r?->check_out ?? '—' }}</td>
                            <td>{{ $row['worked'] !== null ? $hm($row['worked']) : '—' }}</td>
                            <td>@if ($row['short'] > 0)<span class="badge b-amber">Short {{ $hm($row['short']) }}</span> <span class="badge {{ ['open' => 'b-grey', 'accepted' => 'b-green', 'deducted' => 'b-red'][$r->decision] }}">{{ $decisionLabel[$r->decision] }}</span>@if ($r->decision_reason)<div class="muted small">{{ $r->decision_reason }}</div>@endif @else — @endif
                                @if ($r?->correction_reason)<div class="muted small">Corrected: {{ $r->correction_reason }}</div>@endif</td>
                            <td><div class="acts">
                                @if ($isHr)
                                    <button type="button" class="ibtn" wire:click="openCorrect({{ $subject->id }}, '{{ $row['date']->format('Y-m-d') }}')" data-tip="Correct Entry"><x-ic name="edit" :size="15" /></button>
                                    @if ($row['short'] > 0)<button type="button" class="ibtn" wire:click="openDecide({{ $r->id }})" data-tip="Decide Short Day"><x-ic name="clock" :size="15" /></button>@endif
                                @endif
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="empty">No working days yet this month</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    @elseif ($tab === 'team' && $canTeam)
        <div class="card">
            <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;flex-wrap:wrap">
                <button type="button" class="ibtn" wire:click="shiftMonth(-1)"><x-ic name="back" :size="15" /></button>
                <h3 style="margin:0;min-width:160px;text-align:center">{{ $monthDate->format('F Y') }}</h3>
                <button type="button" class="ibtn" wire:click="shiftMonth(1)"><x-ic name="arrow" :size="15" /></button>
                <button type="button" class="btn sm" style="margin-left:auto" wire:click="exportCsv"><x-ic name="download" :size="14" />Export CSV</button>
            </div>
            <div class="tw">
                <table>
                    <thead><tr><th>ID</th><th>Employee</th><th>Department</th><th>Working Days</th><th>Present</th><th>Late</th><th>Absent</th><th>Leave</th><th>Short Days</th><th>Hours</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($summary as $row)
                        @php $e = $row['e']; $t = $row['t']; @endphp
                        <tr wire:key="t{{ $e->id }}">
                            <td class="idc">{{ $e->code }}</td>
                            <td><span class="who"><x-avatar :employee="$e" /><b>{{ $e->name }}</b></span></td>
                            <td>{{ $e->department->name }}</td>
                            <td>{{ $t['working'] }}</td><td>{{ $t['present'] }}</td>
                            <td>{!! $t['late'] ? '<span class="badge b-amber">'.$t['late'].'</span>' : '0' !!}</td>
                            <td>{!! $t['absent'] ? '<span class="badge b-red">'.$t['absent'].'</span>' : '0' !!}</td>
                            <td>{{ $t['leave'] }}</td>
                            <td>{!! $t['short'] ? '<span class="badge b-amber">'.$t['short'].'</span>' : '0' !!}</td>
                            <td>{{ round($t['minutes'] / 60, 1) }}</td>
                            <td><div class="acts"><button type="button" class="ibtn" wire:click="$set('person', '{{ $e->code }}'); $set('tab', 'my')" data-tip="Open {{ $e->name }}'s Month"><x-ic name="eye" :size="15" /></button></div></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($correctPerson)
        <div class="ov" wire:key="correct"><form class="mdl" wire:submit="saveCorrect">
            <div class="mh"><div class="mt"><h3>Correct Attendance — {{ $correctPerson->name }}</h3><div class="ms">{{ \Carbon\Carbon::parse($correctDate)->format('D j M y') }}</div></div><button type="button" class="ibtn" wire:click="closeModals"><x-ic name="x" /></button></div>
            <div class="mb">
                <div class="row2">
                    <div class="fld"><label>Check In</label><input wire:model="cIn" placeholder="08:45" maxlength="5">@error('cIn')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label>Check Out</label><input wire:model="cOut" placeholder="17:30" maxlength="5">@error('cOut')<div class="ferr">{{ $message }}</div>@enderror</div>
                </div>
                <div class="fld"><label>Reason (Required, Saved In The Audit History)</label><textarea wire:model="cReason" rows="2"></textarea>@error('cReason')<div class="ferr">{{ $message }}</div>@enderror</div>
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
                <div class="fld"><label>{{ $dDecision === 'deducted' ? 'Reason (Required)' : 'Note (Optional)' }}</label><textarea wire:model="dReason" rows="2"></textarea>@error('dReason')<div class="ferr">{{ $message }}</div>@enderror</div>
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
