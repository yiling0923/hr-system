<div>
    <div style="margin-bottom:14px"><a class="btn sm" href="{{ route($me->seesAll() || $me->isHead() ? 'people' : 'dashboard') }}"><x-ic name="back" :size="15" />Back</a></div>

    <div class="card" style="margin-bottom:16px;display:flex;gap:18px;align-items:center;flex-wrap:wrap">
        <x-avatar :employee="$e" class="lg" />
        <div style="flex:1;min-width:200px">
            <h1 style="margin:0">{{ $e->name }} <span class="idc">{{ $e->code }}</span></h1>
            <div style="display:flex;gap:6px;margin:6px 0;flex-wrap:wrap">
                <span class="badge b-blue">{{ $e->level->value }}</span>
                <span class="badge {{ $e->status->badge() }}">{{ $e->status->value }}</span>
                <span class="badge b-grey">{{ $e->department->name }}</span>
                @if ($e->is_hr)<span class="badge b-teal">HR Admin</span>@endif
            </div>
        </div>
        @if ($editMode)
            <a class="btn pri" href="{{ route('people.edit', $e) }}"><x-ic name="edit" :size="15" />Edit Details</a>
        @endif
    </div>

    @if ($period)
        <div class="note blue" style="margin-bottom:16px">
            <b>{{ $e->status->value === 'Intern' ? "Internship ({$e->intern_months} months)" : ($e->status->value === 'Promotion probation' ? 'Promotion probation' : 'Probation') }}</b>:
            {{ $e->period_start?->format('j M y') }} → {{ $e->period_end->format('j M y') }}
            <span class="muted small">· {{ $e->period_end->isPast() ? 'ended '.$e->period_end->diffForHumans() : 'ends '.$e->period_end->diffForHumans() }}</span>
        </div>
    @endif

    <div class="tabs">
        <a class="{{ $tab === 'ov' ? 'on' : '' }}" wire:click="setTab('ov')">Overview</a>
        <a class="{{ $tab === 'hist' ? 'on' : '' }}" wire:click="setTab('hist')">Job History</a>
        @if ($canAudit)<a class="{{ $tab === 'au' ? 'on' : '' }}" wire:click="setTab('au')">Audit</a>@endif
    </div>

    @if ($tab === 'ov')
        <div class="grid g2">
            <div class="card">
                <h3>Details</h3>
                <dl class="kv">
                    <dt>Department</dt><dd>{{ $e->department->name }}</dd>
                    <dt>Team</dt><dd>{{ $e->team ?: '—' }}</dd>
                    <dt>Level</dt><dd><span class="badge b-blue">{{ $e->level->value }}</span></dd>
                    <dt>Reports To</dt>
                    <dd>@if ($e->manager)@if ($me->canView($e->manager))<a class="lnk" href="{{ route('people.show', $e->manager) }}">{{ $e->manager->name }}</a>@else{{ $e->manager->name }}@endif @else — @endif</dd>
                    <dt>Joined</dt><dd>{{ $e->joined_on?->format('j M Y') ?? '—' }}</dd>
                    <dt>Work E-mail</dt><dd>{{ $e->work_email ?: '' }}@unless ($e->work_email)<span class="muted">Not assigned yet</span>@endunless</dd>
                    <dt>Phone</dt><dd>{{ $e->phone ?: '—' }}</dd>
                </dl>
            </div>
            <div class="card">
                <h3>Sensitive</h3>
                @if ($sensitive)
                    <dl class="kv">
                        <dt>Monthly Salary</dt><dd>RM {{ $e->salaryRm() }} <span class="muted small">(demo)</span></dd>
                        <dt>{{ $e->idLabel() }}</dt><dd>{{ $e->id_number ?: '' }}@unless ($e->id_number)<span class="muted">Not recorded</span>@endunless</dd>
                        <dt>Nationality</dt><dd>{{ $e->nationality }}</dd>
                        <dt>Personal E-mail</dt><dd>{{ $e->personal_email ?: '' }}@unless ($e->personal_email)<span class="muted">Not collected</span>@endunless</dd>
                        <dt>Date Of Birth</dt>
                        <dd>@if ($e->date_of_birth){{ $e->date_of_birth->format('j F Y') }} <span class="muted small">(age {{ $e->age() }})</span>@else<span class="muted">—</span>@endif</dd>
                    </dl>
                @else
                    <p class="muted" style="display:flex;gap:8px;align-items:center;margin:0"><x-ic name="shield" :size="16" /> Salary, ID number and personal details are restricted to HR, the GM, the CEO and the person themselves.</p>
                @endif
            </div>
        </div>

        @if ($e->reports->isNotEmpty())
            <div class="card" style="margin-top:16px">
                <h3>Direct Reports <span class="muted small">({{ $e->reports->count() }})</span></h3>
                <div class="names" style="margin:0">
                    @foreach ($e->reports->sortBy('name') as $r)
                        @if ($me->canView($r))
                            <a class="chip" href="{{ route('people.show', $r) }}"><x-avatar :employee="$r" class="sm" />{{ $r->name }}</a>
                        @else
                            <span class="chip"><x-avatar :employee="$r" class="sm" />{{ $r->name }}</span>
                        @endif
                    @endforeach
                </div>
            </div>
        @endif
    @elseif ($tab === 'hist')
        <div class="card">
            <h3>Job History</h3>
            <div class="tl">
                @forelse ($history as $h)
                    <div><b>{{ $h->kind === 'salary' && ! $sensitive ? 'Salary changed' : $h->text }}</b><small>{{ $h->effective_on->format('j M y') }}</small></div>
                @empty
                    <p class="muted">No history yet.</p>
                @endforelse
            </div>
        </div>
    @elseif ($tab === 'au' && $canAudit)
        <div class="card">
            <h3>Audit History</h3>
            <div class="tw">
                <table>
                    <thead><tr><th>ID</th><th>Time</th><th>By</th><th>Action</th><th>Detail</th></tr></thead>
                    <tbody>
                    @forelse ($audit as $l)
                        <tr>
                            <td class="idc">AU-{{ str_pad($l->id, 4, '0', STR_PAD_LEFT) }}</td>
                            <td style="white-space:nowrap">{{ $l->created_at->format('j M y · H:i') }}</td>
                            <td>{{ $l->actor_name }}</td>
                            <td><span class="badge b-blue">{{ $l->action }}</span></td>
                            <td>{{ $l->detail ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="empty">No entries</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
