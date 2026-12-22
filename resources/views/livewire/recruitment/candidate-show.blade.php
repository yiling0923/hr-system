<div>
    <div style="margin-bottom:14px"><a class="btn sm" href="{{ $me->canRecruit() ? route('recruitment') : route('dashboard') }}"><x-ic name="back" :size="15" />Back</a></div>

    <div class="card" style="margin-bottom:14px;display:flex;gap:18px;align-items:center;flex-wrap:wrap">
        <x-avatar :employee="$c" class="lg" />
        <div style="flex:1;min-width:220px">
            <h1 style="margin:0">{{ $c->name }} <span class="idc">{{ $c->code }}</span></h1>
            <div style="display:flex;gap:6px;margin:6px 0;flex-wrap:wrap">
                <span class="badge {{ $c->stage->badge() }}">{{ $c->stage->value }}</span>
                <span class="badge b-blue">{{ $c->opening->title }}</span>
                <span class="badge b-teal">{{ $c->opening->department->name }}</span>
            </div>
        </div>
        @if ($manage)
            <div class="hact">
                @if ($nextRound === 1)<button type="button" class="btn pri" wire:click="openBook"><x-ic name="calendar" :size="15" />{{ $nextRound === 2 ? 'Book 2nd Interview' : 'Book Interview' }}</button>@endif
                @if ($canToHire)<button type="button" class="btn pri" wire:click="openOfferNow"><x-ic name="mail" :size="15" />Make Offer</button>@endif
                @if ($c->stage === \App\Enums\CandidateStage::Offer)<button type="button" class="btn pri" wire:click="acceptOffer" wire:confirm="Hire {{ $c->name }} now? This creates the employee record and starts onboarding."><x-ic name="check" :size="15" />Offer Accepted</button><button type="button" class="btn" wire:click="askDecline"><x-ic name="x" :size="15" />Offer Declined</button>@endif
                @if ($c->stage->isActive())<button type="button" class="btn rej" wire:click="openReject"><x-ic name="x" :size="15" />Reject</button>@endif
                <a class="btn" href="{{ route('candidates.edit', $c) }}"><x-ic name="edit" :size="15" />Edit</a>
                <button type="button" class="btn more" wire:click="toggleMenu" data-tip="More"><x-ic name="more" :size="18" /></button>
                @if ($menu)
                    <div class="dmenu" wire:click.outside="$set('menu', false)">
                        @if ($nextRound === 2)<a wire:click="openBook"><x-ic name="calendar" :size="15" />Book 2nd Interview</a>@endif
                        @if ($canToHire)<a wire:click="openHireNow"><x-ic name="check" :size="15" />Hire Without An Offer</a>@endif
                        @if ($c->stage === \App\Enums\CandidateStage::Offer)<a wire:click="resendOffer"><x-ic name="mail" :size="15" />E-mail The Offer Again</a><a wire:click="withdrawOffer" wire:confirm="Take the offer back? {{ $c->name }} returns to the hire decision."><x-ic name="back" :size="15" />Withdraw The Offer</a>@endif
                        @if ($offer)<a href="{{ route('candidates.offer', $c) }}" target="_blank"><x-ic name="file" :size="15" />Open The Offer Letter</a>@endif
                        <a wire:click="openResume"><x-ic name="upload" :size="15" />Replace Resume</a>
                    </div>
                @endif
            </div>
        @endif
    </div>

    <div class="card" style="margin-bottom:14px;padding:18px 22px">
        <div class="lc">
            @foreach ($steps as $i => $st)
                @php $cls = $st['cls']; @endphp
                <div class="st {{ $cls }}"><i>@if ($cls === 'd')<x-ic name="check" :size="14" />@elseif ($cls === 'x')<x-ic name="x" :size="14" />@else{{ $i + 1 }}@endif</i><b>{{ $st['label'] }}</b><small>{{ $st['sub'] }}</small></div>
            @endforeach
        </div>
    </div>

    @if ($c->stage === \App\Enums\CandidateStage::Rejected && $c->reject_reason)
        <div class="note" style="margin-bottom:14px"><b>Rejected:</b> {{ $c->reject_reason }}</div>
    @endif
    @if ($c->stage === \App\Enums\CandidateStage::Hired && $c->employee)
        <div class="note blue" style="margin-bottom:14px">Hired as <b>{{ $c->employee->code }}</b>.
            @if ($me->canView($c->employee))<a class="lnk" href="{{ route('people.show', $c->employee) }}">Open the employee record</a>@endif</div>
        @php $fs = \App\Support\FormLinks::current($c->employee); $fd = $c->employee->details?->form_path; @endphp
        <div class="note" style="margin-bottom:14px;display:flex;align-items:center;gap:10px;flex-wrap:wrap">
            <span><b>Information Form:</b>
                @if ($fd)<span class="badge b-green">Accepted</span> The signed PDF is on the employee record.
                @elseif ($fs && $fs->status === 'Submitted')<span class="badge b-amber">Submitted</span> Waiting for HR to check it.
                @elseif ($fs && $fs->status === 'Draft')<span class="badge b-blue">Draft</span> {{ $c->name }} started filling it in.
                @elseif ($fs && in_array($fs->status, ['Sent', 'Returned'], true))<span class="badge b-blue">{{ $fs->status }}</span> Link sent {{ $fs->sent_at?->diffForHumans() }}, valid until {{ $fs->expires_at?->format('j M y') }}.
                @else<span class="badge b-grey">Not Sent</span>@endif</span>
            @if ($me->canFillInformationForm() && ! $fd && (! $fs || $fs->status !== 'Submitted'))
                <button type="button" class="btn sm" wire:click="resendForm">{{ $fs ? 'Resend Link' : 'Send Link' }}</button>
                <button type="button" class="btn sm" wire:click="copyFormLink({{ $c->employee->id }})" wire:confirm="Make a new link and copy it? The old link stops working."><x-ic name="copy" :size="14" />Copy Link</button>
            @endif
            @if ($fs && $fs->status === 'Submitted' && $me->canFillInformationForm())<a class="btn sm pri" href="{{ route('people.information', $c->employee) }}">Check And Accept</a>@endif
            @if ($fd && $me->seesAll())<a class="btn sm" href="{{ route('people.form', $c->employee) }}"><x-ic name="download" :size="14" />Download PDF</a>@endif
        </div>
    @endif

    @if ($offer && $manage)
        <div class="card" style="margin-bottom:14px">
            <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap"><h3 style="margin:0">Offer</h3><span class="badge {{ $offer->badge() }}">{{ $offer->label() }}</span>
                <span class="muted small">Sent {{ $offer->sent_at?->format('j M y') }}@if ($offer->sender) by {{ $offer->sender->name }}@endif · valid until {{ $offer->valid_until->format('j M y') }}</span>
                <a class="btn sm" style="margin-left:auto" href="{{ route('candidates.offer', $c) }}" target="_blank"><x-ic name="file" :size="13" />Offer Letter</a></div>
            <dl class="kv" style="margin-top:10px">
                <dt>Join As</dt><dd>{{ $offer->kind === 'Intern' ? 'Intern' : 'Probation (Permanent)' }}, {{ $offer->months }} months{{ $offer->level ? ' · '.$offer->level : '' }}</dd>
                <dt>Start Date</dt><dd>{{ $offer->start_on->format('j M Y') }}</dd>
                <dt>Monthly Salary</dt><dd>RM {{ $offer->rm() }}</dd>
                @if ($offer->team)<dt>Team</dt><dd>{{ $offer->team }}</dd>@endif
                @if ($offer->note)<dt>Note</dt><dd>{{ $offer->note }}</dd>@endif
                @if ($offer->response_note)<dt>Reply</dt><dd>{{ $offer->response_note }}</dd>@endif
            </dl>
            @if ($offer->isExpired())<div class="note" style="margin:10px 0 0">This offer has passed its end date. Follow up with {{ $c->name }}, or withdraw the offer from the ⋯ menu.</div>@endif
        </div>
    @endif

    <div class="grid g2">
        <div class="card">
            <h3>Profile &amp; Resume</h3>
            <dl class="kv">
                <dt>{{ $c->idLabel() }}</dt>
                <dd>@if ($manage){{ $c->id_number }}@else<span title="Hidden for interviewers">{{ \App\Support\IdNumber::mask($c->id_number) }}</span> <span class="muted small">masked</span>@endif</dd>
                <dt>E-mail</dt><dd>{{ $c->email }}</dd>
                <dt>Phone</dt><dd>{{ $c->phone ?: '—' }}</dd>
                <dt>Nationality</dt><dd>{{ $c->nationality }}</dd>
                <dt>Source</dt><dd>{{ $c->source }}@if ($c->source === 'Referral' && $c->referrer) <span class="muted">· referred by</span> <b>{{ $c->referrer->name }}</b>@endif</dd>
                <dt>Applied</dt><dd>{{ $c->applied_on->format('j M Y') }}</dd>
                <dt>Notice Period</dt><dd>{{ $c->notice_period ?: '—' }}</dd>
                <dt>Expected Salary</dt><dd>@if ($manage){{ $c->expected_salary_sen ? 'RM '.number_format($c->expected_salary_sen / 100, 2) : '—' }} <span class="muted small">(demo)</span>@else<span class="muted">Hidden for interviewers</span>@endif</dd>
                <dt>Resume</dt>
                <dd>@if ($c->resume_path)<a class="btn sm" href="{{ route('candidates.resume', $c) }}" target="_blank" rel="noopener"><x-ic name="file" :size="14" />{{ $c->resume_name }}</a>@else<span class="muted">No file</span>@endif</dd>
            </dl>
        </div>

        <div class="card">
            <h3>Interviews</h3>
            @forelse ($ivs as $iv)
                @php $mine = $iv->interviewers->contains('id', $me->id); $myCard = $iv->scorecards->firstWhere('employee_id', $me->id); @endphp
                <div class="chg" wire:key="iv{{ $iv->id }}">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap">
                        <b>Round {{ $iv->round }} · {{ $iv->starts_at->format('j M y · H:i') }}</b>
                        @php $ended = $iv->starts_at->copy()->addHour()->isPast(); @endphp
                        @if ($iv->result)<span class="badge {{ $iv->result === 'Passed' ? 'b-green' : 'b-red' }}">{{ $iv->result }}</span>
                        @elseif ($ended)<span class="badge b-amber">Interview Done · Waiting For Result</span>
                        @else<span class="badge b-grey">Scheduled</span>@endif
                    </div>
                    <div class="small muted" style="margin:4px 0">{{ $iv->mode }}</div>
                    <div class="small" style="display:flex;gap:8px;align-items:center;margin:2px 0 6px">
                        @if ($iv->mode === 'Online')
                            @if ($iv->link)<a class="lnk" href="{{ $iv->link }}" target="_blank" rel="noopener noreferrer" style="display:inline-flex;gap:6px;align-items:center"><x-ic name="video" :size="14" />Join Meeting</a><button type="button" class="ibtn" style="width:26px;height:26px;border-radius:8px" data-copy="{{ $iv->link }}" data-tip="Copy Link"><x-ic name="copy" :size="13" /></button>@else<span class="muted small">No meeting link yet</span>@endif
                        @else
                            <span class="small">{{ $iv->place ?: 'No location set' }}</span>
                        @endif
                        @if ($manage && ! $iv->result)<button type="button" class="btn sm" style="margin-left:auto" wire:click="openInvite({{ $iv->id }})"><x-ic name="userplus" :size="14" />Invite</button><button type="button" class="ibtn" wire:click="openEditIv({{ $iv->id }})" data-tip="Edit Interview / Set Meeting Link"><x-ic name="edit" :size="15" /></button>@endif
                    </div>
                    <div class="small">Interviewers: {{ $iv->interviewers->pluck('name')->implode(', ') }}</div>
                    @foreach ($iv->scorecards as $sc)
                        @if ($manage || $sc->employee_id === $me->id)@include('livewire.recruitment._scorecard', ['sc' => $sc])@endif
                    @endforeach
                    <div style="display:flex;gap:6px;margin-top:8px;flex-wrap:wrap">
                        @if ($mine && ! $myCard && ! $iv->result)<button type="button" class="btn sm pri" wire:click="openCard({{ $iv->id }})">Submit Scorecard</button>@endif
                        @if ($manage && ! $iv->result)<button type="button" class="btn sm" wire:click="openResult({{ $iv->id }})">Record Result</button>@endif
                    </div>
                </div>
            @empty
                <p class="muted">No interviews yet.</p>
            @endforelse
        </div>
    </div>

    {{-- ===== modals ===== --}}
    @if ($modal === 'book')
        @php
            $tones = [['#e0e7ff', '#3730a3'], ['#d1fae5', '#065f46'], ['#dbeafe', '#1e40af'], ['#cffafe', '#155e75'], ['#fef3c7', '#92400e'], ['#fce7f3', '#9d174d'], ['#ede9fe', '#5b21b6'], ['#dcfce7', '#166534']];
            $ini = function ($n) { $w = preg_split('/\s+/', trim(preg_replace('/\(.*?\)/', '', $n))); return strtoupper(mb_substr($w[0], 0, 1).(count($w) > 1 ? mb_substr(end($w), 0, 1) : mb_substr($w[0], 1, 1))); };
            $pickedIds = array_map('strval', $bWho);
            $picked = $people->filter(fn ($p) => in_array((string) $p->id, $pickedIds, true));
            $q = mb_strtolower(trim($bSearch));
            $shown = $q === '' ? $people : $people->filter(fn ($p) => str_contains(mb_strtolower($p->name), $q));
        @endphp
        <div class="ov" wire:key="m-book">
            <form class="mdl inv2" wire:submit="saveBook">
                <div class="mh"><div class="mt"><h3>Book Interview</h3><div class="ms">{{ $c->name }} · {{ $c->opening->title }}</div></div><button type="button" class="ibtn" wire:click="close"><x-ic name="x" /></button></div>
                <div class="bk-top">
                    <div class="fld"><label>Date<span class="req">*</span></label><input type="date" wire:model="bDate" min="{{ today()->format('Y-m-d') }}">@error('bDate')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label>Time<span class="req">*</span></label><input type="time" wire:model="bTime">@error('bTime')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label>Mode<span class="req">*</span></label><select wire:model.live="bMode"><option>Online</option><option>In person</option></select></div>
                    @if ($bMode === 'Online')
                        <div class="fld"><label>Meeting Link<span class="req">*</span></label><input wire:model="bLink" placeholder="https://">@error('bLink')<div class="ferr">{{ $message }}</div>@enderror</div>
                    @else
                        <div class="fld"><label>Place (Optional)</label><input wire:model="bPlace" maxlength="150" placeholder="e.g. Meeting room 2">@error('bPlace')<div class="ferr">{{ $message }}</div>@enderror</div>
                    @endif
                </div>
                <div class="inv2-g">
                    <div class="inv2-l">
                        <div class="sbx sbx-l"><x-ic name="search" :size="18" /><input wire:model.live.debounce.200ms="bSearch" placeholder="Search interviewers by name" autocomplete="off"></div>
                        <div class="inv2-list" style="max-height:260px">
                            @forelse ($shown as $p)
                                @php $t = $tones[$p->id % count($tones)]; $on = in_array((string) $p->id, $pickedIds, true); @endphp
                                <label class="inv2-r {{ $on ? 'on' : '' }}" wire:key="br{{ $p->id }}"><input type="checkbox" value="{{ $p->id }}" wire:model.live="bWho"><span class="inv2-cb"><x-ic name="check" :size="12" /></span><span class="inv2-av" style="background:{{ $t[0] }};color:{{ $t[1] }}">{{ $ini($p->name) }}</span><b>{{ $p->name }}</b><span class="inv2-tag">{{ $p->roleLabel() }}</span></label>
                            @empty
                                <div class="muted small" style="padding:10px">No one found.</div>
                            @endforelse
                        </div>
                    </div>
                    <div class="inv2-r2" style="min-height:0">
                        <div class="inv2-h">Interviewers ({{ $picked->count() }})<span class="req">*</span></div>
                        @forelse ($picked as $p)
                            @php $t = $tones[$p->id % count($tones)]; @endphp
                            <span class="ipk-c" wire:key="bp{{ $p->id }}"><span class="inv2-av sm" style="background:{{ $t[0] }};color:{{ $t[1] }}">{{ $ini($p->name) }}</span>{{ $p->name }}<button type="button" wire:click="removeInterviewer('{{ $p->id }}')" aria-label="Remove {{ $p->name }}" data-tip="Remove"><x-ic name="x" :size="12" /></button></span>
                        @empty
                            <div class="muted small">Nobody picked yet. Tick at least one person on the left.</div>
                        @endforelse
                        @error('bWho')<div class="ferr">{{ $message }}</div>@enderror
                        <p class="small muted" style="margin:14px 0 0">The Head of the opening's department is ticked for you. Interviewers see the meeting link and fill in a scorecard.</p>
                    </div>
                </div>
                <div class="mf"><span class="muted small" style="margin-right:auto">Up to 6 interviewers</span><button type="button" class="btn" wire:click="close">Cancel</button><button class="btn pri">Book Interview</button></div>
            </form>
        </div>
    @elseif ($modal === 'card' && $cardIv)
        <div class="ov" wire:key="m-card">
            <form class="mdl wide" wire:submit="saveCard">
                <div class="mh"><div class="mt"><h3>Scorecard — Round {{ $cardIv->round }}</h3><div class="ms">{{ $c->name }}</div></div><button type="button" class="ibtn" wire:click="close"><x-ic name="x" /></button></div>
                <div class="mb">
                    <div class="sfm">
                        <div class="lb">Scores (1 Poor To 5 Excellent)<span class="req">*</span></div>
                        <div class="sgrid">@foreach ($criteria as $k => $label)<div class="fld"><label>{{ $label }}</label><select wire:model="cScores.{{ $k }}">@foreach ([5, 4, 3, 2, 1] as $n)<option value="{{ $n }}">{{ $n }}</option>@endforeach</select>@error('cScores.'.$k)<div class="ferr">{{ $message }}</div>@enderror</div>@endforeach</div>
                        <div class="lb" style="margin-top:6px">Languages (Optional, 1 Basic To 5 Fluent)</div>
                        <div class="sgrid">@foreach ($languages as $l)<div class="fld"><label>{{ $l }}</label><select wire:model="cLang.{{ $l }}"><option value="">Not Tested</option>@foreach ([5, 4, 3, 2, 1] as $n)<option value="{{ $n }}">{{ $n }}</option>@endforeach</select></div>@endforeach</div>
                    </div>
                    <div class="fld"><label>Notes (Optional)</label><textarea wire:model="cNote" rows="6" placeholder="What stood out? Strengths, concerns, follow-ups"></textarea>@error('cNote')<div class="ferr">{{ $message }}</div>@enderror</div>
                </div>
                <div class="mf"><button type="button" class="btn" wire:click="close">Cancel</button><button class="btn pri">Save Scorecard</button></div>
            </form>
        </div>
    @elseif ($modal === 'result' && $cardIv)
        <div class="ov" wire:key="m-result">
            <form class="mdl wide" wire:submit="saveResult">
                <div class="mh"><div class="mt"><h3>Interview Result — Round {{ $cardIv->round }}</h3><div class="ms">{{ $c->name }}</div></div><button type="button" class="ibtn" wire:click="close"><x-ic name="x" /></button></div>
                <div class="mb">
                    <div class="fld"><label>Result<span class="req">*</span></label><select wire:model.live="rResult"><option value="Passed">Passed — Go On</option><option value="Rejected">Rejected</option></select></div>
                    <div class="sfm">
                        <div class="lb">Scores (1 Poor To 5 Excellent)<span class="req">*</span></div>
                        <div class="sgrid">@foreach ($criteria as $k => $label)<div class="fld"><label>{{ $label }}</label><select wire:model="rScores.{{ $k }}">@foreach ([5, 4, 3, 2, 1] as $n)<option value="{{ $n }}">{{ $n }}</option>@endforeach</select>@error('rScores.'.$k)<div class="ferr">{{ $message }}</div>@enderror</div>@endforeach</div>
                        <div class="lb" style="margin-top:6px">Languages (Optional, 1 Basic To 5 Fluent)</div>
                        <div class="sgrid">@foreach ($languages as $l)<div class="fld"><label>{{ $l }}</label><select wire:model="rLang.{{ $l }}"><option value="">Not Tested</option>@foreach ([5, 4, 3, 2, 1] as $n)<option value="{{ $n }}">{{ $n }}</option>@endforeach</select></div>@endforeach</div>
                    </div>
                    <div class="fld"><label>Scorecard Notes</label><textarea wire:model="rCard" rows="6" placeholder="What stood out? Strengths, concerns, follow-ups"></textarea>@error('rCard')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label>@if ($rResult === 'Rejected')Reject Reason<span class="req">*</span>@else Decision Note (Optional)@endif</label><textarea wire:model="rNote" rows="4"></textarea>@error('rNote')<div class="ferr">{{ $message }}</div>@enderror</div>
                </div>
                <div class="mf"><button type="button" class="btn" wire:click="close">Cancel</button><button class="btn pri {{ $rResult === 'Rejected' ? 'danger' : '' }}">Save Result</button></div>
            </form>
        </div>
    @elseif ($modal === 'invite' && $cardIv)
        @php
            $already = $cardIv->interviewers;
            $avail = $people->reject(fn ($p) => $already->contains('id', $p->id));
            $pickedIds = array_map('strval', $iWho);
            $picked = $avail->filter(fn ($p) => in_array((string) $p->id, $pickedIds, true));
            $q = mb_strtolower(trim($iSearch));
            $shown = $q === '' ? $avail : $avail->filter(fn ($p) => str_contains(mb_strtolower($p->name), $q));
            $tones = [['#e0e7ff', '#3730a3'], ['#d1fae5', '#065f46'], ['#dbeafe', '#1e40af'], ['#cffafe', '#155e75'], ['#fef3c7', '#92400e'], ['#fce7f3', '#9d174d'], ['#ede9fe', '#5b21b6'], ['#dcfce7', '#166534']];
            $ini = function ($n) { $w = preg_split('/\s+/', trim(preg_replace('/\(.*?\)/', '', $n))); return strtoupper(mb_substr($w[0], 0, 1).(count($w) > 1 ? mb_substr(end($w), 0, 1) : mb_substr($w[0], 1, 1))); };
        @endphp
        <div class="ov" wire:key="m-invite">
            <form class="mdl inv2" wire:submit="saveInvite">
                <div class="mh"><div class="mt"><h3>Invite To The Interview</h3><div class="ms">Round {{ $cardIv->round }} · {{ $cardIv->starts_at->format('j M y · H:i') }} · {{ $c->name }}</div></div><button type="button" class="ibtn" wire:click="close"><x-ic name="x" /></button></div>
                <div class="inv2-g">
                    <div class="inv2-l">
                        <div class="sbx sbx-l"><x-ic name="search" :size="18" /><input wire:model.live.debounce.200ms="iSearch" placeholder="Search by name" autocomplete="off"></div>
                        <div class="inv2-list">
                            @forelse ($shown as $p)
                                @php $t = $tones[$p->id % count($tones)]; $on = in_array((string) $p->id, $pickedIds, true); @endphp
                                <label class="inv2-r {{ $on ? 'on' : '' }}" wire:key="ir{{ $p->id }}"><input type="checkbox" value="{{ $p->id }}" wire:model.live="iWho"><span class="inv2-cb"><x-ic name="check" :size="12" /></span><span class="inv2-av" style="background:{{ $t[0] }};color:{{ $t[1] }}">{{ $ini($p->name) }}</span><b>{{ $p->name }}</b><span class="inv2-tag">{{ $p->level->value }}</span></label>
                            @empty
                                <div class="muted small" style="padding:10px">{{ $q !== '' ? 'No one found.' : 'Everyone in '.$c->opening->department->name.' is already invited.' }}</div>
                            @endforelse
                        </div>
                    </div>
                    <div class="inv2-r2">
                        <div class="inv2-h">To Invite ({{ $picked->count() }})<span class="req">*</span></div>
                        @forelse ($picked as $p)
                            @php $t = $tones[$p->id % count($tones)]; @endphp
                            <span class="ipk-c" wire:key="pk{{ $p->id }}"><span class="inv2-av sm" style="background:{{ $t[0] }};color:{{ $t[1] }}">{{ $ini($p->name) }}</span>{{ $p->name }}<button type="button" wire:click="removeInvitee('{{ $p->id }}')" aria-label="Remove {{ $p->name }}" data-tip="Remove"><x-ic name="x" :size="12" /></button></span>
                        @empty
                            <div class="muted small">Nobody picked yet. Tick people on the left.</div>
                        @endforelse
                        @error('iWho')<div class="ferr">{{ $message }}</div>@enderror
                        <div class="inv2-h" style="margin-top:16px">Already Invited</div>
                        @foreach ($already as $p)<span class="ipk-c plain" wire:key="al{{ $p->id }}">{{ $p->name }}</span>@endforeach
                        <p class="small muted" style="margin:14px 0 0">They can then see the meeting link and fill in a scorecard.</p>
                    </div>
                </div>
                <div class="mf"><span class="muted small" style="margin-right:auto">{{ $c->opening->department->name }} · {{ $people->count() }} {{ $people->count() === 1 ? 'person' : 'people' }}</span><button type="button" class="btn" wire:click="close">Cancel</button><button class="btn pri">Invite {{ $picked->count() ?: '' }} {{ $picked->count() === 1 ? 'Person' : 'People' }}</button></div>
            </form>
        </div>
    @elseif ($modal === 'reject')
        <div class="ov" wire:key="m-reject">
            <form class="mdl" wire:submit="saveReject">
                <div class="mh"><div class="mt"><h3>Reject Candidate</h3><div class="ms">{{ $c->name }}</div></div><button type="button" class="ibtn" wire:click="close"><x-ic name="x" /></button></div>
                <div class="mb"><div class="fld"><label>Reason (Saved In The Audit History)<span class="req">*</span></label><textarea wire:model="xReason" rows="2"></textarea>@error('xReason')<div class="ferr">{{ $message }}</div>@enderror</div></div>
                <div class="mf"><button type="button" class="btn" wire:click="close">Cancel</button><button class="btn pri danger">Reject</button></div>
            </form>
        </div>
    @elseif ($modal === 'editiv' && $cardIv)
        <div class="ov" wire:key="m-editiv">
            <form class="mdl" wire:submit="saveEditIv">
                <div class="mh"><div class="mt"><h3>Edit Interview</h3><div class="ms">Round {{ $cardIv->round }} · {{ $c->name }}</div></div><button type="button" class="ibtn" wire:click="close"><x-ic name="x" /></button></div>
                <div class="mb">
                    <div class="row2">
                        <div class="fld"><label>Date<span class="req">*</span></label><input type="date" wire:model="eDate">@error('eDate')<div class="ferr">{{ $message }}</div>@enderror</div>
                        <div class="fld"><label>Time<span class="req">*</span></label><input type="time" wire:model="eTime">@error('eTime')<div class="ferr">{{ $message }}</div>@enderror</div>
                    </div>
                    <div class="fld"><label>Mode<span class="req">*</span></label><select wire:model.live="eMode"><option>Online</option><option>In person</option></select></div>
                    @if ($eMode === 'Online')
                        <div class="fld"><label>Meeting Link</label><input wire:model="eLink" placeholder="https://meet.google.com/…">@error('eLink')<div class="ferr">{{ $message }}</div>@enderror<div class="fhelp">Only interviewers and managers of this candidate can see the link.</div></div>
                    @else
                        <div class="fld"><label>Location / Room</label><input wire:model="ePlace" maxlength="150" placeholder="e.g. Meeting room 2, level 3">@error('ePlace')<div class="ferr">{{ $message }}</div>@enderror</div>
                    @endif
                </div>
                <div class="mf"><button type="button" class="btn" wire:click="close">Cancel</button><button class="btn pri">Save Changes</button></div>
            </form>
        </div>
    @elseif ($modal === 'resume')
        <div class="ov" wire:key="m-resume">
            <form class="mdl" wire:submit="saveResume">
                <div class="mh"><div class="mt"><h3>Replace Resume</h3><div class="ms">{{ $c->name }}</div></div><button type="button" class="ibtn" wire:click="close"><x-ic name="x" /></button></div>
                <div class="mb"><div class="fld"><label>New Resume<span class="req">*</span></label><input type="file" wire:model="newResume" accept=".pdf,.doc,.docx" style="height:auto;padding:8px"><div wire:loading wire:target="newResume" class="muted small">Uploading…</div>@error('newResume')<div class="ferr">{{ $message }}</div>@enderror</div></div>
                <div class="mf"><button type="button" class="btn" wire:click="close">Cancel</button><button class="btn pri">Replace</button></div>
            </form>
        </div>
    @elseif ($modal === 'decline')
        <div class="ov" wire:key="m-decline">
            <form class="mdl" wire:submit="declineOffer">
                <div class="mh"><div class="mt"><h3>Offer Declined</h3><div class="ms">{{ $c->name }}</div></div><button type="button" class="ibtn" wire:click="close"><x-ic name="x" /></button></div>
                <div class="mb"><div class="fld"><label>What They Said<span class="req">*</span></label><textarea wire:model="dReason" rows="3" maxlength="200" placeholder="For example: accepted another offer, salary too low"></textarea>@error('dReason')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <p class="small muted" style="margin:0">The candidate is closed as rejected, with this reason, and the offer is kept in the history.</p></div>
                <div class="mf"><button type="button" class="btn" wire:click="close">Cancel</button><button class="btn pri danger">Mark As Declined</button></div>
            </form>
        </div>
    @elseif ($modal === 'hire')
        <div class="ov" wire:key="m-hire">
            <form class="mdl wide" wire:submit="saveHire">
                <div class="mh"><div class="mt"><h3>{{ $hOffer ? 'Make An Offer' : 'Hire Decision' }}</h3><div class="ms">{{ $c->name }} · {{ $c->opening->title }} · {{ $c->opening->department->name }}</div></div><button type="button" class="ibtn" wire:click="close"><x-ic name="x" /></button></div>
                <div class="mb hire-f">
                    <div class="note blue" style="margin-bottom:12px">{{ $hOffer ? 'After you press Send Offer, '.$c->name.' gets an e-mail with the offer letter attached. When they say yes, press Offer Accepted and they are hired.' : 'After you press Hire, '.$c->name.' gets an e-mail with a private link to fill in and sign the employee information form online.' }}</div>
                    <div class="row2">
                        <div class="fld"><label>Join As</label><input value="{{ $hKind === 'Intern' ? 'Intern' : 'Probation (Permanent)' }}" disabled></div>
                        <div class="fld"><label>{{ $hKind === 'Intern' ? 'Internship Period' : 'Probation Period' }}<span class="req">*</span></label><select wire:model="hMonths">@foreach ($hKind === 'Intern' ? [3, 6] : [1, 2, 3, 4, 5, 6] as $n)<option value="{{ $n }}" @selected((string) $n === (string) $hMonths)>{{ $n }} months</option>@endforeach</select>@error('hMonths')<div class="ferr">{{ $message }}</div>@enderror</div>
                    </div>
                    <div class="row2">
                        @if ($hKind !== 'Intern')
                            <div class="fld"><label>Level<span class="req">*</span></label><select wire:model="hLevel">@foreach ($hireLevels as $l)<option @selected($l === $hLevel)>{{ $l }}</option>@endforeach</select>@error('hLevel')<div class="ferr">{{ $message }}</div>@enderror</div>
                        @else
                            <div class="fld"><label>Level</label><input value="Intern" disabled></div>
                        @endif
                        <div class="fld"><label>Start Date<span class="req">*</span></label><input type="date" wire:model="hStart" min="{{ today()->format('Y-m-d') }}">@error('hStart')<div class="ferr">{{ $message }}</div>@enderror</div>
                    </div>
                    <div class="row2">
                        <div class="fld"><label>Monthly Salary (RM)<span class="req">*</span></label><input wire:model="hSalary" inputmode="decimal">@error('hSalary')<div class="ferr">{{ $message }}</div>@enderror</div>
                        @if ($deptTeams->isNotEmpty())
                            <div class="fld"><label>Team (Optional)</label><select wire:model.live="hTeam"><option value="">No Team</option>@foreach ($deptTeams as $t)<option value="{{ $t }}" @selected($t === $hTeam)>{{ $t }}</option>@endforeach<option value="__new">New Team…</option></select>@error('hTeam')<div class="ferr">{{ $message }}</div>@enderror</div>
                        @else
                            <div class="fld"><label>Team (Optional)</label><input wire:model="hTeam" maxlength="60" placeholder="This department has no teams yet">@error('hTeam')<div class="ferr">{{ $message }}</div>@enderror</div>
                        @endif
                    </div>
                    @if ($hOffer)
                        <div class="row2">
                            <div class="fld"><label>Offer Valid Until<span class="req">*</span></label><input type="date" wire:model="hValid" min="{{ today()->format('Y-m-d') }}">@error('hValid')<div class="ferr">{{ $message }}</div>@enderror</div>
                            <div class="fld"><label>Note In The Letter (Optional)</label><input wire:model="hNote" maxlength="500" placeholder="For example: working hours, benefits">@error('hNote')<div class="ferr">{{ $message }}</div>@enderror</div>
                        </div>
                    @endif
                    @if ($hTeam === '__new')
                        <div class="row2"><div class="fld"><label>New Team Name<span class="req">*</span></label><input wire:model="hTeamNew" maxlength="60">@error('hTeamNew')<div class="ferr">{{ $message }}</div>@enderror</div><div></div></div>
                    @endif
                    <p class="small muted" style="margin:0">{{ $hOffer ? 'The offer letter (PDF) goes by e-mail. Nothing is created yet: the person is hired only when you press Offer Accepted.' : ($hKind === 'Intern' ? 'Interns can be 3 or 6 months; afterwards they can be moved to probation and stay in the company.' : 'Probation can be 1 to 6 months; the Head of Department decides at the end.').' Saving creates the employee record and the onboarding checklist straight away. There is no extra approval step.' }}</p>
                </div>
                <div class="mf"><button type="button" class="btn" wire:click="close">Cancel</button><button class="btn pri">{{ $hOffer ? 'Send Offer' : 'Hire And Start Onboarding' }}</button></div>
            </form>
        </div>
    @endif
</div>
