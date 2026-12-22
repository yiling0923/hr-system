@php $bulkKeys = $rows->where('bulk', true)->pluck('key')->all(); $allTicked = $bulkKeys && count(array_diff($bulkKeys, $selected)) === 0; @endphp
<div>
    <div class="top"><div><h1>Approvals</h1><p class="sub">Everything waiting for your decision, in one place.</p></div></div>

    <div class="chips">
        <span class="chp {{ $kind === '' ? 'on' : '' }}" wire:click="$set('kind', '')">All <b>{{ $all->count() }}</b></span>
        @foreach ($kinds as $k => $n)<span class="chp {{ $kind === $k ? 'on' : '' }}" wire:click="$set('kind', '{{ $k }}')">{{ $k }} <b>{{ $n }}</b></span>@endforeach
    </div>

    @if ($ticked)
        <div class="card" style="margin-bottom:12px;display:flex;gap:10px;align-items:center;flex-wrap:wrap">
            <b>{{ $ticked }} selected</b>
            <button type="button" class="btn pri sm" wire:click="bulkApprove" wire:confirm="Approve all selected?"><x-ic name="check" :size="14" />Approve</button>
            <button type="button" class="btn sm" wire:click="askReject('bulk')"><x-ic name="x" :size="14" />Reject</button>
            <button type="button" class="btn sm" wire:click="clear">Clear</button>
        </div>
    @endif

    <div class="card"><div class="tw"><table class="appr-t">
        <thead><tr><th style="width:34px"><input type="checkbox" @checked($allTicked) wire:click="toggleAll({{ json_encode($bulkKeys) }})" @disabled(! $bulkKeys)></th><th>ID</th><th>Name</th><th>Type</th><th>Details</th><th>Date</th><th>When</th><th>Needs</th><th></th></tr></thead>
        <tbody>
        @forelse ($rows as $i)
            @php $w = $i['who']; $peek = $w ? "\$dispatch('peek', { code: '".$w->code."' })" : null; @endphp
            <tr wire:key="{{ $i['key'] }}" class="{{ in_array($i['key'], $selected, true) ? 'sel' : '' }}">
                <td>@if ($i['bulk'])<input type="checkbox" value="{{ $i['key'] }}" wire:model.live="selected">@endif</td>
                <td class="idc">{{ strtr($i['id'], ['LEAVE-' => 'LV-', 'NOTICE-' => 'NT-', 'CLAIM-' => 'CL-', 'OFFER-' => 'OF-', 'OFFERLATE-' => 'OL-', 'PROBATION-' => 'PB-', 'INTERVIEW-' => 'IV-', 'OPENING-' => 'OP-', 'PAYRUN-' => 'PR-', 'EXIT-' => 'EX-', 'EXPIRY-' => 'XP-', 'MC-' => 'MC-']) }}</td>
                <td>@if ($w)<span class="who" style="cursor:pointer" wire:click="{{ $peek }}"><x-avatar :employee="$w" /><b>{{ $w->name }}</b></span>@else<a class="who" href="{{ $i['url'] }}"><span class="av" style="background:var(--pri-l);color:var(--pri)">{{ strtoupper(mb_substr(preg_replace('/^[^A-Za-z]*/', '', $i['title']), 0, 2)) }}</span><div><b>{{ $i['title'] }}</b></div></a>@endif</td>
                <td><span class="badge b-blue">{{ $i['kind'] }}</span></td>
                <td>@if ($w)<div style="font-weight:600">{{ $i['title'] }}</div><div class="small muted">{{ $i['detail'] }}</div>@else<div style="font-weight:600">{{ $i['detail'] }}</div>@endif</td>
                <td style="white-space:nowrap" data-sort="{{ $i['due']?->format('Y-m-d') }}">{{ $i['due']?->format('j M y') ?? '—' }}</td>
                <td>@if ($i['when'])<span class="badge {{ $i['when'][1] }}">{{ $i['when'][0] }}</span>@else<span class="muted">—</span>@endif</td>
                <td><span class="badge {{ $i['need'][1] }}">{{ $i['need'][0] }}</span></td>
                <td><div class="acts acts4">
                    @if ($w)<button type="button" class="ibtn" wire:click="{{ $peek }}" data-tip="View Details"><x-ic name="eye" :size="15" /></button>@else<a class="ibtn" href="{{ $i['url'] }}" data-tip="View Details"><x-ic name="eye" :size="15" /></a>@endif
                    @if ($i['bulk'])
                        <button type="button" class="ibtn ok" wire:click="approveOne('{{ $i['key'] }}')" data-tip="{{ $i['step'] === 'Verify' ? 'Verify MC' : ($i['step'] === 'Check' ? 'Check And Approve' : 'Approve') }}"><x-ic name="check" :size="15" /></button>
                        <button type="button" class="ibtn no" wire:click="askReject('{{ $i['key'] }}')" data-tip="{{ $i['kind'] === 'Medical Certificate' ? 'Not Acceptable' : 'Reject' }}"><x-ic name="x" :size="15" /></button>
                    @elseif ($i['kind'] === 'Leave Notice')
                        <button type="button" class="ibtn ok" wire:click="acknowledge('{{ $i['key'] }}')" data-tip="Got It"><x-ic name="check" :size="15" /></button>
                    @elseif ($i['kind'] === 'Probation' && $canDecideFor($w))
                        @if ($w->status->value === 'Intern')
                            <button type="button" class="ibtn ok" wire:click="decideProbation({{ $w->id }}, 'convert')" data-tip="Convert To Probation"><x-ic name="up" :size="15" /></button>
                            <button type="button" class="ibtn no" wire:click="decideProbation({{ $w->id }}, 'endintern')" data-tip="End Internship"><x-ic name="x" :size="15" /></button>
                        @else
                            <button type="button" class="ibtn ok" wire:click="decideProbation({{ $w->id }}, 'confirm')" data-tip="Confirm"><x-ic name="check" :size="15" /></button>
                            <button type="button" class="ibtn" wire:click="decideProbation({{ $w->id }}, 'extend')" data-tip="Extend"><x-ic name="redo" :size="15" /></button>
                            <button type="button" class="ibtn no" wire:click="decideProbation({{ $w->id }}, 'notpassed')" data-tip="Not Passed"><x-ic name="x" :size="15" /></button>
                        @endif
                    @elseif ($i['kind'] === 'Exit')
                        <a class="ibtn ok" href="{{ $i['url'] }}" data-tip="Open Checklist"><x-ic name="clip" :size="15" /></a>
                    @else
                        <a class="ibtn ok" href="{{ $i['url'] }}" data-tip="{{ $i['step'] ?? 'Open' }}"><x-ic name="ext" :size="15" /></a>
                    @endif
                </div></td>
            </tr>
        @empty
            <tr><td colspan="9" class="empty"><x-ic name="check" :size="28" /><br>All caught up — nothing waiting for you.</td></tr>
        @endforelse
        </tbody>
    </table></div></div>

    @include('livewire.people._lifecycle-modals')

    @if ($rejecting)
        <div class="ov" wire:key="reject"><form class="mdl" wire:submit="saveReject">
            <div class="mh"><div class="mt"><h3>{{ $rejecting === 'bulk' ? 'Reject Selected' : 'Reject' }}</h3><div class="ms">A reason is required (medical certificates need none: they become unpaid leave)</div></div><button type="button" class="ibtn" wire:click="closeModals"><x-ic name="x" /></button></div>
            <div class="mb"><div class="fld"><label>Reason</label><textarea wire:model="reason" rows="2"></textarea>@error('reason')<div class="ferr">{{ $message }}</div>@enderror</div></div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Cancel</button><button class="btn pri danger">Reject</button></div>
        </form></div>
    @endif
</div>
