<div>
    <div class="top"><div><h1>Announcements</h1><p class="sub">Short notices from HR: office closed, a new policy, something to know. Tick a notice when you have read it.</p></div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            @if ($unread > 1)<button type="button" class="btn" wire:click="markAll"><x-ic name="check" :size="15" />Mark All As Read</button>@endif
            @if ($manage)<button type="button" class="btn pri" wire:click="openNew"><x-ic name="plus" :size="15" />New Announcement</button>@endif
        </div></div>

    @forelse ($list as $a)
        @php $isRead = in_array($a->id, $read, true); $cur = $a->isCurrent(); $st = $stats[$a->id] ?? null; @endphp
        <div class="card ann-card {{ $a->important ? 'imp' : '' }}" wire:key="ac{{ $a->id }}" style="margin-bottom:12px">
            <div style="display:flex;gap:12px;align-items:flex-start">
                <span class="ann-ic"><x-ic name="megaphone" :size="18" /></span>
                <div style="flex:1;min-width:0">
                    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap"><h3 style="margin:0">{{ $a->title }}</h3>
                        @if ($a->important)<span class="badge b-amber">Important</span>@endif
                        @if (! $cur)<span class="badge b-grey">Ended</span>@endif
                        <span class="badge b-blue">{{ $a->department?->name ?? 'Everyone' }}</span></div>
                    <div class="small muted" style="margin:3px 0 8px">{{ $a->author?->name ?? 'HR' }} · {{ $a->created_at->format('j M y') }}@if ($a->show_until) · shown until {{ $a->show_until->format('j M y') }}@endif</div>
                    <div class="ann-body">{{ $a->body }}</div>
                    @if ($manage && $st)
                        <div class="ann-st"><div class="bar2" style="flex:1;max-width:240px"><i style="width:{{ $st['total'] ? max(3, $a->reads_count / $st['total'] * 100) : 0 }}%"></i></div>
                            <span class="small">{{ $a->reads_count }} of {{ $st['total'] }} have read it</span>
                            <button type="button" class="btn sm" wire:click="showReaders({{ $a->id }})"><x-ic name="eye" :size="13" />Who Read It</button></div>
                    @endif
                </div>
                <div style="display:flex;flex-direction:column;gap:6px;align-items:flex-end;flex:none">
                    @if ($cur)
                        @if ($isRead)<span class="ann-ok"><x-ic name="check" :size="14" />Read</span>
                        @else<button type="button" class="btn sm pri" wire:click="markRead({{ $a->id }})"><x-ic name="check" :size="13" />Mark As Read</button>@endif
                    @endif
                    @if ($manage)
                        <span style="display:flex;gap:6px"><button type="button" class="ibtn" data-tip="Edit" wire:click="openEdit({{ $a->id }})"><x-ic name="edit" :size="15" /></button>
                        <button type="button" class="ibtn no" data-tip="Remove" wire:click="remove({{ $a->id }})" wire:confirm="Remove this notice? Nobody will see it any more."><x-ic name="trash" :size="15" /></button></span>
                    @endif
                </div>
            </div>
        </div>
    @empty
        <div class="card empty">No announcements right now.@if ($manage) Press New Announcement to post one.@endif</div>
    @endforelse

    @if ($formOpen)
        <div class="ov" wire:key="ann-form"><form class="mdl" wire:submit="save">
            <div class="mh"><div class="mt"><h3>{{ $editId ? 'Edit Announcement' : 'New Announcement' }}</h3><div class="ms">Shows on the dashboard of everyone it is for</div></div><button type="button" class="ibtn" wire:click="$set('formOpen', false)"><x-ic name="x" /></button></div>
            <div class="mb">
                <div class="fld"><label>Title<span class="req">*</span></label><input wire:model="title" maxlength="120" placeholder="For example: Office closed on 1 January">@error('title')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Message<span class="req">*</span></label><textarea wire:model="body" rows="4" maxlength="600" placeholder="Keep it short and clear"></textarea>@error('body')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="row2">
                    <div class="fld"><label>For</label><select wire:model="dept"><option value="">Everyone</option>@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }} only</option>@endforeach</select></div>
                    <div class="fld"><label>Show Until (Optional)</label><input type="date" wire:model="until" min="{{ today()->format('Y-m-d') }}">@error('until')<div class="ferr">{{ $message }}</div>@enderror</div>
                </div>
                <label class="chk"><input type="checkbox" wire:model="important"> <span class="small">Important: show it first, in amber</span></label>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="$set('formOpen', false)">Cancel</button><button class="btn pri">{{ $editId ? 'Save' : 'Post' }}</button></div>
        </form></div>
    @endif

    @if ($readers)
        <div class="ov" wire:key="ann-readers"><div class="mdl wide">
            <div class="mh"><div class="mt"><h3>Who Read It</h3><div class="ms">{{ $readers['a']->title }} · {{ $readers['read']->count() }} read, {{ $readers['not']->count() }} not yet</div></div><button type="button" class="ibtn" wire:click="closeReaders"><x-ic name="x" /></button></div>
            <div class="mb" style="display:grid;grid-template-columns:1fr 1fr;gap:16px">
                <div><div class="ann-rh ok">Read ({{ $readers['read']->count() }})</div>
                    @forelse ($readers['read'] as [$p, $at])<div class="pm"><x-avatar :employee="$p" class="sm" /><span style="flex:1">{{ $p->name }}</span><small class="muted">{{ $at->format('j M · H:i') }}</small></div>@empty<div class="muted small">Nobody yet</div>@endforelse</div>
                <div><div class="ann-rh">Not Yet ({{ $readers['not']->count() }})</div>
                    @forelse ($readers['not'] as $p)<div class="pm"><x-avatar :employee="$p" class="sm" /><span style="flex:1">{{ $p->name }}</span><small class="muted">{{ $p->department->name }}</small></div>@empty<div class="muted small">Everyone has read it</div>@endforelse</div>
            </div>
        </div></div>
    @endif
</div>
