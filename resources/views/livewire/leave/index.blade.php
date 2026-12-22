@php
    /** one table of requests, reused by "My Leave", "To Approve" and "Everyone" */
    $statusBadge = fn ($r) => '<span class="badge '.$r->badge().'">'.e($r->label()).'</span>';
@endphp
<div>
    <div class="top">
        <div><h1>Leave</h1><p class="sub">Requests are sent for approval. Weekends and public holidays are not counted.</p></div>
        <div style="display:flex;gap:8px"><a class="btn" href="{{ route('leave.policy') }}"><x-ic name="file" :size="15" />Leave Policy</a><button type="button" class="btn pri" wire:click="openRequest"><x-ic name="plus" :size="15" />Apply Leave</button></div>
    </div>

    <div class="grid g5" style="margin-bottom:16px">
        @foreach (['Annual', 'Sick', 'Other'] as $t)
            <x-tile><x-slot name="label">{{ $t }} Days Left (Of {{ rtrim(rtrim(number_format($ent[$t], 1), '0'), '.') }}{{ $t === 'Annual' && $carriedNow > 0 ? ' + '.rtrim(rtrim(number_format($carriedNow, 1), '0'), '.').' Carried' : '' }})</x-slot> {{ rtrim(rtrim(number_format($balances[$t], 1), '0'), '.') }}</x-tile>
        @endforeach
        <x-tile><x-slot name="label">Unpaid Days Taken</x-slot> {{ rtrim(rtrim(number_format($balances['Unpaid'], 1), '0'), '.') }}</x-tile>
        <x-tile><x-slot name="label">Birthday Leave{{ $me->date_of_birth ? ' · '.$me->date_of_birth->format('M').($birthdayLeft === null ? ($me->date_of_birth->month < today()->month ? ' (Ended)' : ' Only') : ' Only') : '' }}</x-slot> <span style="{{ $birthdayLeft === null ? 'color:var(--muted)' : '' }}">{{ $birthdayLeft === null ? '—' : rtrim(rtrim(number_format($birthdayLeft, 1), '0'), '.') }}</span></x-tile>
    </div>

    <div class="tabs">
        @if ($canEveryone)<a class="{{ $tab === 'everyone' ? 'on' : '' }}" wire:click="setTab('everyone')">{{ $canBirthdays ? 'All' : 'My Department' }}</a>@endif
        <a class="{{ $tab === 'my' ? 'on' : '' }}" wire:click="setTab('my')">My Leave</a>
        <a class="{{ $tab === 'calendar' ? 'on' : '' }}" wire:click="setTab('calendar')">Calendar</a>
        @if ($canApproveTab)<a class="{{ $tab === 'approve' ? 'on' : '' }}" wire:click="setTab('approve')">To Approve @if ($approveCount)<span class="badge b-red">{{ $approveCount }}</span>@endif</a>@endif
        @if ($canEveryone)<a class="{{ $tab === 'planning' ? 'on' : '' }}" wire:click="setTab('planning')">Planning</a>@endif
        @if ($canBirthdays)<a class="{{ $tab === 'birthdays' ? 'on' : '' }}" wire:click="setTab('birthdays')">Birthdays</a>@endif
    </div>

    {{-- ===== bulk bar (To Approve and Everyone) ===== --}}
    @if ($selectedCount && in_array($tab, ['approve', 'everyone', 'my']))
        <div class="bulk">
            <b>{{ $selectedCount }} selected</b>
            <button type="button" class="btn pri sm" wire:click="askBulk('ok')"><x-ic name="check" :size="14" />Approve</button>
            <button type="button" class="btn danger sm" wire:click="askBulk('no')"><x-ic name="x" :size="14" />Reject</button>
            @if ($me->isHr())
                <button type="button" class="btn pri sm" wire:click="askBulk('mcok')"><x-ic name="shield" :size="14" />Verify MC</button>
                <button type="button" class="btn danger sm" wire:click="askBulk('mcno')"><x-ic name="alert" :size="14" />MC Not Acceptable</button>
            @endif
            <button type="button" class="btn danger sm" wire:click="askBulk('cancel')"><x-ic name="trash" :size="14" />Cancel Requests</button>
            <button type="button" class="btn sm" wire:click="clearSelection"><x-ic name="x" :size="14" />Clear</button>
        </div>
    @endif

    @if ($tab === 'my')
        <div class="card">
            @include('livewire.leave.toolbar', ['count' => $mine->count()])
            @include('livewire.leave.table', ['rows' => $mine, 'withEmp' => false, 'tick' => true])
        </div>

    @elseif ($tab === 'calendar')
        @php $ltone = ['Annual' => 't-Annual', 'Sick' => 't-Sick', 'Unpaid' => 't-Unpaid', 'Other' => 't-Other', 'Birthday' => 't-Birthday']; @endphp
        <div class="card">
            <div class="calbar">
                <div class="calnav">
                    <button type="button" class="ibtn" wire:click="shiftMonth(-1)" data-tip="Previous Month"><x-ic name="back" :size="15" /></button>
                    <h3>{{ $monthDate->format("F 'y") }}</h3>
                    <button type="button" class="ibtn" wire:click="shiftMonth(1)" data-tip="Next Month"><span style="display:inline-block;transform:rotate(180deg);line-height:0"><x-ic name="back" :size="15" /></span></button>
                    <button type="button" class="btn sm" wire:click="thisMonth">Today</button>
                    <span class="muted small">{{ $calPeople }} {{ $calPeople === 1 ? 'Person' : 'People' }} On Leave This Month</span>
                </div>
                <div class="tbf" style="margin:0">
                    @if ($departments->isNotEmpty())<select wire:model.live="dept" class="{{ $dept ? 'act' : '' }}"><option value="">All Departments</option>@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>@endif
                    @unless ($calLimited)<select wire:model.live="type" class="{{ $type ? 'act' : '' }}"><option value="">All Leave Types</option>@foreach ($allTypes as $t)<option>{{ $t }}</option>@endforeach</select>@endunless
                    @if ($type || $dept)<button type="button" class="btn sm" wire:click="clearFilters"><x-ic name="x" :size="14" />Clear</button>@endif
                </div>
            </div>
            <div class="mhead">@foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $dn)<div>{{ $dn }}</div>@endforeach</div>
            @foreach ($weeks as $wi => $week)
                @php $wb = $bars[$wi]; @endphp
                <div class="mwk" style="height:{{ $wb['height'] }}px" wire:key="wk{{ $wi }}-{{ $month }}">
                    @foreach ($week as $cell)
                        @php $ds = $cell['date']->format('Y-m-d'); @endphp
                        <div class="mcd {{ $cell['weekend'] ? 'we' : '' }} {{ $cell['holiday'] ? 'ph' : '' }} {{ $cell['in'] ? '' : 'oth' }} {{ $cell['date']->isToday() ? 'td' : '' }} {{ $ds === $calDay ? 'sel' : '' }}" wire:click="pickDay('{{ $ds }}')">
                            <b>{{ $cell['date']->day }}</b>
                            @if ($cell['holiday'])<span class="mhol" title="{{ $cell['holiday'] }}">{{ $cell['holiday'] }}</span>@endif
                        </div>
                    @endforeach
                    @foreach ($wb['more'] as $ci => $n)
                        @if ($n > 0)
                            <div class="mmore" style="left:calc({{ $ci }}*100%/7 + 5px);width:calc(100%/7 - 10px);top:{{ $wb['top'] + $wb['limit'] * 24 }}px" wire:click="pickDay('{{ $week[$ci]['date']->format('Y-m-d') }}')" title="See everyone on leave this day">+{{ $n }} more</div>
                        @endif
                    @endforeach
                    @foreach ($wb['segs'] as $g)
                        @php $r = $g['r']; $first = trim(preg_replace('/\(.*?\)/', '', $r->employee->name)); $mask = $calLimited && $r->employee_id !== $me->id; @endphp
                        <div class="msp {{ $mask ? 't-Other' : ($ltone[$r->type] ?? 't-Other') }} {{ ! $mask && $r->status === 'Pending' ? 'pend' : '' }}" style="left:calc({{ $g['c0'] }}*100%/7 + 5px);width:calc({{ $g['c1'] - $g['c0'] + 1 }}*100%/7 - 10px);top:{{ $wb['top'] + $g['lane'] * 24 }}px" title="{{ $mask ? $r->employee->name.' · away' : $r->employee->name.' · '.$r->type.' leave · '.$r->from_on->format('j M y').($r->to_on->ne($r->from_on) ? ' – '.$r->to_on->format('j M y') : '').' · '.$r->status }}" wire:click="pickDay('{{ ($r->from_on->gt($week[0]['date']) ? $r->from_on : $week[0]['date'])->format('Y-m-d') }}')">
                            @if ($g['left'])<span style="margin-right:6px">◂</span>@endif{{ $first }}@if ($r->half && ! $mask)<span style="opacity:.9;margin-left:6px">· ½ {{ $r->half }}</span>@endif @if (! $mask && $r->to_on->ne($r->from_on) && $g['c1'] - $g['c0'] >= 2)<span style="opacity:.85;font-weight:600;margin-left:6px">· {{ $r->type }}</span>@endif @if ($g['right'])<span style="margin-left:6px">▸</span>@endif
                        </div>
                    @endforeach
                </div>
            @endforeach
            <div class="leg2">
                @if ($calLimited)<span class="muted">Your department: colleagues who are away. Only names are shown.</span>@else
                @foreach ($allTypes as $t)<span><i class="{{ $ltone[$t] }}"></i>{{ $t }}</span>@endforeach
                <span><i class="pendkey"></i>Pending (Faded)</span>@endif<span><i class="holkey"></i>Public Holiday</span>
            </div>
        </div>
        @php $di = $calDayInfo; @endphp
        <div class="card" style="margin-top:var(--gap)">
            <h3>{{ $di['date']->format('D j M y') }} · {{ $di['holiday'] ?: ($di['weekend'] ? 'Weekend' : $di['list']->count().' '.($di['list']->count() === 1 ? 'Person' : 'People').' Away') }}</h3>
            @if ($di['list']->isNotEmpty())
                <div class="tw"><table>
                    <thead><tr><th>Name</th><th>Department</th><th>Type</th><th>Dates</th><th>Days</th><th>Status</th></tr></thead>
                    <tbody>
                    @foreach ($di['list'] as $r)
                        <tr wire:key="dd{{ $r->id }}">
                            <td><span class="who"><x-avatar :employee="$r->employee" /><b>{{ $r->employee->name }}</b></span></td>
                            <td>{{ $r->employee->department->name ?? '—' }}</td>
                            @if ($calLimited && $r->employee_id !== $me->id)<td colspan="4" class="muted">Away</td>@else
                            <td><span class="badge b-blue">{{ $r->type }}</span>@if ($r->half) <span class="badge b-grey">½ {{ $r->half }}</span>@endif</td>
                            <td style="white-space:nowrap">{{ $r->from_on->format('j M y') }}{{ $r->to_on->ne($r->from_on) ? ' – '.$r->to_on->format('j M y') : '' }}</td>
                            <td>{{ rtrim(rtrim(number_format($r->days, 1), '0'), '.') }}</td>
                            <td><span class="badge {{ $r->badge() }}">{{ $r->label() }}</span></td>@endif
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
            @else
                <div class="empty">{{ $di['holiday'] || $di['weekend'] ? 'No leave is counted on this day.' : 'Everyone in your view is in.' }}</div>
            @endif
        </div>

    @elseif ($tab === 'approve')
        @foreach ($notices as $n)
            <div class="note blue" style="margin-bottom:10px;display:flex;gap:10px;align-items:center;flex-wrap:wrap" wire:key="n{{ $n->id }}">
                <span><b>{{ $n->employee->name }}</b> is on {{ $n->type }} leave, {{ $n->from_on->format('j M') }}{{ $n->to_on->equalTo($n->from_on) ? '' : ' – '.$n->to_on->format('j M') }}. Recorded automatically.</span>
                <button type="button" class="btn sm" wire:click="acknowledge({{ $n->id }})">Acknowledge</button>
            </div>
        @endforeach
        <div class="card">
            @include('livewire.leave.toolbar', ['count' => $toApprove->count() + $mcQueue->count()])
            @include('livewire.leave.table', ['rows' => $toApprove->concat($mcQueue), 'withEmp' => true, 'tick' => true, 'emptyText' => 'All caught up — nothing waiting for you.'])
        </div>

    @elseif ($tab === 'everyone' && $canEveryone)
        <div class="card">
            @include('livewire.leave.toolbar', ['count' => $everyone->count()])
            @include('livewire.leave.table', ['rows' => $everyone, 'withEmp' => true, 'tick' => true])
        </div>

    @elseif ($tab === 'planning' && $canEveryone)
        <div class="note blue" style="margin-bottom:12px"><x-ic name="calendar" :size="15" /> <span>Plan the annual leave of your people early. Up to 6 unused days carry into next year and are lost after 31 March. People with the most to clear are first.</span></div>
        <div class="card"><div class="tw"><table>
            <thead><tr><th>Name</th><th>Department</th><th>This Year</th><th>Carried In (To 31 Mar)</th><th>Used</th><th>Booked Ahead</th><th>Left</th><th>Not Booked Yet</th></tr></thead>
            <tbody>
            @forelse ($planning as $pr)
                @php $f = fn ($n) => rtrim(rtrim(number_format($n, 1), '0'), '.') ?: '0'; @endphp
                <tr wire:key="pl{{ $pr['e']->id }}">
                    <td><span class="who"><x-avatar :employee="$pr['e']" /><b>{{ $pr['e']->name }}</b></span></td>
                    <td>{{ $pr['e']->department->name }}</td><td>{{ $f($pr['ent']) }}</td><td>{{ $f($pr['carry']) }}</td><td>{{ $f($pr['used']) }}</td><td>{{ $f($pr['planned']) }}</td><td><b>{{ $f($pr['left']) }}</b></td>
                    <td>@if ($pr['atRisk'] > 0)<span class="badge b-red" data-tip="Carried days that are lost after 31 March">{{ $f($pr['atRisk']) }} At Risk</span>@elseif ($pr['unplanned'] >= 5)<span class="badge b-amber">{{ $f($pr['unplanned']) }}</span>@else{{ $f($pr['unplanned']) }}@endif</td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty">Nobody to plan for.</td></tr>
            @endforelse
            </tbody></table></div></div>

    @elseif ($tab === 'birthdays' && $canBirthdays)
        <div class="grid g4" style="margin-bottom:var(--gap)">
            <x-tile><x-slot name="label">Birthdays</x-slot> {{ $bdStats['total'] }}</x-tile>
            <x-tile><x-slot name="label">Rewards To Give</x-slot> <span style="color:{{ $bdStats['toGive'] && $bdStats['overdue'] ? '#dc2626' : ($bdStats['toGive'] ? '#d97706' : 'inherit') }}">{{ $bdStats['toGive'] }}</span></x-tile>
            <x-tile><x-slot name="label">Rewards Given</x-slot> <span style="color:#16a34a">{{ $bdStats['given'] }}</span></x-tile>
            <x-tile><x-slot name="label">Birthday Leave Used Or Booked</x-slot> <span style="color:#7c3aed">{{ $bdStats['leave'] }}</span></x-tile>
        </div>
        <div class="card">
            <div class="calbar">
                <div class="calnav">
                    <button type="button" class="ibtn" wire:click="shiftBdMonth(-1)" data-tip="Previous Month"><x-ic name="back" :size="15" /></button>
                    <h3>{{ $bdMonthDate->format('F Y') }}</h3>
                    <button type="button" class="ibtn" wire:click="shiftBdMonth(1)" data-tip="Next Month"><span style="display:inline-block;transform:rotate(180deg);line-height:0"><x-ic name="back" :size="15" /></span></button>
                    <button type="button" class="btn sm" wire:click="thisBdMonth">This Month</button>
                </div>
                <div class="bdv">
                    <button type="button" class="{{ $bdView === 'list' ? 'on' : '' }}" wire:click="setBdView('list')"><x-ic name="list" :size="14" />List</button>
                    <button type="button" class="{{ $bdView === 'calendar' ? 'on' : '' }}" wire:click="setBdView('calendar')"><x-ic name="calendar" :size="14" />Calendar</button>
                </div>
            </div>
            <div class="tb">
                <div class="sbx"><x-ic name="search" :size="17" /><input wire:model.live.debounce.250ms="search" placeholder="Search by name, ID or department…" autocomplete="off"></div>
                <div class="tbf"><span class="cnt">{{ $birthdays->count() }} People</span></div>
            </div>
            @if ($bdView === 'calendar')
                <div class="bdcal">
                    <div class="bdh">@foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $dn)<div>{{ $dn }}</div>@endforeach</div>
                    @foreach ($bdWeeks as $wi => $week)
                        <div class="bdw" wire:key="bdw{{ $wi }}-{{ $bdMonth }}">
                            @foreach ($week as $cell)
                                <div class="bdd {{ $cell['in'] ? '' : 'oth' }} {{ $cell['weekend'] ? 'we' : '' }} {{ $cell['date']->isToday() ? 'td' : '' }} {{ $cell['people']->isNotEmpty() ? 'has' : '' }}">
                                    <b>{{ $cell['date']->day }}</b>
                                    @foreach ($cell['people'] as $b)
                                        <a class="bdp {{ $b['gift'] ? 'gv' : '' }}" href="{{ route('people.show', $b['e']) }}" title="{{ $b['e']->name }} turns {{ $b['bday']->year - $b['e']->date_of_birth->year }} · {{ $b['e']->department->name }} · reward: {{ $b['giftLabel'] }}"><x-ic name="cake" :size="13" /><span>{{ trim(preg_replace('/\(.*?\)/', '', $b['e']->name)) }}</span><em>{{ $b['bday']->year - $b['e']->date_of_birth->year }}</em></a>
                                    @endforeach
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                    <div class="bdl"><span><i class="bdp-k"></i>Reward Not Given Yet</span><span><i class="bdp-k gv"></i>Reward Given</span></div>
                </div>
            @else
            <div class="tw">
                <table>
                    <thead><tr><th>ID</th><th>Employee</th><th>Department</th><th>Birthday</th><th>Age</th><th>Birthday Leave</th><th>Rewards</th>@if ($me->isHr())<th></th>@endif</tr></thead>
                    <tbody>
                    @forelse ($birthdays as $b)
                        @php $e = $b['e']; @endphp
                        <tr wire:key="b{{ $e->id }}">
                            <td class="idc">{{ $e->code }}</td>
                            <td><a class="who" href="{{ route('people.show', $e) }}"><x-avatar :employee="$e" /><b>{{ $e->name }}</b></a></td>
                            <td>{{ $e->department->name }}</td>
                            <td data-sort="{{ $b['bday']->format('Y-m-d') }}">{{ $b['bday']->format('D j M y') }}</td>
                            <td>{{ $b['bday']->year - $e->date_of_birth->year }}</td>
                            <td><span class="badge {{ $b['leaveBadge'] }}">{{ $b['leaveLabel'] }}</span></td>
                            <td>
                                <div class="rw-c">
                                    @if ($me->isHr() && ! $b['gift'])
                                        <select class="rw-sel" wire:model="rewardPick.{{ $e->id }}" aria-label="Reward for {{ $e->name }}">@foreach ($rewardChoices as $rc)<option value="{{ $rc }}">{{ $rc }}</option>@endforeach</select>
                                    @endif
                                    <span class="badge {{ $b['giftBadge'] }}">{{ $b['giftLabel'] }}</span>@if ($b['gift'] && $b['gift']->note) <span class="muted small">{{ $b['gift']->note }}</span>@endif
                                </div>
                            </td>
                            @if ($me->isHr())
                                <td><div class="acts">
                                    @if ($b['gift'])<button type="button" class="ibtn no" wire:click="undoGift({{ $e->id }})" wire:confirm="Mark the reward for {{ $e->name }} as not given?" data-tip="Undo — Mark As Not Given"><x-ic name="redo" :size="15" /></button>
                                    @else<button type="button" class="ibtn ok" wire:click="openGift({{ $e->id }})" data-tip="Mark Reward As Given"><x-ic name="check" :size="15" /></button>@endif
                                </div></td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="8" class="empty">No birthdays in this month</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @endif
        </div>
    @endif

    {{-- ===== request form ===== --}}
    @if ($requestOpen)
        <div class="ov" wire:key="request-modal"><form class="mdl wide" wire:submit="sendRequest">
            <div class="mh"><div class="mt"><h3>{{ $editing ? 'Edit Leave Request' : 'Apply Leave' }}</h3>@if ($editing)<div class="ms">{{ $editing->code }} · {{ $editing->employee->name }}</div>@endif</div><button type="button" class="ibtn" wire:click="$set('requestOpen', false)"><x-ic name="x" /></button></div>
            <div class="mb">
                @php $dots = ['Annual' => '#6b8fe8', 'Sick' => '#e98a8a', 'Unpaid' => '#a3adbd', 'Other' => '#a98ae8', 'Birthday' => '#e08fb5']; @endphp
                <div class="fld"><label>Leave Type</label>
                    <div class="tiles" style="grid-template-columns:repeat({{ count($types) }},minmax(0,1fr))">
                        @foreach ($types as $t)
                            <label class="tl2"><input type="radio" wire:model.live="rType" value="{{ $t }}"><span><b><i class="dot" style="background:{{ $dots[$t] }}"></i>{{ $t }}</b>@if ($t === 'Birthday')<small>{{ $birthdayDate?->format('M') }} Only</small>@endif</span></label>
                        @endforeach
                    </div>
                    @error('rType')<div class="ferr">{{ $message }}</div>@enderror</div>

                <div class="fld"><label>Duration</label>
                    <div class="tiles" style="grid-template-columns:repeat(3,minmax(0,1fr))">
                        <label class="tl2"><input type="radio" wire:model.live="rHalf" value=""><span><b>Full Day</b><small>{{ $rType === 'Birthday' ? 'One day' : 'One Or More Days' }}</small></span></label>
                        <label class="tl2"><input type="radio" wire:model.live="rHalf" value="AM"><span><b>Half Day</b><small>Morning</small></span></label>
                        <label class="tl2"><input type="radio" wire:model.live="rHalf" value="PM"><span><b>Half Day</b><small>Afternoon</small></span></label>
                    </div>
                    @error('rHalf')<div class="ferr">{{ $message }}</div>@enderror</div>

                @if ($rType !== 'Birthday')
                    <div class="row2">
                        <div class="fld"><label>{{ $rHalf ? 'Date' : 'From' }}</label><input type="date" wire:model.live="rFrom">@error('rFrom')<div class="ferr">{{ $message }}</div>@enderror</div>
                        @unless ($rHalf)<div class="fld"><label>To</label><input type="date" wire:model.live="rTo" min="{{ $rFrom }}">@error('rTo')<div class="ferr">{{ $message }}</div>@enderror</div>@endunless
                    </div>
                @else
                    <div class="note blue" style="margin-bottom:12px">Birthday leave is one day, set to your birthday ({{ $birthdayDate?->format('j M Y') }}).</div>
                @endif

                @if ($summary)
                    <div class="note blue" style="margin-bottom:12px"><x-ic name="calendar" :size="15" /> <span><b>{{ rtrim(rtrim(number_format($summary['days'], 1), '0'), '.') ?: '0' }} working {{ $summary['days'] == 1 ? 'day' : 'days' }}</b> · weekends and public holidays are skipped{{ $summary['left'] !== null ? ' · you have '.(rtrim(rtrim(number_format($summary['left'], 1), '0'), '.') ?: '0').' '.$rType.' '.($summary['left'] == 1 ? 'day' : 'days').' left this year' : '' }}</span></div>
                @endif

                @if ($rType === 'Annual' && ! $editing)
                    <label class="ackbox em" style="margin:0 0 10px"><input type="checkbox" wire:model.live="rEmergency"> <span><b>This Is An Emergency</b><small>Tick only if you cannot give the usual notice. A reason and a supporting document are required.</small></span></label>
                    @if ($rEmergency)
                        <div class="fld"><label>Supporting Document<span class="req" title="Required">*</span> <span class="muted small">· PDF Or Photo</span></label>
                            <input type="file" wire:model="rMc" accept=".pdf,.jpg,.jpeg,.png" style="height:auto;padding:8px">
                            <div wire:loading wire:target="rMc" class="muted small">Uploading…</div>@error('rMc')<div class="ferr">{{ $message }}</div>@enderror</div>
                        <p class="small muted" style="margin:0 0 10px">Annual leave is not emergency leave. It can only be granted with a valid reason, the supporting document, and your manager informed. Otherwise it may become unpaid leave.</p>
                    @endif
                @endif
                @if ($rType === 'Sick' && ! $editing)
                    <div class="fld"><label>Medical Certificate (MC)<span class="req" title="Required">*</span> <span class="muted small">· From A Panel Clinic, With Your Name On It</span></label>
                        <input type="file" wire:model="rMc" accept=".pdf,.jpg,.jpeg,.png" style="height:auto;padding:8px">
                        <div wire:loading wire:target="rMc" class="muted small">Uploading…</div>@error('rMc')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <label class="chk" style="margin:-4px 0 12px"><input type="checkbox" wire:model="rPanel"> <span class="small">This MC is from a panel clinic and bears my name</span></label>
                    <p class="small muted" style="margin:4px 0 10px">HR checks the MC. An MC that is not from a panel clinic, or does not bear your name, is not acceptable: the sick leave becomes unpaid leave.</p>
                @endif

                @if ($rType !== 'Birthday')
                    <div class="lv-to">{{ $editing ? 'Still waiting for '.\App\Support\Leave::firstApproverName($editing->employee).' to approve' : ($me->isCeo() ? 'Recorded straight away. The GM and HR will be notified.' : 'Sent to '.\App\Support\Leave::firstApproverName($me).' for approval') }}</div>
                    <div class="fld"><label>Reason{!! $rType !== 'Birthday' ? '<span class="req" title="Required">*</span>' : '' !!}</label><textarea wire:model="rReason" rows="2" placeholder="Short reason for your manager"></textarea>@error('rReason')<div class="ferr">{{ $message }}</div>@enderror</div>
                @endif
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="$set('requestOpen', false)">Cancel</button><button class="btn pri">{{ $editing ? 'Save Changes' : 'Send Request' }}</button></div>
        </form></div>
    @endif

    @if ($withdrawId)
        <div class="ov" wire:key="withdraw-modal"><form class="mdl" wire:submit="withdraw">
            <div class="mh"><div class="mt"><h3>Withdraw Annual Leave</h3><div class="ms">The person was absent without approval, so they are not entitled to this annual leave. It becomes unpaid leave.</div></div><button type="button" class="ibtn" wire:click="$set('withdrawId', null)"><x-ic name="x" /></button></div>
            <div class="mb"><div class="fld"><label>Reason<span class="req">*</span></label><textarea wire:model="withdrawNote" rows="3" maxlength="200" placeholder="For example: absent without approval on 12 Jan"></textarea>@error('withdrawNote')<div class="ferr">{{ $message }}</div>@enderror</div></div>
            <div class="mf"><button type="button" class="btn" wire:click="$set('withdrawId', null)">Cancel</button><button class="btn danger">Make It Unpaid</button></div>
        </form></div>
    @endif

    @if ($rejecting)
        <div class="ov" wire:key="reject-modal"><form class="mdl" wire:submit="reject">
            <div class="mh"><div class="mt"><h3>Reject {{ $rejecting === 'bulk' ? 'Requests' : 'Request' }}</h3></div><button type="button" class="ibtn" wire:click="$set('rejecting', null)"><x-ic name="x" /></button></div>
            <div class="mb">@if ($rejectRows->isNotEmpty())@include('livewire.leave.chips', ['rows' => $rejectRows])@endif<div class="fld"><label>Reason (Shown To The Employee)<span class="req">*</span></label><textarea wire:model="rejectNote" rows="2"></textarea>@error('rejectNote')<div class="ferr">{{ $message }}</div>@enderror</div></div>
            <div class="mf"><button type="button" class="btn" wire:click="$set('rejecting', null)">Cancel</button><button class="btn pri danger">Reject</button></div>
        </form></div>
    @endif

    @if ($mcNoFor)
        <div class="ov" wire:key="mcno-modal"><form class="mdl" wire:submit="saveMcNo">
            <div class="mh"><div class="mt"><h3>MC Not Acceptable</h3><div class="ms">Each sick leave becomes unpaid leave</div></div><button type="button" class="ibtn" wire:click="$set('mcNoFor', null)"><x-ic name="x" /></button></div>
            <div class="mb">
                @if ($mcRows->isNotEmpty())@include('livewire.leave.chips', ['rows' => $mcRows])@endif
                <div class="note" style="margin-bottom:12px"><x-ic name="alert" :size="14" /> <span>An MC from a non-panel clinic, or one that does not bear the employee's name, is not acceptable. This sick leave becomes <b>unpaid leave</b>.</span></div>
                <div class="fld"><label>Reason (Goes To The Audit History)<span class="req">*</span></label><textarea wire:model="mcNote" rows="2"></textarea>@error('mcNote')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="$set('mcNoFor', null)">Cancel</button><button class="btn pri danger">Mark Not Acceptable</button></div>
        </form></div>
    @endif

    @if ($bulkAsk)
        @php $bt = ['ok' => ['Approve', 'Approve All'], 'mcok' => ['Verify MC For', 'Verify All'], 'cancel' => ['Cancel', 'Cancel Requests']][$bulkAsk] ?? ['Confirm', 'Confirm']; @endphp
        <div class="ov" wire:key="bulk-modal"><div class="mdl">
            <div class="mh"><div class="mt"><h3>{{ $bt[0] }} {{ $bulkRows->count() }} Leave {{ $bulkRows->count() === 1 ? 'Request' : 'Requests' }}</h3>@if ($bulkAsk === 'mcok')<div class="ms">Each one is from a panel clinic and bears the employee's name</div>@endif</div><button type="button" class="ibtn" wire:click="$set('bulkAsk', null)"><x-ic name="x" /></button></div>
            <div class="mb">
                @include('livewire.leave.chips', ['rows' => $bulkRows])
                @if ($bulkLeft)<div class="note" style="margin-top:12px"><x-ic name="alert" :size="14" /> <span>{{ $bulkLeft }} selected {{ $bulkLeft === 1 ? 'row does' : 'rows do' }} not apply to this action and will be left out.</span></div>@endif
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="$set('bulkAsk', null)">Back</button><button type="button" class="btn pri {{ $bulkAsk === 'cancel' ? 'danger' : '' }}" wire:click="confirmBulk">{{ $bt[1] }}</button></div>
        </div></div>
    @endif

    @if ($giftPerson)
        <div class="ov" wire:key="gift-modal"><form class="mdl" wire:submit="saveGift">
            <div class="mh"><div class="mt"><h3>Birthday Reward</h3><div class="ms">{{ $giftPerson->name }} · {{ $bdMonthDate->format('F Y') }}</div></div><button type="button" class="ibtn" wire:click="$set('giftFor', null)"><x-ic name="x" /></button></div>
            <div class="mb"><div class="fld"><label>Reward<span class="req">*</span></label><select wire:model="giftReward">@foreach ($rewardChoices as $rc)<option>{{ $rc }}</option>@endforeach</select>@error('giftReward')<div class="ferr">{{ $message }}</div>@enderror</div><div class="fld"><label>Given On<span class="req">*</span></label><input type="date" wire:model="giftOn" max="{{ today()->format('Y-m-d') }}">@error('giftOn')<div class="ferr">{{ $message }}</div>@enderror</div><div class="fld"><label>Note (Optional)</label><input wire:model="giftNote" maxlength="120" placeholder="e.g. Handed over at the team lunch">@error('giftNote')<div class="ferr">{{ $message }}</div>@enderror</div></div>
            <div class="mf"><button type="button" class="btn" wire:click="$set('giftFor', null)">Cancel</button><button class="btn pri">Mark As Given</button></div>
        </form></div>
    @endif
</div>
