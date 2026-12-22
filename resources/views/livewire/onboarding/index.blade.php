<div>
    <div class="top"><div><h1>Onboarding &amp; Exit</h1><p class="sub">Checklists for joiners and leavers. Ticking a task is recorded in the audit history. Finished checklists are hidden after 7 days.</p></div></div>
    <div class="tabs">
        <a class="{{ $tab === 'onboarding' ? 'on' : '' }}" wire:click="$set('tab', 'onboarding')">Onboarding <span class="muted small">{{ $open->count() }}</span></a>
        <a class="{{ $tab === 'exit' ? 'on' : '' }}" wire:click="$set('tab', 'exit')">Exit <span class="muted small">{{ $exitsOpen->count() }}</span></a>
    </div>

    @if ($tab === 'exit')
        @php $xs = $exitsOpen->concat($exitsDone); @endphp
        @if ($xs->isNotEmpty())
        <div class="grid g2">
            @foreach ($xs as $x)
                @php $e = $x->employee; $n = $x->tasks->whereNotNull('done_at')->count(); $t = $x->tasks->count(); $fin = $x->status === 'Completed'; @endphp
                <div class="card" style="{{ $focus === $e->code ? 'outline:2px solid var(--pri)' : '' }}" wire:key="ex{{ $x->id }}">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
                        <span class="who"><x-avatar :employee="$e" /><span><b>{{ $e->name }}</b><div class="small muted">{{ $x->reason }} · last day {{ $x->last_working_day->format('j M y') }}</div></span></span>
                        <span class="idc">{{ $e->code }}</span>
                    </div>
                    <div class="bar2"><i style="width:{{ $t ? max(3, $n / $t * 100) : 0 }}%"></i></div>
                    <div class="small muted" style="margin:4px 0 10px">{{ $n }}/{{ $t }} done</div>
                    @foreach ($x->tasks as $task)
                        <label class="chk"><input type="checkbox" @checked($task->done_at) @disabled($fin || ! $canTick) @if ($canTick && ! $fin) wire:click="toggleExit({{ $task->id }})" @endif> <span style="{{ $task->done_at ? 'text-decoration:line-through;color:var(--muted)' : '' }}">{{ $task->title }}</span></label>
                    @endforeach
                    <div style="margin-top:12px">
                        @if ($fin)<span class="badge b-green">Exit Completed</span>
                        @elseif ($canTick)<button type="button" class="btn pri" wire:click="finishExit({{ $x->id }})"><x-ic name="check" :size="15" />Complete Exit</button>@endif
                        @if ($me->canView($e))<a class="btn sm" style="margin-left:6px" href="{{ route('people.show', $e) }}">Open Profile</a>@endif
                    </div>
                </div>
            @endforeach
        </div>
        @else
            <div class="card empty">No exit checklists yet. Start one from an employee profile.</div>
        @endif
    @else
        @if ($banner)
            @php
                $be = $banner->employee;
                $sentT = $banner->tasks->firstWhere('key', 'form_sent');
                $signT = $banner->tasks->firstWhere('key', 'form_signed');
                $step = ! $sentT?->done_at ? 1 : (! $signT?->done_at ? 2 : 3);
                $mail = $be->personal_email ? 'mailto:'.($be->personal_email).'?subject='.rawurlencode('Welcome to LN Worldwide Resources — please complete your information form').'&body='.rawurlencode('Hi '.explode(' ', $be->name)[0].",\n\nWelcome! Please print, fill in and sign the attached Employee information form and bring it on or before your first day (".$be->joined_on?->format('j M y').").\n\nThank you,\nHR") : '';
            @endphp
            @if ($banner->status === 'Completed')
                <div class="card" style="margin-bottom:14px;border-color:var(--green)"><div style="display:flex;gap:14px;align-items:center;flex-wrap:wrap">
                    <span class="ibi" style="flex:none;color:var(--green)"><x-ic name="check" :size="18" /></span>
                    <div style="flex:1;min-width:260px"><b>Onboarding complete — {{ $be->name }} ({{ $be->code }}) is all set</b>
                        <div class="small" style="margin-top:3px">They are in the people list and org chart. @if ($be->period_end)Their {{ $be->status->value === 'Intern' ? 'internship' : 'probation' }} ends <b>{{ $be->period_end->format('j M y') }}</b>; the decision reminder reaches the manager and HR 30 days before. @endif They appear in the next pay run, prorated from <b>{{ $be->joined_on?->format('j M y') }}</b>.</div></div>
                    <div style="display:flex;gap:8px">@if ($me->canView($be))<a class="btn pri" href="{{ route('people.show', $be) }}"><x-ic name="ext" :size="15" />Open Profile</a>@endif<button type="button" class="btn sm" wire:click="dismissBanner"><x-ic name="x" :size="14" />Dismiss</button></div>
                </div></div>
            @else
                <div class="card" style="margin-bottom:14px;border-color:var(--pri);background:var(--pri-l)"><div style="display:flex;gap:14px;align-items:center;flex-wrap:wrap">
                    <span class="ibi" style="flex:none;color:var(--pri)"><x-ic name="check" :size="18" /></span>
                    <div style="flex:1;min-width:260px"><b>{{ $be->name }} is hired as {{ $be->code }} — step {{ $step }} of 3</b>
                        <div class="small" style="margin-top:3px">
                            @if ($step === 1)Next step: <b>send the blank Employee information form</b> (with the offer letter) to {{ explode(' ', $be->name)[0] }}@if ($be->personal_email) at their personal e-mail <b>{{ $be->personal_email }}</b>@endif. They fill it in, sign it and return it by their start date, <b>{{ $be->joined_on?->format('j M y') }}</b>.
                            @elseif ($step === 2)Form sent. <b>When the signed form comes back</b>, click Fill in on the card below to key it in and upload the scan.
                            @else The form is in. Finish the rest of the checklist below.@endif</div></div>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                        @if ($canTick && $step === 1)
                            @if (\App\Models\DocumentTemplate::where('slug', 'employee-information-form')->exists())<a class="btn" href="{{ route('templates.download', 'employee-information-form') }}"><x-ic name="download" :size="15" />Blank Form</a>@endif
                            @if ($mail)<a class="btn" href="{{ $mail }}"><x-ic name="msg" :size="15" />Write Email</a>@endif
                            <button type="button" class="btn pri" wire:click="markFormSent({{ $banner->id }})"><x-ic name="check" :size="15" />Mark As Sent</button>
                        @elseif ($canTick && $step === 2)
                            <a class="btn pri" href="{{ route('people.information', $be) }}"><x-ic name="edit" :size="15" />Fill In The Form</a>
                        @endif
                        <button type="button" class="btn sm" wire:click="dismissBanner"><x-ic name="x" :size="14" />Dismiss</button>
                    </div>
                </div></div>
            @endif
        @endif

        @php $obs = $open->concat($done); @endphp
        @if ($obs->isNotEmpty())
        <div class="grid g2">
            @foreach ($obs as $o)
                @php $e = $o->employee; $n = $o->tasks->whereNotNull('done_at')->count(); $t = $o->tasks->count(); $fin = $o->status === 'Completed'; @endphp
                <div class="card" style="{{ $focus === $e->code ? 'outline:2px solid var(--pri)' : '' }}" wire:key="ob{{ $o->id }}">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
                        <span class="who"><x-avatar :employee="$e" /><span><b>{{ $e->name }}</b><div class="small muted">{{ $e->level->value }} · {{ $e->department->name }} · starts {{ $e->joined_on?->format('j M y') }}</div></span></span>
                        <span class="idc">{{ $e->code }}</span>
                    </div>
                    <div class="bar2"><i style="width:{{ $t ? max(3, $n / $t * 100) : 0 }}%"></i></div>
                    <div class="small muted" style="margin:4px 0 10px">{{ $n }}/{{ $t }} done</div>
                    @foreach ($o->tasks as $task)
                        @if ($task->key === 'form_sent')
                            @php
                                $fs = \App\Support\FormLinks::current($e);
                                $signed = $o->tasks->firstWhere('key', 'form_signed');
                                $accepted = (bool) $signed?->done_at;
                                $stt = $fs?->status;
                                $cur = $accepted ? 5 : match (true) { $stt === 'Submitted' => 4, in_array($stt, ['Sent', 'Draft', 'Returned'], true) => 2, default => 1 };
                                $steps = ['Link Sent', 'Filling In', 'Submitted', 'HR Accepted'];
                                $tpl = \App\Models\DocumentTemplate::where('slug', 'employee-information-form')->exists();
                            @endphp
                            <div class="fpanel" wire:key="fp{{ $o->id }}">
                                <div class="fp-h">
                                    <b>Employee Information Form</b>
                                    @if ($accepted)<span class="badge b-green">Accepted</span>
                                    @elseif ($fs)<span class="badge {{ $fs->badge() }}">{{ $fs->label() }}</span>
                                    @else<span class="badge b-amber">Form Needed</span>@endif
                                    <span class="muted small fp-r">@if ($accepted){{ $e->details?->form_received_at?->format('j M y') ? 'Accepted '.$e->details->form_received_at->format('j M y') : '' }}@elseif ($fs && $fs->sent_at)Sent {{ $fs->sent_at->diffForHumans() }}@if ($fs->expires_at && in_array($stt, ['Sent', 'Draft', 'Returned'], true)) · valid until {{ $fs->expires_at->format('j M y') }}@endif @else Not sent yet @endif</span>
                                </div>
                                <div class="fp-steps">
                                    @foreach ($steps as $i => $label)
                                        @php $n = $i + 1; $cls = $n < $cur ? 'done' : ($n === $cur ? 'now' : ''); @endphp
                                        @if ($i > 0)<span class="fp-ln {{ $n <= $cur ? 'on' : '' }}"></span>@endif
                                        <div class="fp-st {{ $cls }}"><span class="fp-dot">{{ $cls === 'done' ? '✓' : $n }}</span>{{ $label }}</div>
                                    @endforeach
                                </div>
                                @if ($canTick)
                                    <div class="fp-acts">
                                        @if ($accepted)
                                            @if ($me->seesAll() && $e->details?->form_path)<a class="btn sm" href="{{ route('people.form', $e) }}"><x-ic name="download" :size="13" />Download PDF</a>@endif
                                            <a class="btn sm" href="{{ route('people.information', $e) }}"><x-ic name="edit" :size="13" />Edit</a>
                                        @elseif (! $fin)
                                            @if ($stt === 'Submitted')
                                                <a class="btn sm pri" href="{{ route('people.information', $e) }}"><x-ic name="eye" :size="13" />Review And Accept</a>
                                            @elseif (! $fs)
                                                <button type="button" class="btn sm pri" wire:click="sendFormLink({{ $o->id }})" wire:confirm="E-mail {{ $e->name }} a private link to fill in and sign the form online?"><x-ic name="mail" :size="13" />Send Form Link</button>
                                            @else
                                                <button type="button" class="btn sm pri" wire:click="copyFormLink({{ $e->id }})" wire:confirm="Make a new link and copy it? The old link stops working."><x-ic name="copy" :size="13" />Copy Link</button>
                                                <button type="button" class="btn sm" wire:click="sendFormLink({{ $o->id }})" wire:confirm="E-mail {{ $e->name }} a private link to fill in and sign the form online?"><x-ic name="mail" :size="13" />Send New Link</button>
                                            @endif
                                            @if ($stt !== 'Submitted')<a class="btn sm" href="{{ route('people.information', $e) }}"><x-ic name="edit" :size="13" />Fill In For Them</a>@endif
                                            @if ($tpl)<a class="btn sm" href="{{ route('templates.download', 'employee-information-form') }}"><x-ic name="download" :size="13" />Blank Form</a>@endif
                                        @endif
                                    </div>
                                @endif
                            </div>
                        @elseif ($task->key === 'form_signed')
                        @else
                            <label class="chk"><input type="checkbox" @checked($task->done_at) @disabled($fin || ! $canTick) @if ($canTick && ! $fin) wire:click="toggle({{ $task->id }})" @endif> <span style="{{ $task->done_at ? 'text-decoration:line-through;color:var(--muted)' : '' }}">{{ $task->title }}</span></label>
                        @endif
                    @endforeach
                    <div style="margin-top:12px">@if ($fin)<span class="badge b-green">Completed</span>@endif @if ($me->canView($e))<a class="btn sm" href="{{ route('people.show', $e) }}">Open Profile</a>@endif</div>
                </div>
            @endforeach
        </div>
        @else
            <div class="card empty">No onboarding checklists yet. They are created automatically when a candidate is hired.</div>
        @endif
    @endif
</div>
