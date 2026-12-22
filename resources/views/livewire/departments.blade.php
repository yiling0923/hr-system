@php
    $pal = ['#7c5cf0', '#0ea5a4', '#3b6cf0', '#f59e0b', '#ec4899', '#10b981', '#f97316', '#6366f1', '#06b6d4', '#84cc16', '#ef4444'];
@endphp
<div class="dpt">
    <div class="top">
        <div><h1>Departments &amp; Teams</h1><p class="sub">{{ $depts->count() }} departments · {{ $depts->sum('employees_count') }} people · maintained by HR, the GM and the CEO</p></div>
        <div><button type="button" class="btn pri" wire:click="createDept"><x-ic name="plus" :size="15" />Add Department</button></div>
    </div>

    <div class="dpt-g">
        <div class="dpt-l">
            @foreach ($depts as $i => $d)
                <a class="dpt-i {{ $sel && $sel->id === $d->id ? 'on' : '' }}" wire:key="d{{ $d->id }}" wire:click="select('{{ $d->code }}')">
                    <span class="dpt-dot" style="background:{{ $pal[$i % count($pal)] }}"></span>{{ $d->name }}<span class="dpt-n">{{ $d->employees_count }}</span>
                </a>
            @endforeach
        </div>

        @if ($sel)
            @php $list = ($teams[$sel->id] ?? collect())->sortBy('team'); $max = max(1, $list->max('c') ?? 1); @endphp
            <div class="dpt-r" wire:key="sel{{ $sel->id }}">
                <div class="dpt-ban">
                    <div><h2>{{ $sel->name }}</h2><div class="s">{{ $sel->employees_count }} {{ $sel->employees_count === 1 ? 'person' : 'people' }}</div></div>
                    <div class="dpt-hd">
                        @if ($sel->head)
                            <x-avatar :employee="$sel->head" />
                            <div><a href="{{ route('people.show', $sel->head->code) }}"><b>{{ $sel->head->name }}</b></a><div class="s">Head of Department</div></div>
                        @else
                            <div><b>No Head set</b><div class="s">Promote someone on their profile</div></div>
                        @endif
                    </div>
                    <div class="dpt-bacts">
                        <button type="button" class="ibtn" data-tip="Edit Department" wire:click="editDept({{ $sel->id }})"><x-ic name="edit" :size="16" /></button>
                        @if ($sel->code !== 'EXEC')<button type="button" class="ibtn" data-tip="Remove Department" wire:click="removeDept({{ $sel->id }})" wire:confirm="Remove the {{ $sel->name }} department?"><x-ic name="trash" :size="16" /></button>@endif
                    </div>
                </div>
                <div class="dpt-b">
                    <div class="dpt-tiles">
                        <div class="dpt-t" style="background:#dfe9ff;color:#1b3a8a"><small>People</small><b>{{ $sel->employees_count }}</b></div>
                        <div class="dpt-t" style="background:#d9f5e8;color:#0b6b43"><small>Teams</small><b>{{ $list->count() }}</b></div>
                        <div class="dpt-t" style="background:#ffeec2;color:#8a5a00"><small>Open Positions</small><b>{{ $open }}</b></div>
                    </div>
                    <div class="dpt-sec"><h3>Teams</h3><div style="display:flex;gap:6px"><button type="button" class="btn sm dpt-b1" wire:click="addPeople"><x-ic name="users" :size="14" />Add People</button><button type="button" class="btn sm dpt-b2" wire:click="createTeam"><x-ic name="plus" :size="14" />Add Team</button></div></div>
                    <div class="tw">
                        <table>
                            <thead><tr><th>Team</th><th>People</th><th></th></tr></thead>
                            <tbody>
                            @forelse ($list as $t)
                                <tr wire:key="t{{ $sel->id }}{{ $t->team }}">
                                    <td><a class="dpt-tl" wire:click="$set('teamFilter', @js($t->team))" style="cursor:pointer"><b>{{ $t->team }}</b></a></td>
                                    <td data-sort="{{ $t->c }}"><span class="dpt-bar" style="width:{{ max(14, (int) round($t->c / $max * 90)) }}px"></span>{{ $t->c }}</td>
                                    <td><div class="acts" style="justify-content:flex-end">
                                        <button type="button" class="ibtn" wire:click="editTeam(@js($t->team))" data-tip="Rename"><x-ic name="edit" :size="15" /></button>
                                        <a class="ibtn" href="{{ route('people', ['dept' => $sel->id, 'team' => $t->team]) }}" data-tip="View People"><x-ic name="users" :size="15" /></a>
                                        <button type="button" class="ibtn no" wire:click="clearTeam(@js($t->team))" wire:confirm="Remove the team {{ $t->team }}? Its {{ $t->c }} people will have no team." data-tip="Remove"><x-ic name="trash" :size="15" /></button>
                                    </div></td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="empty">No teams in this department yet. @if ($sel->employees_count === 0) Use Add People to move staff in first, then add a team. @else Use Add Team to start one. @endif</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="dpt-sec" style="margin-top:16px"><h3>People ({{ $people->count() }})</h3>
                        <div class="dpt-chips" style="margin:0">
                            <a class="dpt-c {{ $teamFilter === '' ? 'on' : '' }}" wire:click="$set('teamFilter', '')">All</a>
                            @foreach ($list as $t)<a class="dpt-c {{ $teamFilter === $t->team ? 'on' : '' }}" wire:key="f{{ $loop->index }}" wire:click="$set('teamFilter', @js($t->team))">{{ $t->team }}</a>@endforeach
                            @if ($list->isNotEmpty())<a class="dpt-c {{ $teamFilter === '__none' ? 'on' : '' }}" wire:click="$set('teamFilter', '__none')">No Team</a>@endif
                        </div>
                    </div>
                    <div class="tw">
                        <table>
                            <thead><tr><th>Name</th><th>Level</th><th>Team</th><th>Reports To</th><th>Status</th></tr></thead>
                            <tbody>
                            @forelse ($people as $e)
                                <tr wire:key="pp{{ $e->id }}" class="rowlink">
                                    <td><a class="who" href="{{ route('people.show', $e) }}"><x-avatar :employee="$e" /><b>{{ $e->name }}</b></a></td>
                                    <td>{{ $e->level->value }}</td>
                                    <td>{{ $e->team ?: '—' }}</td>
                                    <td>{{ $e->manager?->name ?? '—' }}</td>
                                    <td><span class="badge {{ $e->status->badge() }}">{{ $e->status->value }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="empty">No people here{{ $teamFilter !== '' ? ' for this team' : ' yet. Use Add People to move staff in' }}.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif
    </div>

    @if ($deptForm)
        <div class="ov"><form class="mdl" wire:submit="saveDept">
            <div class="mh"><div class="mt"><h3>{{ $editingId ? 'Edit Department' : 'Add Department' }}</h3></div><button type="button" class="ibtn" wire:click="$set('deptForm', false)"><x-ic name="x" /></button></div>
            <div class="mb">
                <div class="fld"><label>Department Name<span class="req">*</span></label><input wire:model="name" maxlength="60">@error('name')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="$set('deptForm', false)">Cancel</button><button class="btn pri">Save</button></div>
        </form></div>
    @endif

    @if ($teamForm)
        <div class="ov"><form class="mdl" wire:submit="saveTeam">
            <div class="mh"><div class="mt"><h3>Rename Team</h3></div><button type="button" class="ibtn" wire:click="$set('teamForm', false)"><x-ic name="x" /></button></div>
            <div class="mb">
                <div class="fld"><label>Team Name<span class="req">*</span></label><input wire:model="teamName" maxlength="60">@error('teamName')<div class="ferr">{{ $message }}</div>@enderror</div>
                <p class="sub">Use the name of another team to merge the two.</p>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="$set('teamForm', false)">Cancel</button><button class="btn pri">Save</button></div>
        </form></div>
    @endif

    @if ($newTeamForm && $sel)
        <div class="ov"><form class="mdl dpt-m" wire:submit="saveNewTeam">
            <div class="mh"><div class="mt"><h3>Add Team To {{ $sel->name }}</h3></div><button type="button" class="ibtn" wire:click="$set('newTeamForm', false)"><x-ic name="x" /></button></div>
            <div class="dpt-steps">
                <span class="dpt-sn {{ $nStep === 1 ? 'on' : 'done' }}">{{ $nStep === 1 ? '1' : '✓' }}</span><b class="{{ $nStep === 1 ? '' : 'muted' }}">Choose People</b>
                <span class="dpt-sl"></span>
                <span class="dpt-sn {{ $nStep === 2 ? 'on' : '' }}">2</span><b class="{{ $nStep === 2 ? '' : 'muted' }}">Team &amp; Confirm</b>
            </div>
            <div class="mb">
                @if ($nStep === 1)
                    <div class="fld"><input wire:model.live.debounce.250ms="nSearch" placeholder="Search by name"></div>
                    <div class="dpt-pick dpt-box" style="margin-top:6px">
                        @forelse ($members as $m)
                            <label wire:key="nm{{ $m->id }}"><input type="checkbox" value="{{ $m->id }}" wire:model.live="newTeamPeople"><x-avatar :employee="$m" /><span class="dpt-nm">{{ $m->name }}</span>@if ($m->team)<span class="dpt-tag">{{ $m->team }}</span>@endif</label>
                        @empty
                            <span class="muted" style="padding:6px">{{ $sel->employees_count === 0 ? 'Nobody is in this department yet. Use Add People first.' : 'No one found' }}</span>
                        @endforelse
                    </div>
                    @error('newTeamPeople')<div class="ferr">{{ $message }}</div>@enderror
                @else
                    <div class="dpt-sum">@foreach ($nPicked as $m)<span class="dpt-pill" wire:key="np{{ $m->id }}">{{ $m->name }}</span>@endforeach</div>
                    <div class="fld"><label>Team Name<span class="req">*</span></label><input wire:model="teamName" maxlength="60" placeholder="e.g. Payments">@error('teamName')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="note blue" style="margin-top:8px">{{ $nPicked->count() }} {{ $nPicked->count() === 1 ? 'person joins' : 'people join' }} this team in <b>{{ $sel->name }}</b>. Anyone who was in another team moves out of it.</div>
                @endif
            </div>
            <div class="mf">
                @if ($nStep === 1)
                    <span class="muted" style="margin-right:auto">{{ count($newTeamPeople) }} selected</span>
                    <button type="button" class="btn" wire:click="$set('newTeamForm', false)">Cancel</button><button type="button" class="btn pri" wire:click="nNext">Next →</button>
                @else
                    <button type="button" class="btn" wire:click="nBack">← Back</button><button class="btn pri">Save Team</button>
                @endif
            </div>
        </form></div>
    @endif

    @if ($peopleForm && $sel)
        @php $existing = ($teams[$sel->id] ?? collect())->sortBy('team')->pluck('team'); @endphp
        <div class="ov"><form class="mdl dpt-m" wire:submit="savePeople">
            <div class="mh"><div class="mt"><h3>Add People To {{ $sel->name }}</h3></div><button type="button" class="ibtn" wire:click="$set('peopleForm', false)"><x-ic name="x" /></button></div>
            <div class="dpt-steps">
                <span class="dpt-sn {{ $pStep === 1 ? 'on' : 'done' }}">{{ $pStep === 1 ? '1' : '✓' }}</span><b class="{{ $pStep === 1 ? '' : 'muted' }}">Choose People</b>
                <span class="dpt-sl"></span>
                <span class="dpt-sn {{ $pStep === 2 ? 'on' : '' }}">2</span><b class="{{ $pStep === 2 ? '' : 'muted' }}">Team &amp; Confirm</b>
            </div>
            <div class="mb">
                @if ($pStep === 1)
                    <div class="fld"><input wire:model.live.debounce.250ms="pSearch" placeholder="Search by name"></div>
                    <div class="dpt-chips">
                        <a class="dpt-c {{ $pDept === '' ? 'on' : '' }}" wire:click="$set('pDept', '')">All</a>
                        @foreach ($depts as $d)@if ($d->id !== $sel->id)<a class="dpt-c {{ $pDept === (string) $d->id ? 'on' : '' }}" wire:key="pc{{ $d->id }}" wire:click="$set('pDept', '{{ $d->id }}')">{{ $d->name }}</a>@endif @endforeach
                    </div>
                    <div class="dpt-pick dpt-box">
                        @forelse ($others as $m)
                            <label wire:key="o{{ $m->id }}"><input type="checkbox" value="{{ $m->id }}" wire:model.live="pPeople"><x-avatar :employee="$m" /><span class="dpt-nm">{{ $m->name }}</span><span class="dpt-tag">{{ $m->department->name }}</span></label>
                        @empty
                            <span class="muted" style="padding:6px">No one found</span>
                        @endforelse
                    </div>
                    @error('pPeople')<div class="ferr">{{ $message }}</div>@enderror
                @else
                    <div class="dpt-sum">@foreach ($picked as $m)<span class="dpt-pill" wire:key="p{{ $m->id }}">{{ $m->name }}</span>@endforeach</div>
                    <div class="fld"><label>Team (Optional)</label><input wire:model="pTeam" maxlength="60" placeholder="e.g. Payments">@error('pTeam')<div class="ferr">{{ $message }}</div>@enderror</div>
                    @if ($existing->isNotEmpty())
                        <div class="dpt-chips">@foreach ($existing as $tn)<a class="dpt-c {{ $pTeam === $tn ? 'on' : '' }}" wire:key="et{{ $loop->index }}" wire:click="$set('pTeam', @js($tn))">{{ $tn }}</a>@endforeach</div>
                    @endif
                    <div class="note blue" style="margin-top:8px">{{ $picked->count() }} {{ $picked->count() === 1 ? 'person moves' : 'people move' }} to <b>{{ $sel->name }}</b>. Their manager becomes {{ $sel->head ? $sel->head->name : 'the GM (no Head set)' }}. It is saved in their job history.</div>
                @endif
            </div>
            <div class="mf">
                @if ($pStep === 1)
                    <span class="muted" style="margin-right:auto">{{ count($pPeople) }} selected</span>
                    <button type="button" class="btn" wire:click="$set('peopleForm', false)">Cancel</button><button type="button" class="btn pri" wire:click="pNext">Next →</button>
                @else
                    <button type="button" class="btn" wire:click="pBack">← Back</button><button class="btn pri">Move Here</button>
                @endif
            </div>
        </form></div>
    @endif
</div>
