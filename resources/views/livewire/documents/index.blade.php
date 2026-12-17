<div>
    <div class="top"><div><h1>Documents</h1><p class="sub">One row per person. Only HR adds documents, and files are never replaced or deleted, only added.</p></div>
        @if ($tab === 'templates' && $isHr)<button type="button" class="btn pri" wire:click="openTemplate()"><x-ic name="plus" :size="15" />New Template</button>@endif</div>
    <div class="tabs">
        <a class="{{ $tab === 'people' ? 'on' : '' }}" wire:click="setTab('people')">People</a>
        @if ($canTemplates)<a class="{{ $tab === 'templates' ? 'on' : '' }}" wire:click="setTab('templates')">Templates</a>@endif
    </div>

    @if ($tab === 'people')
        <div class="card">
            <div class="tb"><div class="sbx"><x-ic name="search" :size="17" /><input wire:model.live.debounce.250ms="search" placeholder="Search by name or ID…" autocomplete="off"></div><div class="tbf"><span class="cnt">{{ $rows->count() }} People</span></div></div>
            <div class="tw"><table>
                <thead><tr><th>ID</th><th>Employee</th><th>Department</th><th>Documents</th><th>Types</th><th>Last Added</th><th></th></tr></thead>
                <tbody>
                @foreach ($rows as $r)
                    @php $e = $r['e']; @endphp
                    <tr wire:key="d{{ $e->id }}">
                        <td class="idc">{{ $e->code }}</td>
                        <td><a class="who" href="{{ route('documents.person', $e) }}"><x-avatar :employee="$e" /><b>{{ $e->name }}</b></a></td>
                        <td>{{ $e->department->name }}</td>
                        <td data-sort="{{ $r['count'] }}">{{ $r['count'] }} @if ($r['warn'])<span class="badge {{ $r['warn'] === 'expired' ? 'b-red' : 'b-amber' }}">{{ $r['warn'] === 'expired' ? 'Expired' : 'Expires Soon' }}</span>@endif</td>
                        <td>{{ $r['types']->join(', ') ?: '—' }}</td>
                        <td data-sort="{{ $r['last']?->format('Y-m-d') }}">{{ $r['last']?->format('j M y') ?? '—' }}</td>
                        <td><div class="acts"><a class="ibtn" href="{{ route('documents.person', $e) }}" data-tip="View Documents"><x-ic name="eye" :size="15" /></a></div></td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        </div>
    @else
        <div class="card"><div class="tw"><table>
            <thead><tr><th>Template</th><th>Version</th><th>Last Updated</th><th>By</th><th></th></tr></thead>
            <tbody>
            @forelse ($templates as $t)
                @php $v = $t->versions->first(); @endphp
                <tr wire:key="t{{ $t->id }}">
                    <td><b>{{ $t->name }}</b>@if ($t->description)<div class="muted small">{{ $t->description }}</div>@endif @if ($v?->note)<div class="muted small">{{ $v->note }}</div>@endif</td>
                    <td>v{{ $v?->version }}@if ($t->versions->count() > 1)<div class="muted small">{{ $t->versions->count() }} versions kept</div>@endif</td>
                    <td>{{ $v?->created_at->format('j M y') }}</td>
                    <td>{{ $v?->uploader?->name ?? '—' }}</td>
                    <td><div class="acts">
                        <a class="ibtn" href="{{ route('templates.download', $t->slug) }}" data-tip="Download Newest"><x-ic name="download" :size="15" /></a>
                        @if ($isHr)<button type="button" class="ibtn" wire:click="openTemplate({{ $t->id }})" data-tip="Add New Version"><x-ic name="upload" :size="15" /></button>@endif
                    </div></td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty">No templates yet</td></tr>
            @endforelse
            </tbody>
        </table></div></div>
    @endif

    @if ($tOpen)
        <div class="ov" wire:key="tpl"><form class="mdl" wire:submit="saveTemplate">
            <div class="mh"><div class="mt"><h3>{{ $versionFor ? 'New Version — '.$versionFor->name : 'New Template' }}</h3><div class="ms">The old versions are kept. The change is saved in the audit history.</div></div><button type="button" class="ibtn" wire:click="closeModal"><x-ic name="x" /></button></div>
            <div class="mb">
                @unless ($versionFor)
                    <div class="fld"><label>Name</label><input wire:model="tName" maxlength="80">@error('tName')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label>Description (Optional)</label><input wire:model="tDescription" maxlength="150"></div>
                @endunless
                <div class="fld"><label>File (PDF Or Word, Up To 10 MB)</label><input type="file" wire:model="tFile" accept=".pdf,.doc,.docx" style="height:auto;padding:8px">@error('tFile')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>What Changed (Optional)</label><input wire:model="tNote" maxlength="150"></div>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModal">Cancel</button><button class="btn pri">Save</button></div>
        </form></div>
    @endif
</div>
