<div>
    <div class="top"><div><h1>Documents — {{ $employee->name }}</h1><p class="sub"><a class="lnk" href="{{ route('documents') }}">All documents</a> · {{ $employee->code }} · {{ $employee->department->name }}</p></div>
        @if ($canUpload)<button type="button" class="btn pri" wire:click="openUpload"><x-ic name="upload" :size="15" />Add Document</button>@endif</div>
    <div class="card"><div class="tw"><table>
        <thead><tr><th>Type</th><th>Title</th><th>Added</th><th>By</th><th>Expires</th><th></th></tr></thead>
        <tbody>
        @forelse ($docs as $d)
            <tr wire:key="x{{ $d->id }}">
                <td><span class="badge b-blue">{{ $d->type }}</span></td>
                <td><b>{{ $d->title }}</b><div class="muted small">{{ $d->file_name }} · {{ number_format($d->size / 1024) }} KB</div></td>
                <td data-sort="{{ $d->created_at->format('Y-m-d') }}">{{ $d->created_at->format('j M y') }}</td>
                <td>{{ $d->uploader?->name ?? '—' }}</td>
                <td>@if ($d->expires_on){{ $d->expires_on->format('j M y') }} @if ($d->expiry())<span class="badge {{ $d->expiry() === 'expired' ? 'b-red' : 'b-amber' }}">{{ $d->expiry() === 'expired' ? 'Expired' : 'Soon' }}</span>@endif @else — @endif</td>
                <td><div class="acts"><a class="ibtn" href="{{ route('documents.file', $d) }}" data-tip="Download"><x-ic name="download" :size="15" /></a></div></td>
            </tr>
        @empty
            <tr><td colspan="6" class="empty">No documents yet</td></tr>
        @endforelse
        </tbody>
    </table></div></div>

    @if ($open)
        <div class="ov" wire:key="up"><form class="mdl" wire:submit="save">
            <div class="mh"><div class="mt"><h3>Add Document</h3><div class="ms">{{ $employee->name }} · it cannot be replaced or deleted later</div></div><button type="button" class="ibtn" wire:click="close"><x-ic name="x" /></button></div>
            <div class="mb">
                <div class="fld"><label>Type</label><select wire:model="type">@foreach ($types as $t)<option>{{ $t }}</option>@endforeach</select>@error('type')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Title</label><input wire:model="title" maxlength="120" placeholder="Employment contract 2026">@error('title')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Expires On (Optional)</label><input type="date" wire:model="expires">@error('expires')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>File (PDF, Word, JPG Or PNG, Up To 10 MB)</label><input type="file" wire:model="file" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" style="height:auto;padding:8px">@error('file')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="close">Cancel</button><button class="btn pri">Add</button></div>
        </form></div>
    @endif
</div>
