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
                @if ($sameName->isNotEmpty())<span class="badge b-amber">Same name as {{ $sameName->pluck('code')->join(', ') }}</span>@endif
            </div>
        </div>
        @php
            $st = $e->status->value;
            $prob = in_array($st, ['Probation', 'Promotion probation'], true);
            $hasMenu = ($canDecide && ($st === 'Intern' || $prob)) || $canInvite || $canCancelExit || $canExit || $editMode;
        @endphp
        <div class="hact">
            @if ($canDecide && $st === 'Intern')<button type="button" class="btn pri" wire:click="openLc('convert')"><x-ic name="up" :size="15" />Convert To Probation</button>@endif
            @if ($canDecide && $prob)
                <button type="button" class="btn pri" wire:click="openLc('confirm')"><x-ic name="check" :size="15" />Confirm</button>
                <button type="button" class="btn" wire:click="openLc('extend')"><x-ic name="redo" :size="15" />Extend</button>
            @endif
            @if ($canPromote)<button type="button" class="btn pri" wire:click="openPromote"><x-ic name="trend" :size="15" />Promote</button>@endif
            @if ($hasMenu)
                <button type="button" class="btn more" wire:click="toggleMenu" title="More"><x-ic name="more" :size="18" /></button>
                @if ($menu)
                    <div class="dmenu" wire:click.outside="toggleMenu" wire:click="toggleMenu">
                        @if ($editMode)<a href="{{ route('people.edit', $e) }}"><x-ic name="edit" :size="15" />Edit Details</a>@endif
                        @if ($canInvite)<a wire:click="inviteLogin" wire:confirm="Send {{ $e->name }} a link to choose a password?"><x-ic name="mail" :size="15" />{{ $e->user ? 'Send Login Link' : 'Invite To Sign In' }}</a>@endif
                        @if ($canCancelExit)<a wire:click="cancelExit" wire:confirm="Cancel the exit and keep {{ $e->name }}?"><x-ic name="redo" :size="15" />Cancel Exit</a>@endif
                        @if ($canDecide && $prob)<a class="dg" wire:click="openLc('notpassed')"><x-ic name="x" :size="15" />Not Passed</a>@endif
                        @if ($canDecide && $st === 'Intern')<a class="dg" wire:click="openLc('endintern')"><x-ic name="logout" :size="15" />End Internship</a>@endif
                        @if ($canExit && ! ($canDecide && $st === 'Intern'))<a class="dg" wire:click="openExit"><x-ic name="logout" :size="15" />Start Exit</a>@endif
                    </div>
                @endif
            @endif
        </div>
    </div>

    @if ($e->status === \App\Enums\EmploymentStatus::Exiting && $e->last_working_day)
        <div class="note" style="margin-bottom:16px"><b>Leaving:</b> last working day {{ $e->last_working_day->format('j M Y') }}@if ($e->exit) · {{ $e->exit->reason }}@endif</div>
    @endif
    <div class="card" style="margin-bottom:16px">
        <h3>Lifecycle</h3>
        <div class="lc">@foreach ($steps as $i => $x)<div class="st {{ $x['st'] }}"><i>@if ($x['st'] === 'd')<x-ic name="check" :size="14" />@elseif ($x['st'] === 'x')<x-ic name="x" :size="14" />@else{{ $i + 1 }}@endif</i><b>{{ $x['t'] }}</b><small>{{ $x['s'] }}</small></div>@endforeach</div>
        @if ($period)
            @php $tot = max(1, $e->period_start->diffInDays($e->period_end)); $used = min($tot, max(0, (int) $e->period_start->diffInDays(today()))); $left = (int) today()->diffInDays($e->period_end, false); @endphp
            <div class="bar2 {{ $left <= 14 ? 'rd' : ($left <= 30 ? 'am' : '') }}" style="margin-top:14px"><i style="width:{{ round($used / $tot * 100) }}%"></i></div>
            <small class="muted">Day {{ $used }} of {{ $tot }} · @if ($e->extensions->isNotEmpty())original end {{ ($e->extensions->sortBy('id')->first()->from_on ?? $e->period_end)->format('j M y') }} → extended to {{ $e->period_end->format('j M y') }}@else ends {{ $e->period_end->format('j M y') }}@endif @if ($e->status->value === 'Promotion probation' && $e->prev_level) · if not passed, returns to {{ $e->prev_level }} and stays in the company @endif</small>
        @endif
    </div>

    <div class="tabs">
        <a class="{{ $tab === 'ov' ? 'on' : '' }}" wire:click="setTab('ov')">Overview</a>
        <a class="{{ $tab === 'hist' ? 'on' : '' }}" wire:click="setTab('hist')">Job History</a>
        <a class="{{ $tab === 'lv' ? 'on' : '' }}" wire:click="setTab('lv')">Leave</a>
        @if ($canDocs)<a class="{{ $tab === 'doc' ? 'on' : '' }}" wire:click="setTab('doc')">Documents</a>@endif
        @if ($canApp)<a class="{{ $tab === 'app' ? 'on' : '' }}" wire:click="setTab('app')">Application</a>@endif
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
                        @php $d = $e->details; @endphp
                        <dt>EPF No.</dt><dd>{{ $d?->epf_no ?: '' }}@unless ($d?->epf_no)<span class="muted">{{ $d?->epf_pending ? 'Not yet registered' : 'Not collected' }}</span>@endunless</dd>
                        <dt>SOCSO No.</dt><dd>{{ $e->id_type === 'ic' && $e->id_number ? $e->id_number : '—' }}</dd>
                        <dt>Income Tax No.</dt><dd>{{ $d?->tax_no ?: '' }}@unless ($d?->tax_no)<span class="muted">{{ $d?->tax_pending ? 'Not yet registered' : 'Not collected' }}</span>@endunless</dd>
                        <dt>Marital Status</dt><dd>{{ $d?->marital_status ?: '—' }}@if ($d?->marital_status === 'Married') · {{ $d->children }} {{ $d->children == 1 ? 'child' : 'children' }} · spouse {{ $d->spouse_works ? 'working' : 'not working' }}@endif</dd>
                        <dt>Bank</dt><dd>{{ $d?->bank ?: '—' }}@if ($d?->bank_account) · {{ \App\Support\IdNumber::mask($d->bank_account) }}@endif</dd>
                        <dt>Address</dt><dd>{{ $d?->address ?: '' }}@unless ($d?->address)<span class="muted">Not collected</span>@endunless</dd>
                        <dt>Emergency Contact</dt><dd>@if ($d?->emergency_name){{ $d->emergency_name }} <span class="muted small">({{ $d->emergency_relation }}) · {{ $d->emergency_phone }}</span>@else<span class="muted">Not collected</span>@endif</dd>
                        <dt>Education</dt><dd>{{ $d?->highest_qualification ?: '—' }}@if ($e->previousJobs->first()) <span class="muted small">· previously {{ $e->previousJobs->first()->employer }}</span>@endif</dd>
                        <dt>Signed Form</dt><dd>@if ($d?->form_path)<span class="chip"><x-ic name="file" :size="13" />{{ $d->form_name }}</span>@elseif ($d?->form_name)<span class="badge b-green">{{ $d->form_name }}</span>@else<span class="muted">Not received</span>@endif</dd>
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
    @elseif ($tab === 'lv')
        <div class="card"><h3>Leave</h3><div class="tw"><table>
            <thead><tr><th>Request</th><th>Type</th><th>Dates</th><th>Days</th><th>Status</th></tr></thead>
            <tbody>
            @forelse ($leaves as $l)
                <tr><td class="idc">{{ $l->code }}</td><td>{{ $l->type }}</td><td>{{ $l->from_on->format('j M y') }}@if ($l->to_on->ne($l->from_on)) – {{ $l->to_on->format('j M y') }}@endif</td><td>{{ rtrim(rtrim(number_format($l->days, 1), '0'), '.') }}</td><td><span class="badge {{ $l->badge() }}">{{ $l->status }}</span></td></tr>
            @empty
                <tr><td colspan="5" class="empty">No leave yet</td></tr>
            @endforelse
            </tbody>
        </table></div></div>
    @elseif ($tab === 'doc' && $canDocs)
        <div class="card"><div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px"><h3 style="margin:0">Documents</h3><a class="btn sm pri" href="{{ route('documents.person', $e) }}"><x-ic name="upload" :size="14" />{{ $me->isHr() ? 'Open And Upload' : 'Open' }}</a></div><div class="tw"><table>
            <thead><tr><th>Type</th><th>Title</th><th>Added</th><th>Expires</th><th></th></tr></thead>
            <tbody>
            @forelse ($docs as $d)
                <tr><td><span class="badge b-blue">{{ $d->type }}</span></td><td><b>{{ \App\Support\Text::title($d->title) }}</b><div class="muted small">{{ $d->file_name }}</div></td><td>{{ $d->created_at->format('j M y') }}</td><td>@if ($d->expires_on){{ $d->expires_on->format('j M y') }} @if ($d->expiry())<span class="badge {{ $d->expiry() === 'expired' ? 'b-red' : 'b-amber' }}">{{ $d->expiry() === 'expired' ? 'Expired' : 'Soon' }}</span>@endif @else — @endif</td><td><div class="acts"><a class="ibtn" href="{{ route('documents.file', $d) }}" data-tip="Download"><x-ic name="download" :size="15" /></a></div></td></tr>
            @empty
                <tr><td colspan="5" class="empty">No documents yet</td></tr>
            @endforelse
            </tbody>
        </table></div></div>
    @elseif ($tab === 'app' && $canApp)
        @if (! $detail)
            <div class="card"><div class="empty"><x-ic name="file" :size="28" /><br>The employee information form has not been filled in yet.
                @if ($canForm)<br><a class="btn pri sm" style="margin-top:10px" href="{{ route('people.information', $e) }}">Fill In The Form</a>@endif</div></div>
        @else
            <div class="grid g2">
                <div class="card">
                    <div style="display:flex;justify-content:space-between;align-items:center"><h3>Personal &amp; Eligibility</h3>@if ($canForm)<a class="btn sm" href="{{ route('people.information', $e) }}"><x-ic name="edit" :size="14" />Edit Form</a>@endif</div>
                    <dl class="kv">
                        <dt>Address</dt><dd>{{ $detail->address }}</dd>
                        <dt>Marital Status</dt><dd>{{ $detail->marital_status }}@if ($detail->marital_status === 'Married') · {{ $detail->children }} children · spouse {{ $detail->spouse_works ? 'working' : 'not working' }}@endif</dd>
                        <dt>Employment Desired</dt><dd>{{ $detail->employment_desired }}</dd>
                        <dt>Date Available</dt><dd>{{ $detail->available_on?->format('j M Y') ?? '—' }}</dd>
                        <dt>Work Status</dt><dd>{{ $detail->work_status }}@if ($detail->permit_no) · permit {{ $detail->permit_no }}, expires {{ $detail->permit_expires_on?->format('j M Y') }}@endif</dd>
                        @if ($detail->passport_expires_on)<dt>Passport Expiry</dt><dd>{{ $detail->passport_expires_on->format('j M Y') }}@if ($detail->passport_expires_on->lte(today()->addDays(90))) <span class="badge b-red">{{ $detail->passport_expires_on->isPast() ? 'Expired' : 'Expires soon' }}</span>@endif</dd>@endif
                        <dt>Worked Here Before</dt><dd>{{ $detail->worked_before ? 'Yes' : 'No' }}</dd>
                        <dt>Criminal Conviction</dt><dd>{{ $detail->convicted ? 'Yes — '.$detail->conviction_explanation : 'No' }}</dd>
                        <dt>Highest Qualification</dt><dd>{{ $detail->highest_qualification }}</dd>
                    </dl>
                </div>
                <div class="card">
                    <h3>Emergency, Statutory &amp; Bank</h3>
                    <dl class="kv">
                        <dt>Emergency Contact</dt><dd>{{ $detail->emergency_name }} <span class="muted small">({{ $detail->emergency_relation }}) · {{ $detail->emergency_phone }}</span>@foreach ((array) $detail->emergency_extra as $c)<div>{{ $c['name'] }} <span class="muted small">({{ $c['relation'] ?? '' }}) · {{ $c['phone'] ?? '' }}</span></div>@endforeach</dd>
                        <dt>EPF No.</dt><dd>{{ $detail->epf_no ?: ($detail->epf_pending ? 'Not yet registered' : '—') }}</dd>
                        <dt>SOCSO No.</dt><dd>{{ $e->id_number ?: '—' }} <span class="muted small">(the ID number)</span></dd>
                        <dt>Income Tax No.</dt><dd>{{ $detail->tax_no ?: ($detail->tax_pending ? 'Not yet registered' : '—') }}</dd>
                        <dt>Bank</dt><dd>{{ $detail->bank }} · {{ \App\Support\IdNumber::mask($detail->bank_account) }}@if ($detail->bank_account_name)<div class="muted small">{{ $detail->bank_account_name }}</div>@endif</dd>
                        <dt>Signed Form</dt><dd>@if ($detail->form_path)<a class="btn sm" href="{{ route('people.form', $e) }}"><x-ic name="download" :size="14" />{{ $detail->form_name }}</a> <span class="muted small">received {{ $detail->form_received_at?->format('j M y') }}</span>@elseif ($detail->form_name)<span class="badge b-green">{{ $detail->form_name }}</span>@else — @endif</dd>
                    </dl>
                </div>
            </div>
            @if ($e->education->isNotEmpty() || $e->previousJobs->isNotEmpty() || $e->references->isNotEmpty())
                <div class="grid g2" style="margin-top:16px">
                    @if ($e->education->isNotEmpty())
                        <div class="card"><h3>Education</h3>
                            @foreach ($e->education as $ed)<div style="padding:6px 0;border-bottom:1px solid var(--line)"><b>{{ $ed->school }}</b> <span class="muted small">{{ $ed->location }}</span><div class="small muted">{{ $ed->certificate }} · {{ $ed->from_month }} → {{ $ed->to_month }} · {{ $ed->graduated ? 'graduated' : 'not graduated' }}</div></div>@endforeach</div>
                    @endif
                    @if ($e->previousJobs->isNotEmpty())
                        <div class="card"><h3>Previous Employment</h3>
                            @foreach ($e->previousJobs as $j)<div style="padding:6px 0;border-bottom:1px solid var(--line)"><b>{{ $j->employer }}</b> <span class="muted small">{{ $j->title }}</span><div class="small muted">{{ $j->from_month }} → {{ $j->to_month }}@if ($j->reason_left) · left: {{ $j->reason_left }}@endif</div></div>@endforeach</div>
                    @endif
                    @if ($e->references->isNotEmpty())
                        <div class="card"><h3>References</h3>
                            @foreach ($e->references as $r)<div style="padding:6px 0;border-bottom:1px solid var(--line)"><b>{{ $r->name }}</b> <span class="muted small">{{ $r->relationship }} · {{ $r->company }}</span><div class="small muted">{{ $r->email }} {{ $r->phone }}</div></div>@endforeach</div>
                    @endif
                </div>
            @endif
        @endif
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

    @include('livewire.people._lifecycle-modals')

    @if ($modal === 'promote')
        <div class="ov"><form class="mdl" wire:submit="savePromote">
            <div class="mh"><div class="mt"><h3>Promote — {{ $e->name }}</h3></div><button type="button" class="ibtn" wire:click="closeModal"><x-ic name="x" /></button></div>
            <div class="mb">
                <p class="small muted" style="margin-top:0">Now {{ $e->level->value }}. A promotion starts a probation period; if not passed they stay in the company at the current level.</p>
                <div class="fld"><label>New Level<span class="req">*</span></label><select wire:model.live="newLevel">@foreach ($promoOptions as $o)<option value="{{ $o->value }}">{{ $o->value }}</option>@endforeach</select>@error('newLevel')<div class="ferr">{{ $message }}</div>@enderror</div>
                @if ($newLevel === 'GM')
                    <div class="note blue" style="margin:4px 0 12px"><x-ic name="alert" :size="14" /> <span>Promoting to <b>GM</b>: {{ $e->name }} joins the Executive team under the CEO and gets GM access straight away. Their direct reports move to {{ $e->manager?->name ?? 'the GM' }}. If the promotion is not passed, the department, manager and team are put back.</span></div>
                @endif
                @include('livewire.people._salary-field', ['model' => 'promoSalary', 'target' => $e])
                <div class="fld"><label>Probation After Promotion<span class="req">*</span></label><select wire:model="promoMonths"><option value="2">2 months</option><option value="3">3 months</option></select>@error('promoMonths')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModal">Cancel</button><button class="btn pri">Promote</button></div>
        </form></div>
    @elseif ($modal === 'exit')
        <div class="ov"><form class="mdl" wire:submit="saveExit">
            <div class="mh"><div class="mt"><h3>Start Exit — {{ $e->name }}</h3></div><button type="button" class="ibtn" wire:click="closeModal"><x-ic name="x" /></button></div>
            <div class="mb">
                <div class="fld"><label>Reason<span class="req">*</span></label><select wire:model="exitReason">@foreach (\App\Models\EmployeeExit::REASONS as $r)<option>{{ $r }}</option>@endforeach</select>@error('exitReason')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Last Working Day<span class="req">*</span></label><input type="date" wire:model="exitDay" min="{{ today()->format('Y-m-d') }}">@error('exitDay')<div class="ferr">{{ $message }}</div>@enderror</div>
                <p class="small muted" style="margin:0">An exit checklist is created. After the last working day the person drops off the org chart and their direct reports move to their manager. The record is kept.</p>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModal">Cancel</button><button class="btn pri danger">Start Exit</button></div>
        </form></div>
    @endif
</div>
