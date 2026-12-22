<div>
    <div class="top"><div><h1>Announcements</h1><p class="sub">Short notices from HR: office closed, a new policy, something to know.</p></div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            @if ($manage)<button type="button" class="btn pri" wire:click="openNew"><x-ic name="plus" :size="15" />New Announcement</button>@endif
        </div></div>

    @forelse ($list as $a)
        @php $cur = $a->isCurrent(); @endphp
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
                    @if ($a->file_path)<a class="ann-file" href="{{ route('announcements.file', $a) }}" target="_blank"><x-ic name="file" :size="13" />{{ $a->file_name }}</a>@endif
                </div>
                <div style="display:flex;flex-direction:column;gap:6px;align-items:flex-end;flex:none">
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
                <div class="fld"><label>Attach A File (Optional) <span class="muted small">· PDF Or Photo, Up To 10 MB</span></label><input type="file" wire:model="file" accept=".pdf,.jpg,.jpeg,.png" style="height:auto;padding:8px">
                    <div wire:loading wire:target="file" class="muted small">Uploading…</div>@error('file')<div class="ferr">{{ $message }}</div>@enderror
                    @if ($editId && ! $file && ! $dropFile && ($cur = \App\Models\Announcement::find($editId)) && $cur->file_path)<div class="small" style="margin-top:4px">Now: {{ $cur->file_name }} · <a class="lnk" wire:click.prevent="$set('dropFile', true)" href="#">Remove it</a></div>@endif
                    @if ($dropFile)<div class="small muted" style="margin-top:4px">The file will be removed when you save.</div>@endif</div>
                <label class="chk"><input type="checkbox" wire:model="important"> <span class="small">Important: show it first, in amber</span></label>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="$set('formOpen', false)">Cancel</button><button class="btn pri">{{ $editId ? 'Save' : 'Post' }}</button></div>
        </form></div>
    @endif

</div>
