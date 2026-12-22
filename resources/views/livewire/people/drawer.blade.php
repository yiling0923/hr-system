<div>
@if ($e)
    <div class="dov" wire:click="close"></div>
    <aside class="drawer anim" wire:key="drawer-{{ $e->id }}">
        <div class="dh"><span class="idc">{{ $e->code }}</span><div class="l">
            @if ($full)<a class="ibtn" href="{{ route('people.show', $e) }}" data-tip="Open Full Profile"><x-ic name="ext" :size="15" /></a>@endif
            <button type="button" class="ibtn" wire:click="close" data-tip="Close"><x-ic name="x" :size="15" /></button></div></div>
        @if (! $full)
            <div class="dbody">
                <div class="dhd"><x-avatar :employee="$e" class="lg" /><div><h2>{{ $e->name }}</h2><div class="s">{{ $e->department->name }}</div></div></div>
                <div class="dbdg"><span class="badge b-blue">{{ $e->level->value }}</span></div>
                <div class="dfg"><div class="dfc wide"><div class="k"><x-ic name="mail" :size="12" />Work E-mail</div><div class="v">{{ $e->work_email ?: 'Not assigned yet' }}</div></div><div class="dfc wide"><div class="k"><x-ic name="users" :size="12" />Reports To</div><div class="v">{{ $e->manager?->name ?? '—' }}</div></div></div>
                <p class="small muted">Limited view. Full profiles are visible to HR, leadership and the department head.</p>
            </div>
        @else
            @php
                $st = $e->status->value;
                $prob = in_array($st, ['Probation', 'Promotion probation'], true);
                $inPeriod = $e->period_end && in_array($st, ['Intern', 'Probation', 'Promotion probation'], true);
            @endphp
            <div class="dbody">
                <div class="dhd"><x-avatar :employee="$e" class="lg" /><div><h2>{{ $e->name }}</h2><div class="s">{{ $e->department->name }}@if ($e->manager) · Reports to {{ $e->manager->name }}@endif</div></div></div>
                <div class="dbdg">
                    <span class="badge {{ $e->status->badge() }}">{{ $st === 'Intern' && $e->intern_months ? 'Intern · '.$e->intern_months.' months' : $st }}</span>
                    @unless ($st === 'Intern' && $e->level->value === 'Intern')<span class="badge b-blue">{{ $e->level->value }}</span>@endunless
                    @if ($e->prev_level)<span class="badge b-grey">was {{ $e->prev_level }}</span>@endif
                    @if ($sameName->isNotEmpty())<span class="badge b-amber">Same name as {{ $sameName->pluck('code')->join(', ') }}</span>@endif
                </div>
                <div class="dtabs">
                    @foreach (['ov' => 'Overview', 'act' => 'Activity', 'lv' => 'Leave'] + ($canDocs ? ['doc' => 'Documents'] : []) as $k => $l)<a class="{{ $tab === $k ? 'on' : '' }}" wire:click="setTab('{{ $k }}')">{{ $l }}</a>@endforeach
                </div>

                @if ($tab === 'ov')
                    @if ($inPeriod)
                        @php $tot = max(1, $e->period_start->diffInDays($e->period_end)); $used = min($tot, max(0, (int) $e->period_start->diffInDays(today()))); $left = (int) today()->diffInDays($e->period_end, false); $ext = $e->extensions()->count(); @endphp
                        <div class="dper"><div class="dtop2"><div class="big">{{ abs($left) }}<small>{{ $left < 0 ? 'days overdue' : 'days left' }}</small></div><span class="k">{{ $e->period_start->format('j M y') }} → {{ $e->period_end->format('j M y') }}</span></div>
                            <div class="bar2 {{ $left <= 14 ? 'rd' : ($left <= 30 ? 'am' : '') }}" style="margin:14px 0 8px"><i style="width:{{ round($used / $tot * 100) }}%"></i></div>
                            <div class="dts"><span>Day {{ $used }} of {{ $tot }}</span><span>{{ $ext ? "Extended {$ext}×" : 'No extensions yet' }}</span></div></div>
                        @if ($canDecide)<div class="dnx"><x-ic name="alert" :size="16" /><div><b>Decision needed by {{ $e->period_end->format('j M y') }}.</b> {{ $st === 'Intern' ? 'Convert to probation, or end the internship.' : ($st === 'Promotion probation' ? 'Confirm the promotion, extend, or return to '.$e->prev_level.'.' : 'Confirm, extend, or mark as not passed.') }}</div></div>@endif
                    @endif
                    @if ($st === 'Active')
                        <div class="dlst"><div class="it"><span class="ico"><x-ic name="clock" :size="16" /></span><div><div class="k">With The Company</div><div class="v">{{ $tenure ?? '—' }}</div></div></div>
                            <div class="it"><span class="ico"><x-ic name="calendar" :size="16" /></span><div><div class="k">Annual Leave Left</div><div class="v">{{ rtrim(rtrim(number_format(\App\Support\Leave::left($e, 'Annual') ?? 0, 1), '0'), '.') ?: '0' }} of {{ config('hr.leave.entitlement.Annual') }} days</div></div></div></div>
                    @endif
                    <div class="dfg" style="margin-top:{{ $st === 'Active' ? '8px' : '0' }}">
                        <div class="dfc"><div class="k"><x-ic name="calendar" :size="12" />Joined</div><div class="v">{{ $e->joined_on?->format('j M y') ?? '—' }}</div></div>
                        <div class="dfc"><div class="k"><x-ic name="users" :size="12" />Team</div><div class="v">{{ $e->team ?: '—' }}</div></div>
                        <div class="dfc wide"><div class="k"><x-ic name="mail" :size="12" />E-mail</div><div class="v">{{ $e->work_email ?: 'Not assigned yet' }}</div></div>
                        <div class="dfc wide"><div class="k"><x-ic name="phone" :size="12" />Phone</div><div class="v">{{ $e->phone ?: '—' }}</div></div>
                    </div>
                    @if ($sensitive)
                        <div class="dsens"><div><div class="k">Salary</div><b>{{ $reveal ? 'RM '.$e->salaryRm() : '••••••' }}</b></div><div><div class="k">{{ $e->idLabel() }}</div><b>{{ $reveal ? ($e->id_number ?: 'Not recorded') : '••••••' }}</b></div>
                            <button type="button" class="rv" wire:click="toggleReveal"><x-ic name="eye" :size="14" />{{ $reveal ? 'Hide' : 'Show' }}</button></div>
                    @else
                        <div class="dsens"><div><div class="k">Salary · ID Number</div><b style="letter-spacing:0"><x-ic name="shield" :size="13" /> Restricted</b></div></div>
                    @endif
                    <div class="dmini">Recent Activity</div>
                    <div class="dtl">@forelse ($recent as $h)<div><b>{{ $h->kind === 'salary' && ! $sensitive ? 'Salary changed' : $h->text }}</b><small>{{ $h->effective_on->format('j M y') }}</small></div>@empty<div class="muted small">No activity yet.</div>@endforelse</div>
                @elseif ($tab === 'act')
                    <div class="dtl">@forelse ($recent as $h)<div><b>{{ $h->kind === 'salary' && ! $sensitive ? 'Salary changed' : $h->text }}</b><small>{{ $h->effective_on->format('j M y') }}</small></div>@empty<div class="empty">No activity yet.</div>@endforelse</div>
                @elseif ($tab === 'lv')
                    <div class="dfg">@foreach ($balances as $t => $n)<div class="dfc"><div class="k"><x-ic name="calendar" :size="12" />{{ $t }}</div><div class="v">{{ $n === null ? '—' : rtrim(rtrim(number_format($n, 1), '0'), '.').' / '.rtrim(rtrim(number_format(\App\Support\Leave::entitlement($e, $t) ?? 0, 1), '0'), '.').' left' }}</div></div>@endforeach</div>
                    @if ($leaves->isNotEmpty())
                        <div class="dlst">@foreach ($leaves as $r)<div class="it"><div style="flex:1"><div class="v">{{ $r->from_on->format('j M y') }}@if ($r->to_on->ne($r->from_on)) – {{ $r->to_on->format('j M y') }}@endif</div><div class="k">{{ $r->type }} · {{ rtrim(rtrim(number_format($r->days, 1), '0'), '.') }} {{ $r->days == 1 ? 'day' : 'days' }}@if ($r->reason) · {{ $r->reasonTitle() }}@endif</div></div><span class="badge {{ $r->badge() }}">{{ $r->status }}</span></div>@endforeach</div>
                    @else<div class="empty">No leave requests.</div>@endif
                @else
                    @if ($docs->isNotEmpty())
                        <div class="dlst">@foreach ($docs as $d)<div class="it"><span class="ico"><x-ic name="file" :size="16" /></span><div style="flex:1;min-width:0"><div class="v">{{ $d->type }}</div><div class="k">{{ $d->file_name }}</div></div>@if ($d->expiry())<span class="badge {{ $d->expiry() === 'expired' ? 'b-red' : 'b-amber' }}">{{ $d->expiry() === 'expired' ? 'Expired' : 'Expires soon' }}</span>@endif<a class="ibtn" href="{{ route('documents.file', $d) }}" data-tip="Download"><x-ic name="download" :size="15" /></a></div>@endforeach</div>
                    @else<div class="empty">No documents.</div>@endif
                @endif
            </div>
            <div class="dfoot">
                @if ($canDecide && $st === 'Intern')
                    <div class="row"><button type="button" class="btn pri" wire:click="openLc('convert')"><x-ic name="up" :size="15" />Convert To Probation</button></div>
                    <div class="row"><button type="button" class="btn danger" wire:click="openLc('endintern')">End Internship</button><button type="button" class="btn more" wire:click="toggleMenu"><x-ic name="more" :size="18" /></button></div>
                @elseif ($canDecide && $prob)
                    <div class="row"><button type="button" class="btn pri" wire:click="openLc('confirm')"><x-ic name="check" :size="15" />Confirm</button><button type="button" class="btn" wire:click="openLc('extend')"><x-ic name="redo" :size="15" />Extend</button></div>
                    <div class="row"><button type="button" class="btn danger" wire:click="openLc('notpassed')">Not Passed</button><button type="button" class="btn more" wire:click="toggleMenu"><x-ic name="more" :size="18" /></button></div>
                @elseif ($canPromote)
                    <div class="row"><a class="btn pri" href="{{ route('people.show', $e) }}"><x-ic name="up" :size="15" />Promote</a></div>
                    <div class="row"><a class="btn" href="{{ route('people.edit', $e) }}"><x-ic name="edit" :size="15" />Edit Details</a><a class="btn danger" href="{{ route('people.show', $e) }}">Start Exit</a></div>
                @elseif ($adm && $st === 'Active')
                    <div class="row"><a class="btn" href="{{ route('people.edit', $e) }}"><x-ic name="edit" :size="15" />Edit Details</a><a class="btn danger" href="{{ route('people.show', $e) }}">Start Exit</a></div>
                @else
                    <div class="row"><a class="btn pri" href="{{ route('people.show', $e) }}"><x-ic name="ext" :size="15" />Open Full Profile</a></div>
                @endif
                @if ($menu)
                    <div class="dmenu" wire:click="toggleMenu">
                        @if ($adm)<a href="{{ route('people.edit', $e) }}"><x-ic name="edit" :size="15" />Edit Details</a>@endif
                        @if ($canExit && $adm)<a class="dg" href="{{ route('people.show', $e) }}"><x-ic name="logout" :size="15" />Start Exit</a>@endif
                        <a href="{{ route('people.show', $e) }}"><x-ic name="ext" :size="15" />Full Profile</a>
                    </div>
                @endif
            </div>
        @endif
    </aside>
    @include('livewire.people._lifecycle-modals')
@endif
</div>
