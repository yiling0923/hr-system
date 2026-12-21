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
                    <div><h2>{{ $sel->name }}</h2><div class="s">Code {{ $sel->code }}</div></div>
                    <div class="dpt-hd">
                        @if ($sel->head)
                            <x-avatar :employee="$sel->head" />
                            <div><a href="{{ route('people.show', $sel->head->code) }}"><b>{{ $sel->head->name }}</b></a><div class="s">Head of Department</div></div>
                        @else
                            <div><b>No Head set</b><div class="s">Promote someone on their profile</div></div>
                        @endif
                    </div>
                    <div class="dpt-bacts">
                        <button type="button" class="btn" wire:click="editDept({{ $sel->id }})">Edit Department</button>
                        @if ($sel->code !== 'EXEC')<button type="button" class="btn" wire:click="removeDept({{ $sel->id }})" wire:confirm="Remove the {{ $sel->name }} department?">Remove</button>@endif
                    </div>
                </div>
                <div class="dpt-b">
                    <div class="dpt-tiles">
                        <div class="dpt-t" style="background:#dfe9ff;color:#1b3a8a"><small>People</small><b>{{ $sel->employees_count }}</b></div>
                        <div class="dpt-t" style="background:#d9f5e8;color:#0b6b43"><small>Teams</small><b>{{ $list->count() }}</b></div>
                        <div class="dpt-t" style="background:#ffeec2;color:#8a5a00"><small>Open Positions</small><b>{{ $open }}</b></div>
                    </div>
                    <div class="dpt-sec"><h3>Teams</h3><div style="display:flex;gap:6px"><button type="button" class="btn sm" wire:click="addPeople"><x-ic name="users" :size="14" />Add People</button><button type="button" class="btn sm" wire:click="createTeam"><x-ic name="plus" :size="14" />Add Team</button></div></div>
                    <div class="tw">
                        <table>
                            <thead><tr><th>Team</th><th>People</th><th></th></tr></thead>
                            <tbody>
                            @forelse ($list as $t)
                                <tr wire:key="t{{ $sel->id }}{{ $t->team }}">
                                    <td><b>{{ $t->team }}</b></td>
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
                </div>
            </div>
        @endif
    </div>

    @if ($deptForm)
        <div class="ov"><form class="mdl" wire:submit="saveDept">
            <div class="mh"><div class="mt"><h3>{{ $editingId ? 'Edit Department' : 'Add Department' }}</h3></div><button type="button" class="ibtn" wire:click="$set('deptForm', false)"><x-ic name="x" /></button></div>
            <div class="mb">
                <div class="fld"><label>Department Name</label><input wire:model="name" maxlength="60">@error('name')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Short Code</label><input wire:model="code" maxlength="10" placeholder="e.g. FIN">@error('code')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="$set('deptForm', false)">Cancel</button><button class="btn pri">Save</button></div>
        </form></div>
    @endif

    @if ($teamForm)
        <div class="ov"><form class="mdl" wire:submit="saveTeam">
            <div class="mh"><div class="mt"><h3>Rename Team</h3></div><button type="button" class="ibtn" wire:click="$set('teamForm', false)"><x-ic name="x" /></button></div>
            <div class="mb">
                <div class="fld"><label>Team Name</label><input wire:model="teamName" maxlength="60">@error('teamName')<div class="ferr">{{ $message }}</div>@enderror</div>
                <p class="sub">Use the name of another team to merge the two.</p>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="$set('teamForm', false)">Cancel</button><button class="btn pri">Save</button></div>
        </form></div>
    @endif

    @if ($newTeamForm && $sel)
        <div class="ov"><form class="mdl" wire:submit="saveNewTeam">
            <div class="mh"><div class="mt"><h3>Add Team To {{ $sel->name }}</h3></div><button type="button" class="ibtn" wire:click="$set('newTeamForm', false)"><x-ic name="x" /></button></div>
            <div class="mb">
                <div class="fld"><label>Team Name</label><input wire:model="teamName" maxlength="60" placeholder="e.g. Payments">@error('teamName')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Who Is In The Team</label>
                    <div class="dpt-pick" style="max-height:220px;overflow:auto;border:1px solid var(--line);border-radius:10px;padding:6px 10px">
                        @foreach ($members as $m)
                            <label><input type="checkbox" value="{{ $m->id }}" wire:model="newTeamPeople"> {{ $m->name }} @if ($m->team)<span class="muted">(now {{ $m->team }})</span>@endif</label>
                        @endforeach
                    </div>
                    @if ($members->isEmpty())<p class="sub">Nobody is in this department yet. Use Add People first.</p>@endif
                    @error('newTeamPeople')<div class="ferr">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="$set('newTeamForm', false)">Cancel</button><button class="btn pri">Save</button></div>
        </form></div>
    @endif

    @if ($peopleForm && $sel)
        <div class="ov"><form class="mdl" wire:submit="savePeople">
            <div class="mh"><div class="mt"><h3>Add People To {{ $sel->name }}</h3></div><button type="button" class="ibtn" wire:click="$set('peopleForm', false)"><x-ic name="x" /></button></div>
            <div class="mb">
                <p class="sub">This moves them from their current department. Their manager changes to the Head of {{ $sel->name }} (or the GM if there is none). It is recorded in their job history.</p>
                <div class="fld"><label>Find Person</label><input wire:model.live.debounce.250ms="pSearch" placeholder="Search by name"></div>
                <div class="dpt-pick" style="max-height:200px;overflow:auto;border:1px solid var(--line);border-radius:10px;padding:6px 10px">
                    @forelse ($others as $m)
                        <label wire:key="o{{ $m->id }}"><input type="checkbox" value="{{ $m->id }}" wire:model="pPeople"> {{ $m->name }} <span class="muted">({{ $m->department->name }})</span></label>
                    @empty
                        <span class="muted">No one found</span>
                    @endforelse
                </div>
                @error('pPeople')<div class="ferr">{{ $message }}</div>@enderror
                <div class="fld" style="margin-top:8px"><label>Team (Optional)</label><input wire:model="pTeam" maxlength="60" placeholder="e.g. Payments">@error('pTeam')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="$set('peopleForm', false)">Cancel</button><button class="btn pri">Move Here</button></div>
        </form></div>
    @endif
</div>
