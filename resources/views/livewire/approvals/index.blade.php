@php $bulkKeys = $rows->where('bulk', true)->pluck('key')->all(); $allTicked = $bulkKeys && count(array_diff($bulkKeys, $selected)) === 0; @endphp
<div>
    <div class="top"><div><h1>Approvals</h1><p class="sub">Everything waiting for you in one list. Tick leave, medical certificates and claim approvals or checks to decide them together. The rest open on their own page.</p></div></div>

    <div class="tabs">
        <a class="{{ $kind === '' ? 'on' : '' }}" wire:click="$set('kind', '')">All <span class="cnt">{{ $all->count() }}</span></a>
        @foreach ($kinds as $k => $n)<a class="{{ $kind === $k ? 'on' : '' }}" wire:click="$set('kind', '{{ $k }}')">{{ $k }} <span class="cnt">{{ $n }}</span></a>@endforeach
    </div>

    @if ($ticked)
        <div class="card" style="margin-bottom:12px;display:flex;gap:10px;align-items:center;flex-wrap:wrap">
            <b>{{ $ticked }} selected</b>
            <button type="button" class="btn pri sm" wire:click="bulkApprove" wire:confirm="Approve all selected?"><x-ic name="check" :size="14" />Approve</button>
            <button type="button" class="btn sm" wire:click="askReject('bulk')"><x-ic name="x" :size="14" />Reject</button>
            <button type="button" class="btn sm" wire:click="clear">Clear</button>
        </div>
    @endif

    <div class="card"><div class="tw"><table>
        <thead><tr><th style="width:34px"><input type="checkbox" @checked($allTicked) wire:click="toggleAll({{ json_encode($bulkKeys) }})" @disabled(! $bulkKeys)></th><th>Type</th><th>Who</th><th>What</th><th>Waiting Since</th><th></th></tr></thead>
        <tbody>
        @forelse ($rows as $i)
            <tr wire:key="{{ $i['key'] }}">
                <td>@if ($i['bulk'])<input type="checkbox" value="{{ $i['key'] }}" wire:model.live="selected">@endif</td>
                <td><span class="badge b-blue">{{ $i['kind'] }}</span></td>
                <td>@if ($i['who'])<span class="who"><x-avatar :employee="$i['who']" /><b>{{ $i['who']->name }}</b></span>@else<span class="muted">—</span>@endif</td>
                <td><b>{{ $i['title'] }}</b><div class="muted small">{{ $i['detail'] }}</div></td>
                <td data-sort="{{ $i['at']?->format('Y-m-d') }}" style="white-space:nowrap">{{ $i['at']?->diffForHumans() ?? '—' }}</td>
                <td><div class="acts">
                    <a class="ibtn" href="{{ $i['url'] }}" data-tip="View"><x-ic name="eye" :size="15" /></a>
                    @if ($i['bulk'])
                        <button type="button" class="ibtn ok" wire:click="approveOne('{{ $i['key'] }}')" data-tip="{{ $i['step'] === 'Verify' ? 'Verify MC' : ($i['step'] === 'Check' ? 'Check And Approve' : 'Approve') }}"><x-ic name="check" :size="15" /></button>
                        <button type="button" class="ibtn no" wire:click="askReject('{{ $i['key'] }}')" data-tip="{{ $i['kind'] === 'Medical Certificate' ? 'Not Acceptable' : 'Reject' }}"><x-ic name="x" :size="15" /></button>
                    @elseif ($i['kind'] === 'Leave Notice')
                        <button type="button" class="ibtn ok" wire:click="acknowledge('{{ $i['key'] }}')" data-tip="Acknowledge"><x-ic name="check" :size="15" /></button>
                    @endif
                </div></td>
            </tr>
        @empty
            <tr><td colspan="6" class="empty">Nothing is waiting for you</td></tr>
        @endforelse
        </tbody>
    </table></div></div>

    @if ($rejecting)
        <div class="ov" wire:key="reject"><form class="mdl" wire:submit="saveReject">
            <div class="mh"><div class="mt"><h3>{{ $rejecting === 'bulk' ? 'Reject Selected' : 'Reject' }}</h3><div class="ms">A reason is required (medical certificates need none: they become unpaid leave)</div></div><button type="button" class="ibtn" wire:click="closeModals"><x-ic name="x" /></button></div>
            <div class="mb"><div class="fld"><label>Reason</label><textarea wire:model="reason" rows="2"></textarea>@error('reason')<div class="ferr">{{ $message }}</div>@enderror</div></div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Cancel</button><button class="btn pri danger">Reject</button></div>
        </form></div>
    @endif
</div>
