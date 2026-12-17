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
        @foreach ($tiles as $label => $n)<div class="card stat"><b>{{ $n }}</b><span>{{ $label }}</span></div>@endforeach
    </div>

    <div class="tabs">
        <a class="{{ $tab === 'candidates' ? 'on' : '' }}" wire:click="setTab('candidates')">Candidates</a>
        <a class="{{ $tab === 'openings' ? 'on' : '' }}" wire:click="setTab('openings')">Openings</a>
    </div>

    @if ($tab === 'candidates')
        <div class="chips" style="display:flex;gap:8px;margin-bottom:12px;flex-wrap:wrap">
            @foreach (['active' => 'Active Pipeline', 'hired' => 'Hired', 'rejected' => 'Rejected', 'all' => 'All'] as $k => $label)
                <span class="chp {{ $view === $k ? 'on' : '' }}" wire:click="$set('view', '{{ $k }}')">{{ $label }} <b>{{ $counts[$k] }}</b></span>
            @endforeach
        </div>
        <div class="card">
            <div class="tb">
                <div class="sbx"><x-ic name="search" :size="17" /><input wire:model.live.debounce.250ms="search" placeholder="Search by name, ID, e-mail or position…" autocomplete="off"></div>
                <div class="tbf">
                    <select wire:model.live="opening" class="{{ $opening ? 'act' : '' }}"><option value="">All Openings</option>@foreach ($openings as $o)<option value="{{ $o->id }}">{{ $o->title }}</option>@endforeach</select>
                    <select wire:model.live="stage" class="{{ $stage ? 'act' : '' }}"><option value="">All Stages</option>@foreach ($stages as $s)<option value="{{ $s->value }}">{{ $s->value }}</option>@endforeach</select>
                    <select wire:model.live="source" class="{{ $source ? 'act' : '' }}"><option value="">All Sources</option>@foreach ($sources as $s)<option value="{{ $s }}">{{ $s }}</option>@endforeach</select>
                    @if ($filtered)<button type="button" class="btn sm" wire:click="clearFilters"><x-ic name="x" :size="14" />Clear Filters</button>@endif
                    <span class="cnt">{{ $rows->count() }} {{ $rows->count() === 1 ? 'Candidate' : 'Candidates' }}</span>
                </div>
            </div>
            <div class="tw">
                <table>
                    <thead><tr><th>ID</th><th>Candidate</th><th>IC / Passport</th><th>Opening</th><th>Source</th><th>Stage</th><th>Next Interview</th><th>Applied</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($rows as $c)
                        @php
                            $next = $c->interviews->filter(fn ($i) => ! $i->result)->sortBy('starts_at')->first();
                            $manage = $me->canManageCandidate($c);
                        @endphp
                        <tr wire:key="c{{ $c->id }}">
                            <td class="idc">{{ $c->code }}</td>
                            <td><a class="who" href="{{ route('candidates.show', $c) }}"><x-avatar :employee="$c" /><b>{{ $c->name }}</b></a></td>
                            <td class="idc">{{ $manage ? ($c->id_number ?: '—') : \App\Support\IdNumber::mask($c->id_number) }}</td>
                            <td>{{ $c->opening->title }}</td>
                            <td>{{ $c->source }}</td>
                            <td><span class="badge {{ $c->stage->badge() }}">{{ $c->stage->value }}</span></td>
                            <td data-sort="{{ $next?->starts_at->format('Y-m-d') }}">@if ($next)<span class="badge {{ $next->starts_at->isPast() ? 'b-red' : ($next->starts_at->diffInHours(now()) < 1 ? 'b-orange' : 'b-grey') }}">R{{ $next->round }} · {{ $next->starts_at->format('j M · H:i') }}</span>@else — @endif</td>
                            <td style="white-space:nowrap" data-sort="{{ $c->applied_on->format('Y-m-d') }}">{{ $c->applied_on->format('j M y') }}</td>
                            <td><div class="acts"><a class="ibtn" href="{{ route('candidates.show', $c) }}" data-tip="View Candidate"><x-ic name="eye" :size="15" /></a></div></td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="empty">No candidates in this view</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @else
        <div class="card">
            <div class="tw">
                <table>
                    <thead><tr><th>ID</th><th>Title</th><th>Department</th><th>Level</th><th>Headcount</th><th>Hired</th><th>Reports To</th><th>Status</th><th>Requested By</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($openings as $o)
                        <tr wire:key="o{{ $o->id }}">
                            <td class="idc">{{ $o->code }}</td>
                            <td><b>{{ $o->title }}</b></td>
                            <td>{{ $o->department->name }}</td>
                            <td><span class="badge b-blue">{{ $o->level }}</span></td>
                            <td>{{ $o->headcount }}</td>
                            <td>{{ $o->hiredCount() }}</td>
                            <td>{{ $o->manager?->name ?? '—' }}</td>
                            <td><span class="badge {{ $o->badge() }}">{{ $o->status }}</span>@if ($o->decision_note)<div class="muted small">{{ $o->decision_note }}</div>@endif</td>
                            <td>{{ $o->requester?->name ?? '—' }}</td>
                            <td><div class="acts">
                                @if ($o->status === 'Pending approval' && $me->canDecideOpening())
                                    <button type="button" class="ibtn ok" wire:click="approveOpening({{ $o->id }})" data-tip="Approve Opening"><x-ic name="check" :size="15" /></button>
                                    <button type="button" class="ibtn no" wire:click="askRejectOpening({{ $o->id }})" data-tip="Reject Opening"><x-ic name="x" :size="15" /></button>
                                @elseif ($o->status === 'Open' && ($me->seesAll() || $me->isHead()))
                                    <button type="button" class="ibtn no" wire:click="closeOpening({{ $o->id }})" wire:confirm="Close {{ $o->code }}? No more candidates can be added." data-tip="Close Opening"><x-ic name="lock" :size="15" /></button>
                                @endif
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="empty">No openings yet</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($openingForm)
        <div class="ov" wire:key="opening-modal">
            <form class="mdl" wire:submit="saveOpening">
                <div class="mh"><div class="mt"><h3>New Opening</h3><div class="ms">Sent to the GM or CEO for approval</div></div><button type="button" class="ibtn" wire:click="$set('openingForm', false)"><x-ic name="x" /></button></div>
                <div class="mb">
                    <div class="fld"><label>Job Title</label><input wire:model="oTitle" maxlength="80">@error('oTitle')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="row2">
                        <div class="fld"><label>Department</label>
                            <select wire:model.live="oDept">@if ($me->isHr())<option value="">Choose…</option>@endif @foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>@error('oDept')<div class="ferr">{{ $message }}</div>@enderror</div>
                        <div class="fld"><label>Level</label><select wire:model="oLevel">@foreach ($levels as $l)<option value="{{ $l->value }}">{{ $l->value }}</option>@endforeach</select>@error('oLevel')<div class="ferr">{{ $message }}</div>@enderror</div>
                    </div>
                    <div class="row2">
                        <div class="fld"><label>Headcount</label><input wire:model="oHeadcount" inputmode="numeric" maxlength="2">@error('oHeadcount')<div class="ferr">{{ $message }}</div>@enderror</div>
                        <div class="fld"><label>Reports To</label>
                            <select wire:model="oManager"><option value="">Head Of Department (Or GM)</option>@foreach ($managers as $m)<option value="{{ $m->id }}">{{ $m->name }} · {{ $m->level->value }}</option>@endforeach</select></div>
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
                <div class="mb"><div class="fld"><label>Reason (Shown To The Requester)</label><textarea wire:model="rejectNote" rows="2"></textarea>@error('rejectNote')<div class="ferr">{{ $message }}</div>@enderror</div></div>
                <div class="mf"><button type="button" class="btn" wire:click="$set('rejectingOpening', null)">Cancel</button><button class="btn pri danger">Reject</button></div>
            </form>
        </div>
    @endif
</div>
