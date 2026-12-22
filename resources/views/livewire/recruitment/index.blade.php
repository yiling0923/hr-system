<div>
    <div class="top">
        <div>
            <h1>Recruitment</h1>
            <p class="sub">Openings, candidates and interviews. Hired candidates become employees and start onboarding automatically.</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            @if ($canAdd)<a class="btn pri" href="{{ route('candidates.create') }}"><x-ic name="userplus" :size="15" />Add Candidate</a>@endif
            @if ($canRaise)<button type="button" class="btn" wire:click="newOpening"><x-ic name="plus" :size="15" />New Opening</button>@endif
        </div>
    </div>

    <div class="grid g4" style="margin-bottom:16px">
        @foreach ($tiles as $label => $n)<x-tile><x-slot name="label">{{ $label }}</x-slot> {{ $n }}</x-tile>@endforeach
    </div>

    <div class="tabs">
        <a class="{{ $tab === 'candidates' ? 'on' : '' }}" wire:click="setTab('candidates')">Candidates</a>
        <a class="{{ $tab === 'openings' ? 'on' : '' }}" wire:click="setTab('openings')">Openings</a>
    </div>

    @php
        $rel = function ($v) {
            $mins = now()->diffInMinutes($v->starts_at, false);
            if ($mins <= 0) { return ['b-red', $mins > -120 ? 'starting now' : 'time passed']; }
            if ($mins <= 60) { return ['b-red', 'in '.max(1, (int) ceil($mins)).' min']; }
            if ($mins <= 1440) { return ['b-orange', 'in '.intdiv((int) $mins, 60).'h '.str_pad((string) ((int) $mins % 60), 2, '0', STR_PAD_LEFT).'m']; }
            $dd = (int) today()->diffInDays($v->starts_at->copy()->startOfDay(), false);
            return [$dd <= 3 ? 'b-blue' : 'b-grey', 'in '.$dd.' day'.($dd > 1 ? 's' : '')];
        };
    @endphp
    @if ($tab === 'candidates')
        <div class="chips" style="display:flex;gap:8px;margin-bottom:12px;flex-wrap:wrap">
            @foreach (['active' => 'Active Pipeline', 'hired' => 'Hired', 'rejected' => 'Rejected', 'all' => 'All'] as $k => $label)
                <span class="chp {{ $view === $k && ! $searching ? 'on' : '' }}" wire:click="$set('view', '{{ $k }}')">{{ $label }} <b>{{ $counts[$k] }}</b></span>
            @endforeach
            @if ($searching && $view !== 'all')<span class="small muted" style="align-self:center">Showing matches from all candidates</span>@endif
        </div>
        <div class="card">
            <div class="tb">
                <div class="sbx"><x-ic name="search" :size="17" /><input wire:model.live.debounce.250ms="search" placeholder="Search by name, ID, IC number or position…" autocomplete="off"></div>
                <div class="tbf">
                    <select wire:model.live="opening" class="{{ $opening ? 'act' : '' }}"><option value="">All Openings</option>@foreach ($openings as $o)<option value="{{ $o->id }}">{{ $o->title }}</option>@endforeach</select>
                    <select wire:model.live="dept" class="{{ $dept ? 'act' : '' }}"><option value="">All Departments</option>@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>
                    <select wire:model.live="stage" class="{{ $stage ? 'act' : '' }}"><option value="">All Stages</option>@foreach ($stages as $s)<option value="{{ $s->value }}">{{ $s->value }}</option>@endforeach</select>
                    <select wire:model.live="source" class="{{ $source ? 'act' : '' }}"><option value="">All Sources</option>@foreach ($sources as $s)<option value="{{ $s }}">{{ $s }}</option>@endforeach</select>
                    @if ($filtered)<button type="button" class="btn sm" wire:click="clearFilters"><x-ic name="x" :size="14" />Clear Filters</button>@endif
                    <span style="display:flex;gap:6px">
                        <button type="button" class="ibtn {{ $layout === 'list' ? 'ok' : '' }}" wire:click="setLayout('list')" data-tip="List View"><x-ic name="list" :size="15" /></button>
                        <button type="button" class="ibtn {{ $layout === 'board' ? 'ok' : '' }}" wire:click="setLayout('board')" data-tip="Board View"><x-ic name="cols" :size="15" /></button>
                    </span>
                    <span class="cnt">{{ $rows->count() }} {{ $rows->count() === 1 ? 'Candidate' : 'Candidates' }}</span>
                </div>
            </div>
            @if ($layout === 'board')
                <div class="board rb">
                    @foreach ($boardStages as $st)
                        @php $col = $rows->filter(fn ($c) => $c->stage === $st); @endphp
                        <div class="col" wire:key="col-{{ $st->value }}"><h4>{{ $st->value }}<span>{{ $col->count() }}</span></h4>
                            @foreach ($col as $c)
                                @php $next = $c->interviews->filter(fn ($i) => ! $i->result)->sortBy('starts_at')->first(); @endphp
                                <div class="kc" wire:key="kc{{ $c->id }}" wire:click="peekCandidate({{ $c->id }})"><b>{{ $c->name }}</b><div class="small muted">{{ $c->opening->title }}</div>@if ($next)<div class="small" style="margin-top:4px"><span class="badge {{ $rel($next)[0] }}">{{ $next->starts_at->format('j M · H:i') }}</span></div>@endif</div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            @else
            @if (count($selected))
                <div class="bulk"><b>{{ count($selected) }} selected</b>
                    <button type="button" class="btn danger sm" wire:click="openBulkReject"><x-ic name="x" :size="14" />Reject</button>
                    <button type="button" class="btn sm" wire:click="exportCsv"><x-ic name="download" :size="14" />Export CSV</button>
                    <button type="button" class="btn ghost sm" wire:click="clearSelection"><x-ic name="x" :size="14" />Clear</button></div>
            @endif
            <div class="tw">
                <table>
                    <thead><tr>@if ($bulkIds)<th style="width:36px"><input type="checkbox" class="cb" title="Select all" @checked(count($bulkIds) && ! array_diff($bulkIds, $selected)) wire:click="$set('selected', {{ ! array_diff($bulkIds, $selected) ? '[]' : json_encode($bulkIds) }})"></th>@endif<th>ID</th><th>Candidate</th><th>IC / Passport</th><th>Opening</th><th>Source</th><th>Stage</th><th>Next Interview</th><th>Applied</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($rows as $c)
                        @php
                            $next = $c->interviews->filter(fn ($i) => ! $i->result)->sortBy('starts_at')->first();
                            $manage = $me->canManageCandidate($c);
                        @endphp
                        <tr wire:key="c{{ $c->id }}" class="{{ in_array((string) $c->id, $selected, true) ? 'sel' : '' }}">
                            @if ($bulkIds)<td>@if (in_array((string) $c->id, $bulkIds, true))<input type="checkbox" class="cb" value="{{ $c->id }}" wire:model.live="selected">@endif</td>@endif
                            <td class="idc">{{ $c->code }}</td>
                            <td><a class="who" wire:click.prevent="peekCandidate({{ $c->id }})" href="{{ route('candidates.show', $c) }}"><x-avatar :employee="$c" /><b>{{ $c->name }}</b></a></td>
                            <td class="idc">{{ $manage ? ($c->id_number ?: '—') : \App\Support\IdNumber::mask($c->id_number) }}</td>
                            <td>{{ $c->opening->title }}</td>
                            <td>{{ $c->source }}</td>
                            <td><span class="badge {{ $c->stage->badge() }}">{{ $c->stage->value }}</span></td>
                            <td data-sort="{{ $next?->starts_at->format('Y-m-d H:i') }}">@if ($next)@php [$tone, $txt] = $rel($next); @endphp<span class="badge ivb {{ $tone }}">{{ $next->starts_at->format('j M · H:i') }}</span><div class="small muted" style="margin-top:3px">Round {{ $next->round }} · {{ $txt }}</div>@else <span class="muted">—</span> @endif</td>
                            <td style="white-space:nowrap" data-sort="{{ $c->applied_on->format('Y-m-d') }}">{{ $c->applied_on->format('j M y') }}</td>
                            <td><div class="acts"><a class="ibtn" href="{{ route('candidates.show', $c) }}" data-tip="View Candidate"><x-ic name="eye" :size="15" /></a></div></td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="empty">No candidates in this view</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @endif
        </div>
    @else
        <div class="card">
            <div class="tw">
                <table>
                    <thead><tr><th>ID</th><th>Title</th><th>Department</th><th>Level</th><th>Headcount</th><th>Hiring Manager</th><th>Candidates</th><th>Hired</th><th>Status</th><th>Requested By</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($openings as $o)
                        <tr wire:key="o{{ $o->id }}">
                            <td class="idc">{{ $o->code }}</td>
                            <td><b>{{ \App\Support\Text::title($o->title) }}</b></td>
                            <td>{{ $o->department->name }}</td>
                            <td><span class="badge b-blue">{{ $o->level }}</span></td>
                            <td>{{ $o->headcount }}</td>
                            <td>{{ $o->manager?->name ?? '—' }}</td>
                            <td>{{ $o->candidates_count }}</td>
                            <td>{{ $o->hiredCount() }}</td>
                            <td><span class="badge {{ $o->badge() }}">{{ $o->status }}</span>@if ($o->decision_note)<div class="muted small">{{ $o->decision_note }}</div>@endif</td>
                            <td>{{ $o->requester?->name ?? '—' }}</td>
                            <td><div class="acts">
                                @if ($o->status === 'Pending approval' && $me->canDecideOpening())
                                    <button type="button" class="ibtn ok" wire:click="approveOpening({{ $o->id }})" data-tip="Approve Opening"><x-ic name="check" :size="15" /></button>
                                    <button type="button" class="ibtn no" wire:click="askRejectOpening({{ $o->id }})" data-tip="Reject Opening"><x-ic name="x" :size="15" /></button>
                                @endif
                                @if (in_array($o->status, ['Open', 'Pending approval'], true) && ($me->seesAll() || $me->isHead()))
                                    <button type="button" class="ibtn no" wire:click="closeOpening({{ $o->id }})" wire:confirm="Close {{ $o->code }}? No more candidates can be added." data-tip="Close Opening"><x-ic name="lock" :size="15" /></button>
                                @endif
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="11" class="empty">No openings yet</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($openingForm)
        <div class="ov" wire:key="opening-modal">
            <form class="mdl" wire:submit="saveOpening">
                <div class="mh"><div class="mt"><h3>New Opening</h3></div><button type="button" class="ibtn" wire:click="$set('openingForm', false)"><x-ic name="x" /></button></div>
                <div class="mb">
                    <div class="lv-to">Sent to the GM or CEO for approval</div>
                    <div class="fld"><label>Job Title<span class="req">*</span></label><input wire:model="oTitle" maxlength="80">@error('oTitle')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="row2">
                        <div class="fld"><label>Department<span class="req">*</span></label>
                            <select wire:model.live="oDept">@if ($me->isHr())<option value="">Choose…</option>@endif @foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>@error('oDept')<div class="ferr">{{ $message }}</div>@enderror</div>
                        <div class="fld"><label>Level<span class="req">*</span></label><select wire:model="oLevel">@foreach ($levels as $l)<option value="{{ $l->value }}">{{ $l->value }}</option>@endforeach</select>@error('oLevel')<div class="ferr">{{ $message }}</div>@enderror</div>
                    </div>
                    <div class="row2">
                        <div class="fld"><label>Headcount<span class="req">*</span></label><input wire:model="oHeadcount" inputmode="numeric" maxlength="2">@error('oHeadcount')<div class="ferr">{{ $message }}</div>@enderror</div>
                        <div class="fld"><label>Reports To</label>
                            <select wire:model="oManager">@if ($managers->isEmpty())<option value="">Choose A Department First</option>@endif @foreach ($managers as $m)<option value="{{ $m->id }}">{{ $m->name }} · {{ $m->level->value }}</option>@endforeach</select></div>
                    </div>
                </div>
                <div class="mf"><button type="button" class="btn" wire:click="$set('openingForm', false)">Cancel</button><button class="btn pri">Send For Approval</button></div>
            </form>
        </div>
    @endif

    @if ($rejectingOpening)
        <div class="ov" wire:key="reject-opening">
            <form class="mdl" wire:submit="rejectOpening">
                <div class="mh"><div class="mt"><h3>Reject Opening</h3></div><button type="button" class="ibtn" wire:click="$set('rejectingOpening', null)"><x-ic name="x" /></button></div>
                <div class="mb"><div class="fld"><label>Reason (Shown To The Requester)<span class="req">*</span></label><textarea wire:model="rejectNote" rows="2"></textarea>@error('rejectNote')<div class="ferr">{{ $message }}</div>@enderror</div></div>
                <div class="mf"><button type="button" class="btn" wire:click="$set('rejectingOpening', null)">Cancel</button><button class="btn pri danger">Reject</button></div>
            </form>
        </div>
    @endif

    @if ($bulkRejecting)
        <div class="ov" wire:key="bulk-reject">
            <form class="mdl" wire:submit="bulkReject">
                <div class="mh"><div class="mt"><h3>Reject {{ count($selected) }} Candidates</h3></div><button type="button" class="ibtn" wire:click="$set('bulkRejecting', false)"><x-ic name="x" /></button></div>
                <div class="mb"><div class="fld"><label>Reason<span class="req">*</span></label><textarea wire:model="bulkReason" rows="2"></textarea>@error('bulkReason')<div class="ferr">{{ $message }}</div>@enderror</div></div>
                <div class="mf"><button type="button" class="btn" wire:click="$set('bulkRejecting', false)">Cancel</button><button class="btn pri danger">Reject All</button></div>
            </form>
        </div>
    @endif

    @if ($peekCand)
        @php
            $pc = $peekCand; $pm = $me->canManageCandidate($pc); $pn = $pc->interviews->filter(fn ($i) => ! $i->result)->sortBy('starts_at')->first();
            $flow = [\App\Enums\CandidateStage::Applied, \App\Enums\CandidateStage::Interview1, \App\Enums\CandidateStage::Reviewing, \App\Enums\CandidateStage::HireDecision, \App\Enums\CandidateStage::Offer, \App\Enums\CandidateStage::Hired];
            $pi = collect($flow)->search($pc->stage === \App\Enums\CandidateStage::Interview2 ? \App\Enums\CandidateStage::Interview1 : $pc->stage);
            $prej = $pc->stage === \App\Enums\CandidateStage::Rejected;
            $pi = $pi === false ? 0 : $pi;
        @endphp
        <div class="drawer anim" wire:key="drawer-{{ $pc->id }}">
            <div class="dh" style="display:flex;justify-content:space-between;align-items:center"><span class="idc">{{ $pc->code }}</span><span style="display:flex;gap:6px"><a class="ibtn" href="{{ route('candidates.show', $pc) }}" data-tip="Open Full Candidate Page"><x-ic name="ext" :size="15" /></a><button type="button" class="ibtn" wire:click="closePeek"><x-ic name="x" :size="15" /></button></span></div>
            <div class="dbody">
                <div class="dhd"><x-avatar :employee="$pc" class="lg" /><div><h2>{{ $pc->name }}</h2><div class="s">{{ $pc->opening->title }} · {{ $pc->opening->department->name }}</div></div></div>
                <div class="dbdg"><span class="badge {{ $pc->stage->badge() }}">{{ $pc->stage->value }}</span><span class="badge b-grey">{{ $pc->source }}</span></div>
                <div class="dtabs">@foreach (['ov' => 'Overview', 'iv' => 'Interviews', 'doc' => 'Resume'] as $k => $l)<a class="{{ $peekTab === $k ? 'on' : '' }}" wire:click="$set('peekTab', '{{ $k }}')">{{ $l }}</a>@endforeach</div>
                @if ($peekTab === 'ov')
                    <div class="dper"><div class="dtop2"><div class="big" style="font-size:24px">{{ $pc->stage->value }}</div><span class="k">{{ $prej ? 'Closed' : 'Step '.($pi + 1).' of 5' }}</span></div>
                        <div class="bar2 {{ $prej ? 'rd' : '' }}" style="margin:14px 0 8px"><i style="width:{{ $prej ? 100 : round(($pi + 1) / 5 * 100) }}%"></i></div>
                        <div class="dts"><span>Applied {{ $pc->applied_on->format('j M y') }}</span><span>{{ $pc->opening->title }}</span></div></div>
                    @if ($pn)
                        <div class="dnx"><x-ic name="alert" :size="16" /><div><b>Next interview · Round {{ $pn->round }}</b> — {{ $pn->starts_at->format('j M y') }} at {{ $pn->starts_at->format('H:i') }} ({{ $pn->mode }}) with {{ $pn->interviewers->pluck('name')->implode(', ') }}.</div></div>
                    @elseif ($pc->stage === \App\Enums\CandidateStage::Applied && $pm)
                        <div class="dnx"><x-ic name="alert" :size="16" /><div><b>Next step:</b> book the first interview, or reject.</div></div>
                    @elseif ($pc->stage === \App\Enums\CandidateStage::Reviewing && $pm)
                        <div class="dnx"><x-ic name="alert" :size="16" /><div><b>Reviewing:</b> read the scorecards, then book a 2nd interview (optional) or go to the hire decision.</div></div>
                    @elseif ($pc->stage === \App\Enums\CandidateStage::HireDecision && $pm)
                        <div class="dnx"><x-ic name="alert" :size="16" /><div><b>Decision needed:</b> make an offer, or reject.</div></div>
                    @elseif ($pc->stage === \App\Enums\CandidateStage::Offer && $pm)
                        <div class="dnx"><x-ic name="alert" :size="16" /><div><b>Offer sent:</b> waiting for the reply. Open the candidate to mark it accepted or declined.</div></div>
                    @endif
                    @if ($prej)<div class="dnx" style="background:rgba(220,38,38,.1);color:var(--red)"><x-ic name="x" :size="16" /><div><b>Rejected:</b> {{ $pc->reject_reason ?: '—' }}</div></div>@endif
                    <div class="dfg">
                        <div class="dfc"><div class="k">Source</div><div class="v">{{ $pc->source }}</div></div>
                        <div class="dfc"><div class="k">Notice</div><div class="v">{{ $pc->notice_period ?: '—' }}</div></div>
                        <div class="dfc"><div class="k">E-mail</div><div class="v">{{ $pc->email }}</div></div>
                        <div class="dfc"><div class="k">Phone</div><div class="v">{{ $pc->phone ?: '—' }}</div></div>
                    </div>
                    <div class="dsens"><div><div class="k">{{ $pc->idLabel() }}</div><b>{{ $pm ? $pc->id_number : \App\Support\IdNumber::mask($pc->id_number) }}</b></div><div><div class="k">Expected salary</div><b>{{ $pm ? ($pc->expected_salary_sen ? 'RM '.number_format($pc->expected_salary_sen / 100, 2) : '—') : 'Hidden' }}</b></div></div>
                @elseif ($peekTab === 'iv')
                    @forelse ($pc->interviews as $iv)
                        <div class="dper" style="margin-bottom:12px"><div class="dtop2"><b>Round {{ $iv->round }}</b><span class="badge {{ $iv->result === 'Passed' ? 'b-green' : ($iv->result === 'Rejected' ? 'b-red' : 'b-blue') }}">{{ $iv->result ?: 'Scheduled' }}</span></div>
                            <div class="small muted" style="margin-top:6px">{{ $iv->starts_at->format('j M y · H:i') }} · {{ $iv->mode }}<br>{{ $iv->interviewers->pluck('name')->implode(', ') }}</div>
                            <div class="small" style="margin-top:8px">@if ($iv->mode === 'Online')@if ($iv->link)<a class="lnk" href="{{ $iv->link }}" target="_blank" rel="noopener noreferrer">Join Meeting</a>@else<span class="muted">No meeting link yet</span>@endif @else{{ $iv->place ?: 'No location set' }}@endif</div>
                            @foreach ($iv->scorecards as $sc)@if ($pm || $sc->employee_id === $me->id)@include('livewire.recruitment._scorecard', ['sc' => $sc])@endif @endforeach
                        </div>
                    @empty<div class="empty">No interviews yet.</div>@endforelse
                @else
                    <div class="dlst"><div class="it"><span class="ico"><x-ic name="file" :size="16" /></span><div style="flex:1;min-width:0"><div class="v">Resume / CV</div><div class="k">{{ $pc->resume_name ?: 'No file' }}</div></div>@if ($pc->resume_path)<a class="ibtn" href="{{ route('candidates.resume', $pc) }}" target="_blank" rel="noopener" data-tip="Open"><x-ic name="download" :size="15" /></a>@endif</div></div>
                @endif
            </div>
            <div class="dfoot"><div class="row"><a class="btn pri" href="{{ route('candidates.show', $pc) }}"><x-ic name="ext" :size="15" />{{ $pm ? 'Open Candidate To Take Action' : 'Open Full Candidate Page' }}</a>@if ($pm)<a class="btn" href="{{ route('candidates.edit', $pc) }}"><x-ic name="edit" :size="15" />Edit</a>@endif</div></div>
        </div>
    @endif
</div>
