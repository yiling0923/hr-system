<div>
    <div class="top">
        <div>
            <h1>People</h1>
            <p class="sub">{{ $rows->count() }} of {{ $total }} records{{ $me->isHead() && ! $me->seesAll() ? ' (your department)' : '' }} · new people join through Recruitment</p>
        </div>
    </div>

    <div class="card">
        @if (count($selected))
            <div class="bulk">
                <b>{{ count($selected) }} selected</b>
                @if ($canBulk)
                    <button type="button" class="btn pri sm" wire:click="openBulk"><x-ic name="edit" :size="14" />Edit Fields</button>
                    <button type="button" class="btn sm" wire:click="openExtend"><x-ic name="redo" :size="14" />Extend Probation</button>
                @endif
                <button type="button" class="btn sm" wire:click="exportCsv"><x-ic name="download" :size="14" />Export CSV</button>
                <button type="button" class="btn sm" wire:click="clearSelection"><x-ic name="x" :size="14" />Clear</button>
            </div>
        @endif

        <div class="tb">
            <div class="sbx"><x-ic name="search" :size="17" /><input wire:model.live.debounce.250ms="search" placeholder="{{ $me->seesAll() ? 'Search by name, ID, IC number, e-mail, team or department…' : 'Search by name, ID, e-mail, team or department…' }}" autocomplete="off"></div>
            <div class="tbf">
                @if ($departments->isNotEmpty())
                    <select wire:model.live="department" class="{{ $department ? 'act' : '' }}">
                        <option value="">All Departments</option>
                        @foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach
                    </select>
                @endif
                <select wire:model.live="level" class="{{ $level ? 'act' : '' }}">
                    <option value="">All Levels</option>
                    @foreach ($levels as $l)<option value="{{ $l->value }}">{{ $l->value }}</option>@endforeach
                </select>
                <select wire:model.live="status" class="{{ $status ? 'act' : '' }}">
                    <option value="">All Statuses</option>
                    @foreach ($statuses as $s)<option value="{{ $s->value }}">{{ $s->value }}</option>@endforeach
                </select>
                <select wire:model.live="team" class="{{ $team ? 'act' : '' }}">
                    <option value="">All Teams</option>
                    @foreach ($teams as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach
                </select>
                <select wire:model.live="manager" class="{{ $manager ? 'act' : '' }}">
                    <option value="">All Managers</option>
                    @foreach ($managers as $m)<option value="{{ $m->id }}">{{ $m->name }}</option>@endforeach
                </select>
                @if ($filtered)<button type="button" class="btn sm" wire:click="clearFilters"><x-ic name="x" :size="14" />Clear Filters</button>@endif
                @unless (count($selected))
                    <button type="button" class="btn sm" wire:click="exportCsv" data-tip="Export what is shown"><x-ic name="download" :size="14" />Export CSV</button>
                @endunless
                <span class="cnt">{{ $rows->count() }} of {{ $total }} People</span>
            </div>
        </div>

        <div class="tw">
            <table class="ppl">
                <thead>
                <tr>
                    <th style="width:34px"><input type="checkbox" aria-label="Select all shown" @checked($rows->count() && count($selected) === $rows->count()) wire:click="{{ count($selected) === $rows->count() ? 'clearSelection' : 'selectAll' }}"></th>
                    <th>ID</th><th>Name</th><th>{{ $me->seesAll() ? 'IC / Passport' : 'IC Number' }}</th><th>Department</th><th>Team</th>
                    <th data-sort-labels="Least Senior First|Most Senior First">Level</th><th>Status</th><th>Manager</th><th>Joined</th><th></th>
                </tr>
                </thead>
                <tbody>
                @forelse ($rows as $e)
                    <tr wire:key="p{{ $e->id }}" class="{{ in_array((string) $e->id, $selected, true) ? 'sel' : '' }}">
                        <td><input type="checkbox" value="{{ $e->id }}" wire:model.live="selected" aria-label="Select {{ $e->name }}"></td>
                        <td class="idc">{{ $e->code }}</td>
                        <td><a class="who" href="{{ route('people.show', $e) }}"><x-avatar :employee="$e" /><b>{{ $e->name }}</b>@if (in_array($e->id, $dups, true) && $me->canSeeSensitive($e) && $e->id_number)<small class="duptag" title="Another person has the same name. Tell them apart by IC number.">IC …{{ substr(preg_replace('/[^A-Za-z0-9]/', '', $e->id_number), -4) }}</small>@endif</a></td>
                        <td class="idc">{{ $me->canSeeSensitive($e) ? ($e->id_number ?: '—') : \App\Support\IdNumber::mask($e->id_number) }}</td>
                        <td>{{ $e->department->name }}</td>
                        <td>{{ $e->team ?: '—' }}</td>
                        <td data-sort="{{ 8 - $e->level->rank() }}"><span class="badge b-blue">{{ $e->level->value }}</span></td>
                        <td><span class="badge {{ $e->status->badge() }}">{{ $e->status->value }}</span></td>
                        <td>{{ $e->manager?->name ?? '—' }}</td>
                        <td style="white-space:nowrap" data-sort="{{ $e->joined_on?->format('Y-m-d') }}">{{ $e->joined_on?->format('j M y') ?? '—' }}</td>
                        <td><div class="acts"><button type="button" class="ibtn" wire:click="$dispatch('peek', { code: '{{ $e->code }}' })" data-tip="View Profile"><x-ic name="eye" :size="15" /></button></div></td>
                    </tr>
                @empty
                    <tr><td colspan="11" class="empty">No matches</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($extOpen)
        <div class="ov" wire:key="ext-modal">
            <form class="mdl" wire:submit="applyExtend">
                <div class="mh"><div class="mt"><h3>Extend Probation — {{ $extendRows->count() }} People</h3></div><button type="button" class="ibtn" wire:click="closeExtend"><x-ic name="x" /></button></div>
                <div class="mb">
                    <div class="names">@foreach ($extendRows->take(8) as $s)<span class="chip"><x-avatar :employee="$s" class="sm" />{{ $s->name }}</span>@endforeach @if ($extendRows->count() > 8)<span class="chip">+{{ $extendRows->count() - 8 }} more</span>@endif</div>
                    @if (count($selected) > $extendRows->count())<p class="small muted">{{ count($selected) - $extendRows->count() }} selected {{ count($selected) - $extendRows->count() === 1 ? 'is' : 'are' }} not on probation and will be skipped.</p>@endif
                    <div class="fld"><label>Extend By<span class="req">*</span></label><select wire:model="extMonths"><option value="1">1 month</option><option value="2">2 months</option><option value="3">3 months</option></select></div>
                    <div class="fld"><label>Reason<span class="req">*</span></label><textarea wire:model="extReason" rows="2"></textarea>@error('extReason')<div class="ferr">{{ $message }}</div>@enderror</div>
                </div>
                <div class="mf"><button type="button" class="btn" wire:click="closeExtend">Cancel</button><button class="btn pri">Extend All</button></div>
            </form>
        </div>
    @endif

    @if ($bulkOpen)
        <div class="ov" wire:key="bulk-modal">
            <form class="mdl wide" wire:submit="applyBulk">
                <div class="mh"><div class="mt"><h3>Bulk Edit — {{ count($selected) }} People</h3></div><button type="button" class="ibtn" wire:click="closeBulk"><x-ic name="x" /></button></div>
                <div class="mb">
                    <div class="names">@foreach ($selectedRows->take(8) as $s)<span class="chip"><x-avatar :employee="$s" class="sm" />{{ $s->name }}</span>@endforeach @if ($selectedRows->count() > 8)<span class="chip">+{{ $selectedRows->count() - 8 }} more</span>@endif</div>
                    <div class="chg">
                        <h5>Organisation</h5>
                        <div class="row2">
                            <div class="fld"><label>Department</label>
                                <select wire:model="bDept"><option value="">— No Change —</option>@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></div>
                            <div class="fld"><label>Reports To</label>
                                <select wire:model="bMgr"><option value="">— No Change —</option><option value="auto">Head Of The (New) Department</option>@foreach ($bulkManagers as $m)<option value="{{ $m->id }}">{{ $m->name }} · {{ $m->level->value }}</option>@endforeach</select></div>
                        </div>
                        <div class="row2">
                            <div class="fld"><label>Team (Blank = No Change)</label><input wire:model="bTeam" maxlength="60"></div>
                            <label class="chk" style="margin-top:22px"><input type="checkbox" wire:model="bClearTeam"> Clear Team</label>
                        </div>
                    </div>
                    <div class="chg">
                        <h5>Salary <span style="text-transform:none;letter-spacing:0">(HR, CEO, GM only)</span></h5>
                        <div class="row2">
                            <div class="fld"><label>Change</label>
                                <select wire:model="bSalaryMode"><option value="">— No Change —</option><option value="set">Set To Amount</option><option value="pct">Increase By %</option><option value="amt">Increase By Amount</option></select></div>
                            <div class="fld"><label>Value</label><input wire:model="bSalaryValue" inputmode="decimal">@error('bSalaryValue')<div class="ferr">{{ $message }}</div>@enderror</div>
                        </div>
                    </div>
                    <p class="small muted" style="margin:0 0 10px">Level changes are not bulk-editable: use Promote so the 3-month probation applies. Status changes go through the probation and exit flows.</p>
                    <div class="fld"><label>Reason<span class="req">*</span> (Saved In The Audit History)</label><textarea wire:model="bReason" rows="2"></textarea>@error('bReason')<div class="ferr">{{ $message }}</div>@enderror</div>
                </div>
                <div class="mf"><button type="button" class="btn" wire:click="closeBulk">Cancel</button><button class="btn pri">Apply Changes</button></div>
            </form>
        </div>
    @endif
</div>
