<div>
    <div class="top"><div><h1>Onboarding &amp; Exit</h1><p class="sub">Checklists for joiners and leavers. Ticking a task is recorded in the audit history. Finished checklists are hidden after 7 days.</p></div></div>
    <div class="tabs">
        <a class="{{ $tab === 'onboarding' ? 'on' : '' }}" wire:click="$set('tab', 'onboarding')">Onboarding <span class="muted small">{{ $open->count() }}</span></a>
        <a class="{{ $tab === 'exit' ? 'on' : '' }}" wire:click="$set('tab', 'exit')">Exit <span class="muted small">{{ $exitsOpen->count() }}</span></a>
    </div>

    @if ($tab === 'exit')
        @php
            $xs = $exitsOpen->concat($exitsDone);
            $xcols = ['serving' => ['Serving Notice', collect()], 'closing' => ['Closing Out', collect()], 'ready' => ['Ready To Complete', collect()], 'done' => ['Completed', collect()]];
            foreach ($xs as $x) {
                $left = $x->tasks->whereNull('done_at')->count();
                $k = $x->status === 'Completed' ? 'done' : ($left === 0 ? 'ready' : ($x->last_working_day->isFuture() ? 'serving' : 'closing'));
                $xcols[$k][1]->push($x);
            }
        @endphp
        @if ($xs->isNotEmpty())
        <div class="board">
            @foreach ($xcols as $key => [$label, $items])
                <div class="bcol" wire:key="xc{{ $key }}">
                    <h3>{{ $label }} <span>{{ $items->count() }}</span></h3>
                    @forelse ($items as $x)
                        @php
                            $e = $x->employee; $n = $x->tasks->whereNotNull('done_at')->count(); $t = $x->tasks->count(); $fin = $x->status === 'Completed';
                            $isOpen = in_array('x'.$x->id, $openIds, true); $isMenu = $menuId === -$x->id;
                            $nextT = $x->tasks->first(fn ($tk) => ! $tk->done_at);
                            $days = today()->diffInDays($x->last_working_day, false);
                        @endphp
                        <div class="bk" style="{{ $focus === $e->code ? 'outline:2px solid var(--pri)' : '' }}" wire:key="ex{{ $x->id }}">
                            <div class="bk-h">
                                <x-avatar :employee="$e" />
                                <span class="bk-n"><b>{{ $e->name }}</b><small class="muted">{{ \App\Support\Text::title($x->reason) }} · last day {{ $x->last_working_day->format('j M y') }}</small></span>
                                <span class="bk-i">
                                    @if ($me->canView($e) && $key !== 'ready')<a class="ibtn" data-tip="Open Profile" href="{{ route('people.show', $e) }}"><x-ic name="eye" :size="15" /></a>@endif
                                    @if ($canTick && $key === 'ready')<button type="button" class="ibtn pri" data-tip="Complete Exit" wire:click="finishExit({{ $x->id }})" wire:confirm="Close the exit checklist for {{ $e->name }}?"><x-ic name="check" :size="15" /></button>@endif
                                    <span class="bk-m">
                                        <button type="button" class="ibtn" data-tip="More" wire:click="toggleMenu({{ -$x->id }})"><x-ic name="more" :size="15" /></button>
                                        @if ($isMenu)
                                            <div class="bk-menu" wire:click.outside="closeMenu">
                                                @if ($me->canView($e))<a href="{{ route('people.show', $e) }}"><x-ic name="users" :size="13" />Open Profile</a>@endif
                                                <a wire:click="toggleOpen('x{{ $x->id }}')" style="cursor:pointer"><x-ic name="check" :size="13" />{{ $isOpen ? 'Hide' : 'Show' }} The Checklist</a>
                                            </div>
                                        @endif
                                    </span>
                                </span>
                            </div>
                            <div class="bk-p"><div class="bar2"><i style="width:{{ $t ? max(3, $n / $t * 100) : 0 }}%;{{ $fin ? 'background:#16a34a' : '' }}"></i></div>
                                <button type="button" class="bk-t" wire:click="toggleOpen('x{{ $x->id }}')" data-tip="{{ $isOpen ? 'Hide The Checklist' : 'Show The Checklist' }}">{{ $n }}/{{ $t }} {{ $isOpen ? '▴' : '▾' }}</button></div>
                            @unless ($fin)
                                <div class="bk-s">
                                    @if ($key === 'serving'){{ $days <= 0 ? 'Last day is today' : $days.' '.($days == 1 ? 'day' : 'days').' left' }} · next: {{ $nextT?->title }}
                                    @elseif ($key === 'closing')The last day has passed · next: {{ $nextT?->title }}
                                    @else All tasks are done. Complete the exit to close it.@endif
                                </div>
                            @endunless
                            @unless ($fin)
                                @php $lb = \App\Support\Leave::exitBalance($e); @endphp
                                <div class="bk-s" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                                    <span>Annual leave left: <b>{{ rtrim(rtrim(number_format($lb, 1), '0'), '.') ?: '0' }} {{ $lb == 1 ? 'day' : 'days' }}</b>@if ($me->isHr() && $e->salary_sen && $lb > 0) (about RM{{ number_format($e->salary_sen / 100 / 26 * $lb, 2) }})@endif</span>
                                    @if ($canTick && $lb > 0)
                                        <select wire:change="setLeaveDecision({{ $x->id }}, $event.target.value)" style="height:26px;padding:0 8px;font-size:12px;width:auto"><option value="">Decide Later</option><option value="Contra" @selected($x->leave_decision === 'Contra')>Use Against Notice (Contra)</option><option value="Pay back" @selected($x->leave_decision === 'Pay back')>Pay Back</option></select>
                                    @elseif ($x->leave_decision)<span class="badge b-blue">{{ $x->leave_decision }}</span>@endif
                                </div>
                            @endunless
                            @if ($isOpen)
                                <div class="bk-ck">
                                    @foreach ($x->tasks as $task)
                                        <label class="chk"><input type="checkbox" @checked($task->done_at) @disabled($fin || ! $canTick) @if ($canTick && ! $fin) wire:click="toggleExit({{ $task->id }})" @endif> <span style="{{ $task->done_at ? 'text-decoration:line-through;color:var(--muted)' : '' }}">{{ $task->title }}</span></label>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @empty
                        <div class="muted small" style="padding:14px 6px;text-align:center">Nobody here</div>
                    @endforelse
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

        @php
            $obs = $open->concat($done);
            $cols = ['wait' => ['Waiting For Form', collect()], 'review' => ['Form Submitted', collect()], 'setup' => ['Setting Up', collect()], 'done' => ['Completed', collect()]];
            foreach ($obs as $o) {
                $fsx = \App\Support\FormLinks::current($o->employee);
                $acc = (bool) $o->tasks->firstWhere('key', 'form_signed')?->done_at;
                $k = $o->status === 'Completed' ? 'done' : ($acc ? 'setup' : ($fsx?->status === 'Submitted' ? 'review' : 'wait'));
                $cols[$k][1]->push([$o, $fsx]);
            }
        @endphp
        @if ($obs->isNotEmpty())
        <div class="board">
            @foreach ($cols as $key => [$label, $items])
                <div class="bcol" wire:key="bc{{ $key }}">
                    <h3>{{ $label }} <span>{{ $items->count() }}</span></h3>
                    @forelse ($items as [$o, $fs])
                        @php
                            $e = $o->employee; $n = $o->tasks->whereNotNull('done_at')->count(); $t = $o->tasks->count(); $fin = $o->status === 'Completed';
                            $next = $o->tasks->first(fn ($x) => ! $x->done_at && ! in_array($x->key, ['form_sent', 'form_signed'], true));
                            $stt = $fs?->status;
                        @endphp
                        @php $isOpen = in_array($o->id, $openIds, true); $isMenu = $menuId === $o->id; @endphp
                        <div class="bk" style="{{ $focus === $e->code ? 'outline:2px solid var(--pri)' : '' }}" wire:key="ob{{ $o->id }}">
                            <div class="bk-h">
                                <x-avatar :employee="$e" />
                                <span class="bk-n"><b>{{ $e->name }}</b><small class="muted">{{ $e->level->value }} · {{ $e->department->name }}</small></span>
                                <span class="bk-i">
                                    @if ($canTick && ! $fin && $key === 'wait')
                                        @if (! $fs)<button type="button" class="ibtn pri" data-tip="Send Form Link" wire:click="sendFormLink({{ $o->id }})" wire:confirm="E-mail {{ $e->name }} a private link to fill in and sign the form online?"><x-ic name="mail" :size="15" /></button>
                                        @else<button type="button" class="ibtn pri" data-tip="Copy Link" wire:click="copyFormLink({{ $e->id }})" wire:confirm="Make a new link and copy it? The old link stops working."><x-ic name="copy" :size="15" /></button>
                                            <button type="button" class="ibtn" data-tip="Send New Link By E-mail" wire:click="sendFormLink({{ $o->id }})" wire:confirm="E-mail {{ $e->name }} a private link to fill in and sign the form online?"><x-ic name="mail" :size="15" /></button>@endif
                                    @elseif ($canTick && $key === 'review')<a class="ibtn pri" data-tip="Review And Accept" href="{{ route('people.information', $e) }}"><x-ic name="eye" :size="15" /></a>
                                    @elseif ($key === 'setup' && $me->seesAll() && $e->details?->form_path)<a class="ibtn" data-tip="Download Signed PDF" href="{{ route('people.form', $e) }}"><x-ic name="download" :size="15" /></a>@endif
                                    <span class="bk-m">
                                        <button type="button" class="ibtn" data-tip="More" wire:click="toggleMenu({{ $o->id }})"><x-ic name="more" :size="15" /></button>
                                        @if ($isMenu)
                                            <div class="bk-menu" wire:click.outside="closeMenu">
                                                @if ($canTick && ! $fin && $key !== 'review')<a href="{{ route('people.information', $e) }}"><x-ic name="edit" :size="13" />Fill In For Them</a>@endif
                                                @if (! $fin && \App\Models\DocumentTemplate::where('slug', 'employee-information-form')->exists())<a href="{{ route('templates.download', 'employee-information-form') }}"><x-ic name="download" :size="13" />Blank Form</a>@endif
                                                @if ($me->canView($e))<a href="{{ route('people.show', $e) }}"><x-ic name="users" :size="13" />Open Profile</a>@endif
                                                @if ($fin && $me->seesAll() && $e->details?->form_path)<a href="{{ route('people.form', $e) }}"><x-ic name="download" :size="13" />Download Signed PDF</a>@endif
                                            </div>
                                        @endif
                                    </span>
                                </span>
                            </div>
                            <div class="bk-p"><div class="bar2"><i style="width:{{ $t ? max(3, $n / $t * 100) : 0 }}%;{{ $fin ? 'background:#16a34a' : '' }}"></i></div>
                                <button type="button" class="bk-t" wire:click="toggleOpen({{ $o->id }})" data-tip="{{ $isOpen ? 'Hide The Checklist' : 'Show The Checklist' }}">{{ $n }}/{{ $t }} {{ $isOpen ? '▴' : '▾' }}</button></div>
                            @unless ($fin)
                                <div class="bk-s">
                                    @if ($key === 'wait')@if ($fs && $fs->sent_at)Link sent {{ $fs->sent_at->diffForHumans() }}@if ($fs->expires_at) · valid until {{ $fs->expires_at->format('j M y') }}@endif @else The form link has not been sent yet @endif
                                    @elseif ($key === 'review'){{ $e->name }} signed it. Check it and accept.
                                    @else Next: {{ $next?->title ?? 'Finish the checklist' }}@endif
                                </div>
                            @endunless
                            @if ($isOpen)<div class="bk-ck">@include('livewire.onboarding._checklist')</div>@endif
                        </div>
                    @empty
                        <div class="muted small" style="padding:14px 6px;text-align:center">{{ $key === 'review' ? 'No forms to review' : 'Nobody here' }}</div>
                    @endforelse
                </div>
            @endforeach
        </div>
        @else
            <div class="card empty">No onboarding checklists yet. They are created automatically when a candidate is hired.</div>
        @endif
    @endif
</div>
