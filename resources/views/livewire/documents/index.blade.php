<div>
    <div class="top"><div><h1>Documents</h1><p class="sub">Each person's files in one row, with expiry warnings, plus the blank templates HR sends out.</p></div>
        @if ($isHr && $tab === 'people')<button type="button" class="btn pri" wire:click="openUpload"><x-ic name="upload" :size="15" />Upload Document</button>@endif</div>
    <div class="tabs">
        <a class="{{ $tab === 'people' ? 'on' : '' }}" wire:click="setTab('people')">Employee Documents</a>
        @if ($canTemplates)<a class="{{ $tab === 'templates' ? 'on' : '' }}" wire:click="setTab('templates')">Templates</a>@endif
        <a class="{{ $tab === 'policies' ? 'on' : '' }}" wire:click="setTab('policies')">Company Policies</a>
    </div>

    @if ($tab === 'people')
        <div class="card">
            <div class="tb"><div class="sbx"><x-ic name="search" :size="17" /><input wire:model.live.debounce.250ms="search" placeholder="Search by employee, ID, document type or file name…" autocomplete="off"></div>
                <div class="tbf">
                    @if ($seesAll)<select wire:model.live="dept" class="{{ $dept ? 'act' : '' }}"><option value="">All Departments</option>@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>@endif
                    <select wire:model.live="type" class="{{ $type ? 'act' : '' }}"><option value="">All Document Types</option>@foreach ($allTypes as $t)<option>{{ $t }}</option>@endforeach</select>
                    <select wire:model.live="expiry" class="{{ $expiry ? 'act' : '' }}"><option value="">Any Expiry</option><option value="soon">Expiring In 30 Days</option><option value="expired">Expired</option><option value="none">No Expiry</option></select>
                    @if ($filtered)<button type="button" class="btn sm" wire:click="clearFilters"><x-ic name="x" :size="14" />Clear Filters</button>@endif
                    <span class="cnt">{{ $rows->count() }} People</span></div></div>
            <div class="tw"><table>
                <thead><tr><th>ID</th><th>Employee</th><th>Department</th><th>Documents</th><th>Expiry</th><th>Last Added</th><th></th></tr></thead>
                <tbody>
                @forelse ($rows->take(80) as $r)
                    @php $e = $r['e']; $url = route('documents.person', $e); @endphp
                    <tr wire:key="d{{ $e->id }}" class="clk" style="cursor:pointer" onclick="if(!event.target.closest('a,button'))location.href='{{ $url }}'">
                        <td class="idc">{{ $e->code }}</td>
                        <td><a class="who" href="{{ $url }}"><x-avatar :employee="$e" /><b>{{ $e->name }}</b></a></td>
                        <td>{{ $e->department->name }}</td>
                        <td data-sort="{{ $r['count'] }}"><span class="badge b-blue">{{ $r['count'] }} {{ $r['count'] === 1 ? 'file' : 'files' }}</span> <span class="small muted">{{ $r['types']->take(3)->join(' · ') }}{{ $r['types']->count() > 3 ? ' · +'.($r['types']->count() - 3) : '' }}</span></td>
                        <td data-sort="{{ $r['expired'] * 1000 + $r['soon'] }}">@if ($r['expired'])<span class="badge b-red">{{ $r['expired'] }} expired</span>@elseif ($r['soon'])<span class="badge b-amber">{{ $r['soon'] }} expiring soon</span>@else<span class="muted">All valid</span>@endif</td>
                        <td data-sort="{{ $r['last']?->format('Y-m-d') }}">{{ $r['last']?->format('j M y') ?? '—' }}</td>
                        <td><div class="acts"><a class="ibtn" href="{{ $url }}" data-tip="View All Documents"><x-ic name="eye" :size="15" /></a>@if ($isHr)<button type="button" class="ibtn" wire:click="openUpload({{ $e->id }})" data-tip="Upload For This Person"><x-ic name="upload" :size="15" /></button>@endif</div></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">No documents found</td></tr>
                @endforelse
                </tbody>
            </table></div>
            @if ($rows->count() > 80)<div class="small muted" style="padding:8px">Showing first 80 of {{ $rows->count() }}. Use search to narrow.</div>@endif
        </div>
    @elseif ($tab === 'policies')
        <div class="card"><div class="tw"><table>
            <thead><tr><th>ID</th><th>Policy</th><th>Version</th><th></th></tr></thead>
            <tbody>@foreach ($policies as $p)<tr><td class="idc">{{ $p[0] }}</td><td>{{ $p[1] }}</td><td><span class="badge b-blue">{{ $p[2] }}</span></td><td><div class="acts"><button type="button" class="ibtn" wire:click="policy('{{ $p[0] }}')" data-tip="Download"><x-ic name="download" :size="15" /></button></div></td></tr>@endforeach</tbody>
        </table></div></div>
    @else
        <div class="card">
            <div class="calbar" style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;margin:0 0 6px"><div><h3 style="margin:0">Templates</h3><div class="muted small">Blank forms and letters that HR sends out. Download, print or email.</div></div>@if ($isHr)<button type="button" class="btn pri" wire:click="openTemplate()"><x-ic name="plus" :size="15" />Add Template</button>@endif</div>
            <div class="tw"><table>
            <thead><tr><th>ID</th><th>Template</th><th>Version</th><th>Updated</th><th></th></tr></thead>
            <tbody>
            @forelse ($templates as $t)
                @php $v = $t->versions->first(); @endphp
                <tr wire:key="t{{ $t->id }}">
                    <td class="idc">TPL-{{ str_pad((string) $loop->iteration, 3, '0', STR_PAD_LEFT) }}</td>
                    <td><b>{{ $t->name }}</b>@if ($t->description)<div class="muted small">{{ $t->description }}</div>@endif @if ($v?->file_name)<div class="small muted"><x-ic name="file" :size="12" /> {{ $v->file_name }}</div>@endif @if ($v?->note)<div class="muted small">{{ $v->note }}</div>@endif</td>
                    <td><span class="badge b-blue">v{{ $v?->version }}</span>@if ($t->versions->count() > 1)<div class="muted small">{{ $t->versions->count() }} versions kept</div>@endif</td>
                    <td data-sort="{{ $v?->created_at->format('Y-m-d') }}">{{ $v?->created_at->format('j M y') }}<div class="muted small">{{ $v?->uploader?->name ?? '—' }}</div></td>
                    <td><div class="acts">
                        <a class="ibtn" href="{{ route('templates.download', $t->slug) }}" data-tip="Download Blank Template"><x-ic name="download" :size="15" /></a>
                        @if ($isHr)<button type="button" class="ibtn" wire:click="openTemplate({{ $t->id }})" data-tip="Replace With A New Version"><x-ic name="upload" :size="15" /></button>@endif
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
            <div class="mh"><div class="mt"><h3>{{ $versionFor ? 'Replace Template — '.$versionFor->name : 'Add Template' }}</h3><div class="ms">{{ $versionFor ? 'Current version v'.$versionFor->versions()->max('version').'. The old versions are kept.' : 'A blank form or letter that HR sends out' }}</div></div><button type="button" class="ibtn" wire:click="closeModal"><x-ic name="x" /></button></div>
            <div class="mb">
                @unless ($versionFor)
                    <div class="fld"><label>Template Name<span class="req">*</span></label><input wire:model="tName" maxlength="80">@error('tName')<div class="ferr">{{ $message }}</div>@enderror</div>
                @endunless
                <div class="fld"><label>Description</label><textarea wire:model="tDescription" rows="2" maxlength="150"></textarea></div>
                <div class="fld"><label>File (PDF Or Word, Up To 10 MB)</label><input type="file" wire:model="tFile" accept=".pdf,.doc,.docx" style="height:auto;padding:8px">@error('tFile')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>What Changed (Optional)</label><input wire:model="tNote" maxlength="150"></div>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModal">Cancel</button><button class="btn pri">{{ $versionFor ? 'Replace' : 'Add Template' }}</button></div>
        </form></div>
    @endif

    @if ($uOpen)
        <div class="ov" wire:key="upl"><form class="mdl" wire:submit="saveUpload">
            <div class="mh"><div class="mt"><h3>Upload Document</h3><div class="ms">Files are never replaced or deleted later, only added</div></div><button type="button" class="ibtn" wire:click="closeModal"><x-ic name="x" /></button></div>
            <div class="mb">
                <div class="fld"><label>Employee<span class="req">*</span></label><select wire:model="uEmp"><option value="">Choose…</option>@foreach ($people as $p)<option value="{{ $p->id }}">{{ $p->code }} · {{ $p->name }}</option>@endforeach</select>@error('uEmp')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Type<span class="req">*</span></label><select wire:model="uType">@foreach ($allTypes as $t)<option>{{ $t }}</option>@endforeach</select>@error('uType')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Title (Optional)</label><input wire:model="uTitle" maxlength="120" placeholder="Employment contract 2026">@error('uTitle')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>File (PDF, Word, JPG Or PNG, Up To 10 MB)</label><input type="file" wire:model="uFile" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" style="height:auto;padding:8px">@error('uFile')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Expiry Date (Optional)</label><input type="date" wire:model="uExpires">@error('uExpires')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModal">Cancel</button><button class="btn pri">Upload</button></div>
        </form></div>
    @endif
</div>
