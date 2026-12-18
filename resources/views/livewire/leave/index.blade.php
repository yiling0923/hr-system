@php
    /** one table of requests, reused by "My Leave", "To Approve" and "Everyone" */
    $statusBadge = fn ($r) => '<span class="badge '.$r->badge().'">'.e($r->status).'</span>';
@endphp
<div>
    <div class="top">
        <div><h1>Leave</h1><p class="sub">Requests go to your manager. Weekends and public holidays are not counted.</p></div>
        <div><button type="button" class="btn pri" wire:click="openRequest"><x-ic name="plus" :size="15" />Request Leave</button></div>
    </div>

    <div class="grid g5" style="margin-bottom:16px">
        @foreach (['Annual', 'Sick', 'Other'] as $t)
            <x-tile><x-slot name="label">{{ $t }} Days Left (Of {{ $ent[$t] }}, Demo)</x-slot> {{ rtrim(rtrim(number_format($balances[$t], 1), '0'), '.') }}</x-tile>
        @endforeach
        <x-tile><x-slot name="label">Unpaid Days Taken</x-slot> {{ rtrim(rtrim(number_format($balances['Unpaid'], 1), '0'), '.') }}</x-tile>
        <x-tile><x-slot name="label">Birthday Leave{{ $me->date_of_birth ? ' · '.$me->date_of_birth->format('M').($birthdayLeft === null ? ($me->date_of_birth->month < today()->month ? ' (Ended)' : ' Only') : ' Only') : '' }}</x-slot> <span style="{{ $birthdayLeft === null ? 'color:var(--muted)' : '' }}">{{ $birthdayLeft === null ? '—' : rtrim(rtrim(number_format($birthdayLeft, 1), '0'), '.') }}</span></x-tile>
    </div>

    <div class="tabs">
        <a class="{{ $tab === 'my' ? 'on' : '' }}" wire:click="setTab('my')">My Leave</a>
        <a class="{{ $tab === 'calendar' ? 'on' : '' }}" wire:click="setTab('calendar')">Calendar</a>
        <a class="{{ $tab === 'approve' ? 'on' : '' }}" wire:click="setTab('approve')">To Approve @if ($approveCount)<span class="badge b-red">{{ $approveCount }}</span>@endif</a>
        @if ($canEveryone)<a class="{{ $tab === 'everyone' ? 'on' : '' }}" wire:click="setTab('everyone')">Everyone</a>@endif
        @if ($canBirthdays)<a class="{{ $tab === 'birthdays' ? 'on' : '' }}" wire:click="setTab('birthdays')">Birthdays</a>@endif
    </div>

    {{-- ===== bulk bar (To Approve and Everyone) ===== --}}
    @if ($selectedCount && in_array($tab, ['approve', 'everyone', 'my']))
        <div class="bulk">
            <b>{{ $selectedCount }} selected</b>
            <button type="button" class="btn pri sm" wire:click="bulk('ok')"><x-ic name="check" :size="14" />Approve</button>
            <button type="button" class="btn danger sm" wire:click="askReject('bulk')"><x-ic name="x" :size="14" />Reject</button>
            @if ($me->isHr())
                <button type="button" class="btn pri sm" wire:click="bulk('mcok')"><x-ic name="shield" :size="14" />Verify MC</button>
                <button type="button" class="btn danger sm" wire:click="bulk('mcno')"><x-ic name="alert" :size="14" />MC Not Acceptable</button>
            @endif
            <button type="button" class="btn danger sm" wire:click="bulk('cancel')"><x-ic name="trash" :size="14" />Cancel Requests</button>
            <button type="button" class="btn sm" wire:click="clearSelection"><x-ic name="x" :size="14" />Clear</button>
        </div>
    @endif

    @if ($tab === 'my')
        <div class="card">
            @include('livewire.leave.table', ['rows' => $mine, 'withEmp' => false, 'tick' => true])
        </div>

    @elseif ($tab === 'calendar')
        <div class="card">
            <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px">
                <button type="button" class="ibtn" wire:click="shiftMonth(-1)" data-tip="Previous Month"><x-ic name="back" :size="15" /></button>
                <h3 style="margin:0;min-width:160px;text-align:center">{{ $monthDate->format('F Y') }}</h3>
                <button type="button" class="ibtn" wire:click="shiftMonth(1)" data-tip="Next Month"><x-ic name="arrow" :size="15" /></button>
                <span class="muted small" style="margin-left:auto">Faded = waiting for approval</span>
            </div>
            <div style="display:grid;grid-template-columns:repeat(7,1fr);gap:1px;background:var(--line);border:1px solid var(--line);border-radius:12px;overflow:hidden">
                @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $dn)<div style="background:var(--soft,#f5f8fd);padding:6px 8px;font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:var(--muted)">{{ $dn }}</div>@endforeach
                @foreach ($weeks as $week)
                    @foreach ($week as $cell)
                        <div style="background:var(--card);min-height:92px;padding:6px 8px;{{ $cell['in'] ? '' : 'opacity:.45;' }}{{ $cell['weekend'] || $cell['holiday'] ? 'background:var(--soft,#f5f8fd);' : '' }}">
                            <div style="font-size:12px;font-weight:{{ $cell['date']->isToday() ? '700' : '500' }};{{ $cell['date']->isToday() ? 'color:var(--pri)' : 'color:var(--muted)' }}">{{ $cell['date']->day }}</div>
                            @if ($cell['holiday'])<div class="badge b-orange" style="margin-top:3px;white-space:normal">{{ $cell['holiday'] }}</div>@endif
                            @foreach ($cell['leave']->take(3) as $r)
                                <div class="small" style="margin-top:3px;padding:1px 6px;border-radius:6px;background:{{ $r->type === 'Sick' ? '#fde8e8' : ($r->type === 'Birthday' ? '#fce7f3' : '#e8efff') }};{{ $r->status === 'Pending' ? 'opacity:.55;' : '' }}white-space:nowrap;overflow:hidden;text-overflow:ellipsis" title="{{ $r->employee->name }} · {{ $r->type }}{{ $r->status === 'Pending' ? ' (pending)' : '' }}">{{ explode(' ', $r->employee->name)[0] }}{{ $r->half ? ' ½' : '' }}</div>
                            @endforeach
                            @if ($cell['leave']->count() > 3)<div class="small muted" style="margin-top:3px">+{{ $cell['leave']->count() - 3 }} more</div>@endif
                        </div>
                    @endforeach
                @endforeach
            </div>
        </div>

    @elseif ($tab === 'approve')
        @foreach ($notices as $n)
            <div class="note blue" style="margin-bottom:10px;display:flex;gap:10px;align-items:center;flex-wrap:wrap" wire:key="n{{ $n->id }}">
                <span><b>{{ $n->employee->name }}</b> is on {{ $n->type }} leave, {{ $n->from_on->format('j M') }}{{ $n->to_on->equalTo($n->from_on) ? '' : ' – '.$n->to_on->format('j M') }}. Recorded automatically.</span>
                <button type="button" class="btn sm" wire:click="acknowledge({{ $n->id }})">Acknowledge</button>
            </div>
        @endforeach
        <div class="card">
            @include('livewire.leave.table', ['rows' => $toApprove->concat($mcQueue), 'withEmp' => true, 'tick' => true, 'emptyText' => 'All caught up — nothing waiting for you.'])
        </div>

    @elseif ($tab === 'everyone' && $canEveryone)
        <div class="card">
            <div class="tb">
                <div class="sbx"><x-ic name="search" :size="17" /><input wire:model.live.debounce.250ms="search" placeholder="Search by employee, reason or request ID…" autocomplete="off"></div>
                <div class="tbf">
                    <select wire:model.live="type" class="{{ $type ? 'act' : '' }}"><option value="">All Leave Types</option>@foreach ($allTypes as $t)<option>{{ $t }}</option>@endforeach</select>
                    <select wire:model.live="status" class="{{ $status ? 'act' : '' }}"><option value="">All Statuses</option>@foreach (['Pending', 'Approved', 'Rejected', 'Cancelled'] as $s)<option>{{ $s }}</option>@endforeach</select>
                    <span class="cnt">{{ $everyone->count() }} {{ $everyone->count() === 1 ? 'Request' : 'Requests' }}</span>
                </div>
            </div>
            @include('livewire.leave.table', ['rows' => $everyone, 'withEmp' => true, 'tick' => true])
        </div>

    @elseif ($tab === 'birthdays' && $canBirthdays)
        <div class="card">
            <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px">
                <button type="button" class="ibtn" wire:click="shiftMonth(-1)"><x-ic name="back" :size="15" /></button>
                <h3 style="margin:0;min-width:160px;text-align:center">{{ $monthDate->format('F Y') }}</h3>
                <button type="button" class="ibtn" wire:click="shiftMonth(1)"><x-ic name="arrow" :size="15" /></button>
                <span class="muted small" style="margin-left:auto">RM 100 gift, handed over outside payroll. 1 paid birthday leave day in the birthday month.</span>
            </div>
            <div class="tw">
                <table>
                    <thead><tr><th>Name</th><th>Department</th><th>Birthday</th><th>Age</th><th>Birthday Leave</th><th>Gift</th>@if ($me->isHr())<th></th>@endif</tr></thead>
                    <tbody>
                    @forelse ($birthdays as $b)
                        @php $e = $b['e']; @endphp
                        <tr wire:key="b{{ $e->id }}">
                            <td><a class="who" href="{{ route('people.show', $e) }}"><x-avatar :employee="$e" /><b>{{ $e->name }}</b></a></td>
                            <td>{{ $e->department->name }}</td>
                            <td data-sort="{{ $b['bday']->format('Y-m-d') }}">{{ $b['bday']->format('j M') }}</td>
                            <td>{{ $b['bday']->year - $e->date_of_birth->year }}</td>
                            <td><span class="badge {{ ['Used' => 'b-green', 'Booked' => 'b-blue', 'Not used' => 'b-grey', 'Expired' => 'b-red'][$b['leave']] }}">{{ $b['leave'] }}</span></td>
                            <td><span class="badge {{ ['Given' => 'b-green', 'Pending' => 'b-grey', 'Overdue' => 'b-red'][$b['giftState']] }}">{{ $b['giftState'] }}</span>@if ($b['gift'])<div class="muted small">{{ $b['gift']->given_on->format('j M y') }}{{ $b['gift']->note ? ' · '.$b['gift']->note : '' }}</div>@endif</td>
                            @if ($me->isHr())
                                <td><div class="acts">
                                    @if ($b['gift'])<button type="button" class="ibtn no" wire:click="undoGift({{ $e->id }})" wire:confirm="Mark the gift for {{ $e->name }} as not given?" data-tip="Undo"><x-ic name="redo" :size="15" /></button>
                                    @else<button type="button" class="ibtn ok" wire:click="openGift({{ $e->id }})" data-tip="Mark Gift As Given"><x-ic name="heart" :size="15" /></button>@endif
                                </div></td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="7" class="empty">No birthdays in {{ $monthDate->format('F') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- ===== request form ===== --}}
    @if ($requestOpen)
        <div class="ov" wire:key="request-modal"><form class="mdl wide" wire:submit="sendRequest">
            <div class="mh"><div class="mt"><h3>Request Leave</h3><div class="ms">{{ $me->manager ? 'Sent to '.$me->manager->name.' for approval' : 'Recorded automatically' }}</div></div><button type="button" class="ibtn" wire:click="$set('requestOpen', false)"><x-ic name="x" /></button></div>
            <div class="mb">
                <div class="fld"><label>Leave Type</label>
                    <select wire:model.live="rType">@foreach ($types as $t)<option value="{{ $t }}">{{ $t }}{{ $t === 'Birthday' ? ' (1 day, '.$birthdayDate?->format('j M').')' : '' }}</option>@endforeach</select>
                    @error('rType')<div class="ferr">{{ $message }}</div>@enderror</div>

                @if ($rType !== 'Birthday')
                    <div class="fld"><label>Duration</label>
                        <select wire:model.live="rHalf"><option value="">Full day, or more</option><option value="AM">Half day — morning</option><option value="PM">Half day — afternoon</option></select>
                        @error('rHalf')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="row2">
                        <div class="fld"><label>{{ $rHalf ? 'Date' : 'From' }}</label><input type="date" wire:model.live="rFrom">@error('rFrom')<div class="ferr">{{ $message }}</div>@enderror</div>
                        @unless ($rHalf)<div class="fld"><label>To</label><input type="date" wire:model.live="rTo" min="{{ $rFrom }}">@error('rTo')<div class="ferr">{{ $message }}</div>@enderror</div>@endunless
                    </div>
                @else
                    <div class="note blue" style="margin-bottom:12px">Birthday leave is one day, set to your birthday ({{ $birthdayDate?->format('j M Y') }}). You can also take it as two half days.</div>
                    <div class="fld"><label>Duration</label><select wire:model.live="rHalf"><option value="">Full day</option><option value="AM">Half day — morning</option><option value="PM">Half day — afternoon</option></select>@error('rHalf')<div class="ferr">{{ $message }}</div>@enderror</div>
                @endif

                @if ($summary)
                    <div class="note blue" style="margin-bottom:12px"><x-ic name="calendar" :size="15" /> <span><b>{{ rtrim(rtrim(number_format($summary['days'], 1), '0'), '.') ?: '0' }} working {{ $summary['days'] == 1 ? 'day' : 'days' }}</b> · weekends and public holidays are skipped{{ $summary['left'] !== null ? ' · you have '.(rtrim(rtrim(number_format($summary['left'], 1), '0'), '.') ?: '0').' '.$rType.' '.($summary['left'] == 1 ? 'day' : 'days').' left this year' : '' }}</span></div>
                @endif

                @if ($rType === 'Sick')
                    <div class="fld"><label>Medical Certificate (MC)</label>
                        <input type="file" wire:model="rMc" accept=".pdf,.jpg,.jpeg,.png" style="height:auto;padding:8px">
                        <div wire:loading wire:target="rMc" class="muted small">Uploading…</div>@error('rMc')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <label class="chk"><input type="checkbox" wire:model="rPanel"> The MC is from a panel clinic</label>
                    <label class="chk"><input type="checkbox" wire:model="rBearsName"> The MC bears my name</label>
                    <p class="small muted" style="margin:4px 0 10px">HR checks the MC. An MC that is not from a panel clinic, or does not bear your name, is not acceptable: the sick leave becomes unpaid leave.</p>
                @endif

                @if ($rType !== 'Birthday')
                    <div class="fld"><label>Reason</label><textarea wire:model="rReason" rows="2" placeholder="Short reason for your manager"></textarea>@error('rReason')<div class="ferr">{{ $message }}</div>@enderror</div>
                @endif
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="$set('requestOpen', false)">Cancel</button><button class="btn pri">Send Request</button></div>
        </form></div>
    @endif

    @if ($rejecting)
        <div class="ov" wire:key="reject-modal"><form class="mdl" wire:submit="reject">
            <div class="mh"><div class="mt"><h3>Reject {{ $rejecting === 'bulk' ? 'Requests' : 'Request' }}</h3></div><button type="button" class="ibtn" wire:click="$set('rejecting', null)"><x-ic name="x" /></button></div>
            <div class="mb"><div class="fld"><label>Reason (Shown To The Employee)</label><textarea wire:model="rejectNote" rows="2"></textarea>@error('rejectNote')<div class="ferr">{{ $message }}</div>@enderror</div></div>
            <div class="mf"><button type="button" class="btn" wire:click="$set('rejecting', null)">Cancel</button><button class="btn pri danger">Reject</button></div>
        </form></div>
    @endif

    @if ($giftPerson)
        <div class="ov" wire:key="gift-modal"><form class="mdl" wire:submit="saveGift">
            <div class="mh"><div class="mt"><h3>Birthday Gift</h3><div class="ms">{{ $giftPerson->name }} · RM 100, outside payroll</div></div><button type="button" class="ibtn" wire:click="$set('giftFor', null)"><x-ic name="x" /></button></div>
            <div class="mb"><div class="fld"><label>Note (Optional)</label><input wire:model="giftNote" maxlength="120" placeholder="e.g. Handed over at the team lunch">@error('giftNote')<div class="ferr">{{ $message }}</div>@enderror</div></div>
            <div class="mf"><button type="button" class="btn" wire:click="$set('giftFor', null)">Cancel</button><button class="btn pri">Mark As Given</button></div>
        </form></div>
    @endif
</div>
