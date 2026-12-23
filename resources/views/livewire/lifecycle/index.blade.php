<div>
    <div class="top">
        <div><h1>Probation &amp; Interns</h1><p class="sub">Everyone currently in an internship or probation period, soonest end date first.</p></div>
        <div style="display:flex;gap:8px"><button type="button" class="btn sm" wire:click="open('howto')"><x-ic name="clock" :size="15" />How It Works</button></div>
    </div>

    <div class="tabs">
        @foreach (['all' => 'All', 'int' => 'Interns', 'pro' => 'Probation', 'prm' => 'Promotion Probation'] as $k => $label)
            <a class="{{ $tab === $k ? 'on' : '' }}" wire:click="$set('tab', '{{ $k }}')">{{ $label }} <span class="muted small">{{ $counts[$k] }}</span></a>
        @endforeach
    </div>

    <div class="card">
        <div class="tb"><div class="sbx"><x-ic name="search" :size="17" /><input wire:model.live.debounce.250ms="search" placeholder="Search by name, ID or department…" autocomplete="off"></div>
            <div class="tbf">
                @if ($departments->isNotEmpty())<select wire:model.live="dept" class="{{ $dept ? 'act' : '' }}"><option value="">All Departments</option>@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>@endif
                <select wire:model.live="lvl" class="{{ $lvl ? 'act' : '' }}"><option value="">All Levels</option>@foreach ($levels as $l)<option>{{ $l }}</option>@endforeach</select>
                <span class="cnt">{{ $rows->count() }} {{ $rows->count() === 1 ? 'Person' : 'People' }}</span></div></div>
        @if (count($selected))
            <div class="bulk"><b>{{ count($selected) }} selected</b>
                <button type="button" class="btn pri sm" wire:click="openBulk('confirm')"><x-ic name="check" :size="14" />Confirm</button>
                <button type="button" class="btn sm" wire:click="openBulk('extend')"><x-ic name="redo" :size="14" />Extend</button>
                <button type="button" class="btn sm" wire:click="openBulk('convert')"><x-ic name="up" :size="14" />Convert Interns</button>
                <button type="button" class="btn sm" wire:click="exportCsv"><x-ic name="download" :size="14" />Export CSV</button>
                <button type="button" class="btn ghost sm" wire:click="clearSelection"><x-ic name="x" :size="14" />Clear</button></div>
        @endif
        <div class="tw">
            <table>
                <thead><tr>@if ($selectable)<th style="width:36px"><input type="checkbox" class="cb" title="Select all" @checked(! array_diff($selectable, $selected)) wire:click="$set('selected', {{ ! array_diff($selectable, $selected) ? '[]' : json_encode($selectable) }})"></th>@endif<th>ID</th><th>Name</th><th>Department</th><th>Level</th><th>Status</th><th>Period</th><th>Ends</th><th>Ext.</th><th></th></tr></thead>
                <tbody>
                @forelse ($rows as $e)
                    @php $days = $e->period_end ? (int) today()->diffInDays($e->period_end, false) : null; $decide = $me->canDecideLifecycle($e); @endphp
                    <tr wire:key="l{{ $e->id }}" class="{{ in_array((string) $e->id, $selected, true) ? 'sel' : '' }}">
                        @if ($selectable)<td>@if ($decide)<input type="checkbox" class="cb" value="{{ $e->id }}" wire:model.live="selected">@endif</td>@endif
                        <td class="idc">{{ $e->code }}</td>
                        <td><a class="who" href="{{ route('people.show', $e) }}"><x-avatar :employee="$e" /><b>{{ $e->name }}</b></a></td>
                        <td>{{ $e->department->name }}</td>
                        <td><span class="badge b-blue">{{ $e->level->value }}</span>@if ($e->status === \App\Enums\EmploymentStatus::PromotionProbation && $e->prev_level)<div class="small muted">was {{ $e->prev_level }}</div>@endif</td>
                        <td><span class="badge {{ $e->status->badge() }}">{{ $e->status->value }}</span></td>
                        <td style="white-space:nowrap" data-sort="{{ $e->period_end?->format('Y-m-d') }}">{{ $e->period_start?->format('j M y') }} → {{ $e->period_end?->format('j M y') }}</td>
                        <td data-sort="{{ $days }}"><span class="badge {{ $days !== null && $days < 0 ? 'b-red' : ($days !== null && $days <= 14 ? 'b-orange' : 'b-blue') }}">{{ $days === null ? '—' : ($days < 0 ? abs($days).' days overdue' : ($days === 0 ? 'Today' : 'In '.$days.' days')) }}</span></td>
                        <td>{{ $e->extensions_count }}</td>
                        <td><div class="acts acts4">
                            <a class="ibtn" href="{{ route('people.show', $e) }}" data-tip="View Profile"><x-ic name="eye" :size="15" /></a>
                            @if ($decide)
                                @if ($e->status === \App\Enums\EmploymentStatus::Intern)
                                    <button type="button" class="ibtn ok" wire:click="open('convert', {{ $e->id }})" data-tip="Convert To Probation"><x-ic name="trend" :size="15" /></button>
                                    <button type="button" class="ibtn no" wire:click="open('endintern', {{ $e->id }})" data-tip="End Internship"><x-ic name="x" :size="15" /></button>
                                @else
                                    <button type="button" class="ibtn ok" wire:click="open('confirm', {{ $e->id }})" data-tip="Confirm"><x-ic name="check" :size="15" /></button>
                                    <button type="button" class="ibtn" wire:click="open('extend', {{ $e->id }})" data-tip="Extend Probation"><x-ic name="redo" :size="15" /></button>
                                    <button type="button" class="ibtn no" wire:click="open('notpassed', {{ $e->id }})" data-tip="Not Passed"><x-ic name="x" :size="15" /></button>
                                @endif
                            @endif
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="empty">Nobody is in an internship or probation period.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($modal === 'howto')
        <div class="ov"><div class="mdl">
            <div class="mh"><div class="mt"><h3>How Interns And Probation Work</h3></div><button type="button" class="ibtn" wire:click="close"><x-ic name="x" /></button></div>
            <div class="mb" style="padding-bottom:18px"><ul style="margin:0;padding-left:18px;line-height:1.8">
                <li><b>Interns</b> are 3 or 6 months. They can be converted to probation and stay in the company, or the internship ends.</li>
                <li><b>Probation</b> can be confirmed, extended or marked not passed. Not passed starts the exit.</li>
                <li><b>Promotion</b> carries 2, 3 or 6 months of probation. If not passed, the person stays at the previous level.</li>
            </ul></div>
        </div></div>
    @elseif (in_array($modal, ['bulk-confirm', 'bulk-extend', 'bulk-convert'], true))
        @php $kind = substr($modal, 5); $el = $picked->filter(fn ($e) => $kind === 'convert' ? $e->status === \App\Enums\EmploymentStatus::Intern : $e->status !== \App\Enums\EmploymentStatus::Intern); @endphp
        <div class="ov" wire:key="m-{{ $modal }}">
            <form class="mdl" wire:submit="bulkRun">
                <div class="mh"><div class="mt"><h3>{{ ['confirm' => 'Confirm', 'extend' => 'Extend Probation', 'convert' => 'Convert To Probation'][$kind] }} — {{ $el->count() }} {{ $el->count() === 1 ? 'Person' : 'People' }}</h3></div><button type="button" class="ibtn" wire:click="close"><x-ic name="x" /></button></div>
                <div class="mb">
                    <div class="names" style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px">@foreach ($el->take(8) as $p)<span class="chip">{{ $p->name }}</span>@endforeach @if ($el->count() > 8)<span class="chip">+{{ $el->count() - 8 }} more</span>@endif</div>
                    @if ($picked->count() > $el->count())<p class="small muted">{{ $picked->count() - $el->count() }} selected {{ $picked->count() - $el->count() === 1 ? 'is' : 'are' }} not eligible and will be skipped.</p>@endif
                    @if ($kind === 'confirm')
                        <p style="margin:0">They become permanent employees at their current level.</p>
                    @elseif ($kind === 'extend')
                        <div class="note blue"><x-ic name="clock" :size="15" /><span><b>The probation end date moves later</b> by the months you choose. A reason is kept in the audit history.</span></div>
                        <div class="fld"><label>Extend By<span class="req">*</span></label><select wire:model="months"><option value="1">1 month</option><option value="2">2 months</option><option value="3">3 months</option></select></div>
                        <div class="fld"><label>Reason<span class="req">*</span></label><textarea wire:model="reason" rows="2"></textarea>@error('reason')<div class="ferr">{{ $message }}</div>@enderror</div>
                    @else
                        <p class="small muted" style="margin-top:0">They stay in the company. Internship ends and probation starts today.</p>
                        <div class="fld"><label>New Level<span class="req">*</span></label><select wire:model="level"><option>Junior 1</option><option>Junior 2</option><option>Senior 1</option></select></div>
                        <div class="fld"><label>Probation Length<span class="req">*</span></label><select wire:model="months">@foreach ([1, 2, 3, 6] as $n)<option value="{{ $n }}">{{ $n }} {{ $n === 1 ? 'month' : 'months' }}</option>@endforeach</select></div>
                    @endif
                </div>
                <div class="mf"><button type="button" class="btn" wire:click="close">Cancel</button><button class="btn pri">{{ ['confirm' => 'Confirm All', 'extend' => 'Extend All', 'convert' => 'Convert All'][$kind] }}</button></div>
            </form>
        </div>
    @elseif ($modal && $target)
        <div class="ov" wire:key="m-{{ $modal }}">
            <form class="mdl" wire:submit="{{ ['confirm' => 'confirmIt', 'extend' => 'extendIt', 'notpassed' => 'notPassedIt', 'convert' => 'convertIt', 'endintern' => 'endInternIt'][$modal] }}">
                <div class="mh"><div class="mt"><h3>{{ ['confirm' => 'Confirm', 'extend' => 'Extend Probation', 'notpassed' => 'Not Passed', 'convert' => 'Convert To Probation', 'endintern' => 'End Internship'][$modal] }}</h3><div class="ms">{{ $target->name }} · {{ $target->level->value }}</div></div><button type="button" class="ibtn" wire:click="close"><x-ic name="x" /></button></div>
                <div class="mb">
                    @if ($modal === 'confirm')
                        <div class="note ok"><x-ic name="check" :size="15" /><span><b>{{ $target->status === \App\Enums\EmploymentStatus::PromotionProbation ? 'Confirm the promotion to '.$target->level->value.'?' : 'Confirm '.$target->name.' as a permanent employee?' }}</b> This ends the probation.</span></div>
                        @include('livewire.people._salary-field', ['model' => 'salary', 'target' => $target])
                    @elseif ($modal === 'extend')
                        <div class="fld"><label>Extend By<span class="req">*</span></label><select wire:model="months"><option value="1">1 month</option><option value="2">2 months</option><option value="3">3 months</option></select>@error('months')<div class="ferr">{{ $message }}</div>@enderror</div>
                        <div class="fld"><label>Reason (Saved In The Audit History)<span class="req">*</span></label><textarea wire:model="reason" rows="2"></textarea>@error('reason')<div class="ferr">{{ $message }}</div>@enderror</div>
                    @elseif ($modal === 'notpassed')
                        @if ($target->status === \App\Enums\EmploymentStatus::PromotionProbation)
                            <div class="note"><x-ic name="alert" :size="15" /><span><b>Promotion not passed:</b> {{ $target->name }} stays in the company and returns to <b>{{ $target->prev_level }}</b>. The department, manager and team are put back.</span></div>
                        @else
                            <div class="note bad"><x-ic name="alert" :size="15" /><span><b>Not passed starts the exit.</b> A checklist is created and the person leaves after the last working day.</span></div>
                            <div class="fld"><label>Last Working Day<span class="req">*</span></label><input type="date" wire:model="lastDay" min="{{ today()->format('Y-m-d') }}">@error('lastDay')<div class="ferr">{{ $message }}</div>@enderror</div>
                        @endif
                        @error('reason')<div class="ferr">{{ $message }}</div>@enderror
                    @elseif ($modal === 'convert')
                        <div class="note pur"><x-ic name="users" :size="15" /><span><b>{{ $target->name }} stays in the company</b> and starts probation today.</span></div>
                        <div class="fld"><label>New Level<span class="req">*</span></label><select wire:model="level"><option>Junior 1</option><option>Junior 2</option><option>Senior 1</option></select>@error('level')<div class="ferr">{{ $message }}</div>@enderror</div>
                        @include('livewire.people._salary-field', ['model' => 'salary', 'target' => $target])
                        <div class="fld"><label>Probation Length<span class="req">*</span></label><select wire:model="months">@foreach ([1, 2, 3, 6] as $n)<option value="{{ $n }}">{{ $n }} {{ $n === 1 ? 'month' : 'months' }}</option>@endforeach</select>@error('months')<div class="ferr">{{ $message }}</div>@enderror</div>
                    @elseif ($modal === 'endintern')
                        <div class="note bad"><x-ic name="alert" :size="15" /><span><b>Ending the internship</b> starts the exit. A checklist is created and the person leaves after the last working day.</span></div>
                        <div class="fld"><label>Last Working Day<span class="req">*</span></label><input type="date" wire:model="lastDay" min="{{ today()->format('Y-m-d') }}">@error('lastDay')<div class="ferr">{{ $message }}</div>@enderror</div>
                        @error('reason')<div class="ferr">{{ $message }}</div>@enderror
                    @endif
                </div>
                <div class="mf"><button type="button" class="btn" wire:click="close">Cancel</button><button class="btn pri {{ in_array($modal, ['notpassed', 'endintern']) && $target->status !== \App\Enums\EmploymentStatus::PromotionProbation ? 'danger' : '' }}">{{ ['confirm' => 'Confirm', 'extend' => 'Extend', 'notpassed' => 'Record Decision', 'convert' => 'Convert', 'endintern' => 'End Internship'][$modal] }}</button></div>
            </form>
        </div>
    @endif
</div>
