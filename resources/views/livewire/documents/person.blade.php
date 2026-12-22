<div>
    <div class="top"><div><h1>Documents — {{ $employee->name }}</h1><p class="sub"><a class="lnk" href="{{ route('documents') }}">All documents</a> · {{ $employee->code }} · {{ $employee->department->name }}</p></div>
        @if ($canUpload)<button type="button" class="btn pri" wire:click="openUpload"><x-ic name="upload" :size="15" />Upload For {{ explode(' ', $employee->name)[0] }}</button>@endif</div>
    <div class="card">
        <div style="margin:0 0 10px">@php $ex = $docs->filter(fn ($x) => $x->expiry() === 'expired')->count(); $so = $docs->filter(fn ($x) => $x->expiry() === 'soon')->count(); @endphp @if ($ex)<span class="badge b-red">{{ $ex }} expired</span>@elseif ($so)<span class="badge b-amber">{{ $so }} expiring soon</span>@else<span class="muted">All valid</span>@endif <span class="muted small">· {{ $docs->count() }} {{ $docs->count() === 1 ? 'file' : 'files' }}</span></div>
        <div class="tw"><table>
        <thead><tr><th>ID</th><th>Type</th><th>File</th><th>Expiry</th><th>Added</th><th></th></tr></thead>
        <tbody>
        @forelse ($docs as $d)
            @php $dd = $d->daysLeft(); @endphp
            <tr wire:key="x{{ $d->id }}">
                <td class="idc">{{ $d->fileId() }}</td>
                <td>{{ $d->type }}@if ($d->title && $d->title !== $d->type)<div class="muted small">{{ \App\Support\Text::title($d->title) }}</div>@endif</td>
                <td><span class="chip"><x-ic name="file" :size="13" />{{ $d->file_name }}</span></td>
                <td>@if ($d->expires_on)<span class="badge {{ $dd < 0 ? 'b-red' : ($dd <= 30 ? 'b-amber' : 'b-grey') }}">{{ $dd < 0 ? 'Expired '.$d->expires_on->format('j M y') : ($dd <= 30 ? 'Expires in '.$dd.'d' : $d->expires_on->format('j M y')) }}</span>@else<span class="muted">—</span>@endif</td>
                <td data-sort="{{ $d->created_at->format('Y-m-d') }}">{{ $d->created_at->format('j M y') }}<div class="muted small">{{ $d->uploader?->name }}</div></td>
                <td><div class="acts"><a class="ibtn" href="{{ route('documents.file', $d) }}" data-tip="Download"><x-ic name="download" :size="15" /></a></div></td>
            </tr>
        @empty
            <tr><td colspan="6" class="empty">No documents</td></tr>
        @endforelse
        </tbody>
    </table></div></div>

    @if ($open)
        <div class="ov" wire:key="up"><form class="mdl" wire:submit="save">
            <div class="mh"><div class="mt"><h3>Upload Document</h3><div class="ms">{{ $employee->name }} · it cannot be replaced or deleted later</div></div><button type="button" class="ibtn" wire:click="close"><x-ic name="x" /></button></div>
            <div class="mb">
                <div class="fld"><label>Type<span class="req">*</span></label><select wire:model="type">@foreach ($types as $t)<option>{{ $t }}</option>@endforeach</select>@error('type')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Title (Optional)</label><input wire:model="title" maxlength="120" placeholder="Employment contract 2026">@error('title')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Expires On (Optional)</label><input type="date" wire:model="expires">@error('expires')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>File (PDF, Word, JPG Or PNG, Up To 10 MB)</label><input type="file" wire:model="file" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" style="height:auto;padding:8px">@error('file')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="close">Cancel</button><button class="btn pri">Upload</button></div>
        </form></div>
    @endif
</div>
