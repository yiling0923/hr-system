<div>
    <div class="top">
        <div><h1>Public Holidays</h1><p class="sub">Maintained by HR, the GM and the CEO. Leave requests skip these dates.</p></div>
        @if ($canManage)<div><button type="button" class="btn pri" wire:click="create"><x-ic name="plus" :size="15" />Add Holiday</button></div>@endif
    </div>

    <div class="tabs">
        @foreach ($years as $y)<a class="{{ (string) $y === $year ? 'on' : '' }}" wire:click="$set('year', '{{ $y }}')">{{ $y }}</a>@endforeach
    </div>

    <div class="card">
        <div class="tw">
            <table>
                <thead><tr><th>ID</th><th>Date</th><th>Day</th><th>Holiday</th><th>When</th>@if ($canManage)<th></th>@endif</tr></thead>
                <tbody>
                @forelse ($rows as $h)
                    @php $d = (int) today()->diffInDays($h->date, false); @endphp
                    <tr wire:key="h{{ $h->id }}">
                        <td class="idc">HD-{{ str_pad((string) $h->id, 3, '0', STR_PAD_LEFT) }}</td>
                        <td style="white-space:nowrap" data-sort="{{ $h->date->format('Y-m-d') }}">{{ $h->date->format('j M y') }}</td>
                        <td>{{ $h->date->format('D') }}</td>
                        <td><b>{{ $h->name }}</b></td>
                        <td data-sort="{{ $d }}"><span class="badge {{ $d < 0 ? 'b-red' : ($d <= 14 ? 'b-amber' : 'b-blue') }}">{{ $d < 0 ? 'Overdue '.(-$d).'d' : ($d === 0 ? 'Today' : 'In '.$d.' Days') }}</span></td>
                        @if ($canManage)
                            <td><div class="acts">
                                <button type="button" class="ibtn" wire:click="edit({{ $h->id }})" data-tip="Edit"><x-ic name="edit" :size="15" /></button>
                                <button type="button" class="ibtn no" wire:click="remove({{ $h->id }})" wire:confirm="Remove {{ $h->name }} from the public holidays? Leave requests will count that date again." data-tip="Remove"><x-ic name="trash" :size="15" /></button>
                            </div></td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">No holidays for {{ $year }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($form)
        <div class="ov"><form class="mdl" wire:submit="save">
            <div class="mh"><div class="mt"><h3>{{ $editingId ? 'Edit Holiday' : 'Add Holiday' }}</h3></div><button type="button" class="ibtn" wire:click="$set('form', false)"><x-ic name="x" /></button></div>
            <div class="mb">
                <div class="fld"><label>Date<span class="req">*</span></label><input type="date" wire:model="date">@error('date')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Holiday Name<span class="req">*</span></label><input wire:model="name" maxlength="80">@error('name')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="$set('form', false)">Cancel</button><button class="btn pri">Save</button></div>
        </form></div>
    @endif
</div>
