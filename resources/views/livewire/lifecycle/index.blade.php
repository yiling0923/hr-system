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
            <div class="tbf"><span class="cnt">{{ $rows->count() }} {{ $rows->count() === 1 ? 'Person' : 'People' }}</span></div></div>
        <div class="tw">
            <table>
                <thead><tr><th>ID</th><th>Name</th><th>Department</th><th>Level</th><th>Status</th><th>Period</th><th>Ends</th><th>Ext.</th><th></th></tr></thead>
                <tbody>
                @forelse ($rows as $e)
                    @php $days = $e->period_end ? (int) today()->diffInDays($e->period_end, false) : null; $decide = $me->canDecideLifecycle($e); @endphp
                    <tr wire:key="l{{ $e->id }}">
                        <td class="idc">{{ $e->code }}</td>
                        <td><a class="who" href="{{ route('people.show', $e) }}"><x-avatar :employee="$e" /><b>{{ $e->name }}</b></a></td>
                        <td>{{ $e->department->name }}</td>
                        <td><span class="badge b-blue">{{ $e->level->value }}</span></td>
                        <td><span class="badge {{ $e->status->badge() }}">{{ $e->status->value }}</span></td>
                        <td style="white-space:nowrap" data-sort="{{ $e->period_end?->format('Y-m-d') }}">{{ $e->period_start?->format('j M y') }} → {{ $e->period_end?->format('j M y') }}</td>
                        <td data-sort="{{ $days }}"><span class="badge {{ $days !== null && $days < 0 ? 'b-red' : ($days !== null && $days <= 14 ? 'b-orange' : 'b-blue') }}">{{ $days === null ? '—' : ($days < 0 ? abs($days).' days overdue' : ($days === 0 ? 'Today' : 'In '.$days.' days')) }}</span></td>
                        <td>{{ $e->extensions_count }}</td>
                        <td><div class="acts">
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
                            <a class="ibtn" href="{{ route('people.show', $e) }}" data-tip="View Profile"><x-ic name="eye" :size="15" /></a>
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="empty">Nobody is in an internship or probation period.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($modal === 'howto')
        <div class="ov"><div class="mdl">
            <div class="mh"><div class="mt"><h3>How Interns And Probation Work</h3></div><button type="button" class="ibtn" wire:click="close"><x-ic name="x" /></button></div>
            <div class="mb"><ul style="margin:0;padding-left:18px;line-height:1.8">
                <li><b>Interns</b> are 3 or 6 months. They can be converted to probation and stay in the company, or the internship ends.</li>
                <li><b>Probation</b> can be confirmed, extended or marked not passed. Not passed starts the exit.</li>
                <li><b>Promotion</b> carries 2 or 3 months of probation. If not passed, the person stays at the previous level.</li>
            </ul></div>
            <div class="mf"><button type="button" class="btn pri" wire:click="close">Close</button></div>
        </div></div>
    @elseif ($modal && $target)
        <div class="ov" wire:key="m-{{ $modal }}">
            <form class="mdl" wire:submit="{{ ['confirm' => 'confirmIt', 'extend' => 'extendIt', 'notpassed' => 'notPassedIt', 'convert' => 'convertIt', 'endintern' => 'endInternIt'][$modal] }}">
                <div class="mh"><div class="mt"><h3>{{ ['confirm' => 'Confirm', 'extend' => 'Extend Probation', 'notpassed' => 'Not Passed', 'convert' => 'Convert To Probation', 'endintern' => 'End Internship'][$modal] }}</h3><div class="ms">{{ $target->name }} · {{ $target->level->value }}</div></div><button type="button" class="ibtn" wire:click="close"><x-ic name="x" /></button></div>
                <div class="mb">
                    @if ($modal === 'confirm')
                        <p style="margin:0">{{ $target->status === \App\Enums\EmploymentStatus::PromotionProbation ? 'Confirm the promotion to '.$target->level->value.'?' : 'Confirm '.$target->name.' as a permanent employee?' }}</p>
                    @elseif ($modal === 'extend')
                        <div class="fld"><label>Extend By</label><select wire:model="months"><option value="1">1 month</option><option value="2">2 months</option><option value="3">3 months</option></select>@error('months')<div class="ferr">{{ $message }}</div>@enderror</div>
                        <div class="fld"><label>Reason (Saved In The Audit History)</label><textarea wire:model="reason" rows="2"></textarea>@error('reason')<div class="ferr">{{ $message }}</div>@enderror</div>
                    @elseif ($modal === 'notpassed')
                        @if ($target->status === \App\Enums\EmploymentStatus::PromotionProbation)
                            <p style="margin:0">Promotion not passed: {{ $target->name }} stays in the company and returns to <b>{{ $target->prev_level }}</b>. The department, manager and team are put back.</p>
                        @else
                            <p>Not passed starts the exit. A checklist is created and the person leaves after the last working day.</p>
                            <div class="fld"><label>Last Working Day</label><input type="date" wire:model="lastDay" min="{{ today()->format('Y-m-d') }}">@error('lastDay')<div class="ferr">{{ $message }}</div>@enderror</div>
                        @endif
                        @error('reason')<div class="ferr">{{ $message }}</div>@enderror
                    @elseif ($modal === 'convert')
                        <p class="small muted" style="margin-top:0">{{ $target->name }} stays in the company and starts a {{ config('hr.probation_months') }}-month probation.</p>
                        <div class="fld"><label>Level</label><select wire:model="level"><option>Junior 1</option><option>Junior 2</option></select>@error('level')<div class="ferr">{{ $message }}</div>@enderror</div>
                    @elseif ($modal === 'endintern')
                        <div class="fld"><label>Last Working Day</label><input type="date" wire:model="lastDay" min="{{ today()->format('Y-m-d') }}">@error('lastDay')<div class="ferr">{{ $message }}</div>@enderror</div>
                        @error('reason')<div class="ferr">{{ $message }}</div>@enderror
                    @endif
                </div>
                <div class="mf"><button type="button" class="btn" wire:click="close">Cancel</button><button class="btn pri {{ in_array($modal, ['notpassed', 'endintern']) && $target->status !== \App\Enums\EmploymentStatus::PromotionProbation ? 'danger' : '' }}">{{ ['confirm' => 'Confirm', 'extend' => 'Extend', 'notpassed' => 'Record Decision', 'convert' => 'Convert', 'endintern' => 'End Internship'][$modal] }}</button></div>
            </form>
        </div>
    @endif
</div>
