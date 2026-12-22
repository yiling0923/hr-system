@php
    $person = function ($e, $cls = 'pr') {
        // a click opens the side drawer (a limited view for people you may not open in full)
        return ['tag' => 'div', 'href' => ' role="button" tabindex="0" style="cursor:pointer" onclick="Livewire.dispatch(\'peek\', { code: \''.$e->code.'\' })"'];
    };
@endphp
<div>
    <div class="top"><div><h1>Organisation Chart</h1><p class="sub">{{ $total }} people · {{ $depts->count() }} departments · {{ $edit ? 'edit mode: use the arrow on a person to move them' : 'click a person to open their details' }}</p></div>
        <div class="orgtools" wire:ignore.self>
            <span class="ozg"><button type="button" class="ibtn" data-org="out" data-tip="Zoom Out"><span class="ozs">−</span></button><button type="button" class="ozp" wire:ignore data-org="reset" data-tip="Back To 100%" id="orgPct">100%</button><button type="button" class="ibtn" data-org="in" data-tip="Zoom In"><span class="ozs">+</span></button></span>
            <button type="button" class="btn" data-org="export"><x-ic name="download" :size="15" />Export Image</button>
            @if ($canEdit)<button type="button" class="btn {{ $edit ? 'pri' : '' }}" wire:click="toggleEdit"><x-ic :name="$edit ? 'check' : 'edit'" :size="15" />{{ $edit ? 'Done Editing' : 'Edit Chart' }}</button>@endif
        </div></div>
    <div id="orgBox" class="orgbox" wire:ignore.self><div id="orgZoom" class="orgzoom" wire:ignore.self>

    <div class="grid g6" style="margin-bottom:var(--gap)">
        @foreach ($tiles as $label => $n)<x-tile><x-slot name="label">{{ $label }}</x-slot> {{ $n }}</x-tile>@endforeach
    </div>

    <div class="orgpanel">
    <div class="org-top">
        @foreach (array_filter([$ceo, ...$gms->all()]) as $e)
            @php $p = $person($e); @endphp
            <{{ $p['tag'] }}{!! $p['href'] !!} class="nd"><x-avatar :employee="$e" /><div><b>{{ $e->name }}</b><div class="small muted">{{ $e->roleLabel() }}</div></div></{{ $p['tag'] }}>
            <div class="vline"></div>
        @endforeach
    </div>

    <div class="orgs">
        @foreach ($depts as $row)
            <div class="card dept">
                <h3>{{ $row['dept']->name }}<span>{{ $row['count'] }} {{ $row['count'] === 1 ? 'person' : 'people' }}</span></h3>
                @if ($row['head'])
                    @php $e = $row['head']; $p = $person($e); @endphp
                    <{{ $p['tag'] }}{!! $p['href'] !!} class="pr"><x-avatar :employee="$e" class="sm" /><span>{{ $e->name }}</span><span class="lv">Head</span></{{ $p['tag'] }}>
                @else
                    <div class="small muted" style="padding:4px">No head — reports to GM</div>
                @endif
                @foreach ($row['teams'] as $team => $members)
                    <div class="tm">{{ $team }}</div>
                    @foreach ($members as $e)
                        @php $p = $person($e); @endphp
                        <{{ $p['tag'] }}{!! $p['href'] !!} class="pr{{ $loop->even ? ' alt' : '' }}"><x-avatar :employee="$e" class="sm" /><span>{{ $e->name }}</span>@if ($e->status->value !== 'Active')<span class="badge {{ $e->status->badge() }}">{{ $e->status->value === 'Promotion probation' ? 'Promo prob.' : $e->status->value }}</span>@endif<span class="lv">{{ $e->level->value }}</span>@if ($edit && in_array($e->id, $movableIds, true))<button type="button" class="ibtn mvb" data-tip="Move Or Change Reports To" onclick="event.stopPropagation()" wire:click="openMove({{ $e->id }})"><x-ic name="redo" :size="13" /></button>@endif</{{ $p['tag'] }}>
                    @endforeach
                @endforeach
            </div>
        @endforeach
    </div>
    </div>
    </div></div>

    @if ($mv)
        <div class="ov" wire:key="mv{{ $mv->id }}"><form class="mdl" wire:submit="saveMove">
            <div class="mh"><div class="mt"><h3>Move {{ $mv->name }}</h3><div class="ms">{{ $mv->level->value }} · now in {{ $mv->department->name }}{{ $mv->team ? ' · '.$mv->team : '' }}</div></div><button type="button" class="ibtn" wire:click="closeMove"><x-ic name="x" /></button></div>
            <div class="mb">
                <div class="fld"><label>Department<span class="req">*</span></label><select wire:model.live="mDept">@foreach ($allDepts as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>@error('mDept')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Team (Optional)</label><select wire:model.live="mTeam"><option value="">No Team</option>@foreach ($teamsHere as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach<option value="__new">New Team…</option></select></div>
                @if ($mTeam === '__new')<div class="fld"><label>New Team Name<span class="req">*</span></label><input wire:model="mTeamNew" maxlength="60">@error('mTeamNew')<div class="ferr">{{ $message }}</div>@enderror</div>@endif
                <div class="fld"><label>Reports To</label><select wire:model="mManager"><option value="">Automatic ({{ $defaultManager?->name ?? 'the GM' }})</option>@foreach ($managers as $m)<option value="{{ $m->id }}">{{ $m->name }} · {{ $m->level->value }}</option>@endforeach</select>@error('mManager')<div class="ferr">{{ $message }}</div>@enderror</div>
                <p class="small muted" style="margin:0">Heads of Department, the GM and the CEO change place by promotion. Every change is saved in the audit history.</p>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="closeMove">Cancel</button><button class="btn pri">Save</button></div>
        </form></div>
    @endif
</div>
