<div>
    <div class="top">
        <div><h1>Departments &amp; Teams</h1><p class="sub">{{ $depts->count() }} departments · maintained by HR, the GM and the CEO. A Head of Department is set by promoting someone, on their profile.</p></div>
        <div><button type="button" class="btn pri" wire:click="createDept"><x-ic name="plus" :size="15" />Add Department</button></div>
    </div>

    <div class="card">
        <div class="tw">
            <table>
                <thead><tr><th>Code</th><th>Department</th><th>Head Of Department</th><th>People</th><th>Teams</th><th></th></tr></thead>
                <tbody>
                @foreach ($depts as $d)
                    <tr wire:key="d{{ $d->id }}" class="{{ $selected === $d->code ? 'sel' : '' }}" style="cursor:pointer" wire:click="select('{{ $d->code }}')">
                        <td class="idc">{{ $d->code }}</td>
                        <td><b>{{ $d->name }}</b></td>
                        <td>@if ($d->head)<a class="who" href="{{ route('people.show', $d->head->code) }}" wire:click.stop>{{ $d->head->name }}</a>@else<span class="muted">Not set</span>@endif</td>
                        <td data-sort="{{ $d->employees_count }}">{{ $d->employees_count }}</td>
                        <td data-sort="{{ ($teams[$d->id] ?? collect())->count() }}">{{ ($teams[$d->id] ?? collect())->count() }}</td>
                        <td><div class="acts" wire:click.stop>
                            <a class="ibtn" href="{{ route('people', ['dept' => $d->id]) }}" data-tip="View People"><x-ic name="users" :size="15" /></a>
                            <button type="button" class="ibtn" wire:click="editDept({{ $d->id }})" data-tip="Edit"><x-ic name="edit" :size="15" /></button>
                            @if ($d->code !== 'EXEC')
                                <button type="button" class="ibtn no" wire:click="removeDept({{ $d->id }})" wire:confirm="Remove the {{ $d->name }} department?" data-tip="Remove"><x-ic name="trash" :size="15" /></button>
                            @endif
                        </div></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @if ($sel)
        @php $list = ($teams[$sel->id] ?? collect())->sortBy('team'); @endphp
        <div class="card" style="margin-top:12px">
            <div class="top" style="margin:0 0 6px"><div><h2 style="margin:0">{{ $sel->name }} Teams</h2><p class="sub">A team is written on each person (People › Edit Details). Rename one here to change it for everyone in it.</p></div></div>
            <div class="tw">
                <table>
                    <thead><tr><th>Team</th><th>People</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($list as $t)
                        <tr wire:key="t{{ $sel->id }}{{ $t->team }}">
                            <td><b>{{ $t->team }}</b></td>
                            <td>{{ $t->c }}</td>
                            <td><div class="acts">
                                <a class="ibtn" href="{{ route('people', ['dept' => $sel->id, 'team' => $t->team]) }}" data-tip="View People"><x-ic name="users" :size="15" /></a>
                                <button type="button" class="ibtn" wire:click="editTeam(@js($t->team))" data-tip="Rename"><x-ic name="edit" :size="15" /></button>
                                <button type="button" class="ibtn no" wire:click="clearTeam(@js($t->team))" wire:confirm="Remove the team {{ $t->team }}? Its {{ $t->c }} people will have no team." data-tip="Remove"><x-ic name="trash" :size="15" /></button>
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="empty">No teams in this department yet. Type a team name on a person's Edit Details to start one.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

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
</div>
