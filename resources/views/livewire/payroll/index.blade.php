<div>
    <div class="top">
        <div><h1>Payroll</h1><p class="sub">One pay run a month. HR prepares, the GM or CEO approves, HR marks it paid and it locks. One day of pay is the monthly salary ÷ 26.</p></div>
        @if ($isHr)<button type="button" class="btn pri" wire:click="openPrepare"><x-ic name="plus" :size="15" />Prepare Pay Run</button>@endif
    </div>
    <div class="tabs">
        <a class="{{ $tab === 'runs' ? 'on' : '' }}" wire:click="setTab('runs')">Pay Runs</a>
        <a class="{{ $tab === 'rates' ? 'on' : '' }}" wire:click="setTab('rates')">Rates</a>
    </div>

    @if ($tab === 'runs')
        <div class="card"><div class="tw"><table>
            <thead><tr><th>Month</th><th>People</th><th>Status</th><th>Prepared By</th><th>Approved By</th><th>Paid</th><th></th></tr></thead>
            <tbody>
            @forelse ($runs as $r)
                <tr wire:key="r{{ $r->id }}">
                    <td data-sort="{{ $r->month }}"><b>{{ $r->label() }}</b></td>
                    <td>{{ $r->lines_count }}</td>
                    <td><span class="badge {{ $r->badge() }}">{{ $r->status }}</span>@if ($r->sent_back_note && $r->status === 'Draft')<div class="muted small">Sent back: {{ $r->sent_back_note }}</div>@endif</td>
                    <td>{{ $r->preparer?->name ?? '—' }}</td>
                    <td>{{ $r->approver?->name ?? '—' }}</td>
                    <td>{{ $r->paid_at?->format('j M y') ?? '—' }}</td>
                    <td><div class="acts"><a class="ibtn" href="{{ route('payroll.show', $r->month) }}" data-tip="Open"><x-ic name="eye" :size="15" /></a></div></td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty">No pay runs yet</td></tr>
            @endforelse
            </tbody>
        </table></div></div>
    @else
        <div class="card" style="max-width:760px">
            <div class="note" style="margin-bottom:14px"><x-ic name="alert" :size="15" /> <span>These are <b>demo values</b>. An accountant must check them against the official EPF, PERKESO and LHDN tables before real use. {{ $isHr ? 'Every change is saved in the audit history.' : 'Only HR can change them.' }}</span></div>
            <form wire:submit="saveRates">
                <div class="row2">
                @foreach ($labels as $k => $label)
                    <div class="fld"><label>{{ $label }}</label>
                        @if ($k === 'intern_eis')
                            <select wire:model="rates.{{ $k }}" @disabled(! $isHr)><option value="1">Yes</option><option value="0">No</option></select>
                        @else
                            <input wire:model="rates.{{ $k }}" inputmode="decimal" @readonly(! $isHr)>
                        @endif
                        @error('rates.'.$k)<div class="ferr">{{ $message }}</div>@enderror</div>
                @endforeach
                </div>
                @if ($isHr)<div style="margin-top:8px"><button class="btn pri">Save Rates</button></div>@endif
            </form>
            <p class="small muted" style="margin-bottom:0">PCB (monthly tax) is a simplified estimate: yearly pay less RM9,000 personal relief and EPF (up to RM4,000), taxed on the resident bands. HR can overwrite it for each person in a pay run.</p>
        </div>
    @endif

    @if ($prepareOpen)
        <div class="ov" wire:key="prep"><form class="mdl" wire:submit="prepare">
            <div class="mh"><div class="mt"><h3>Prepare Pay Run</h3><div class="ms">Pulls salary, unpaid leave, absent days (from attendance records) and short hours HR chose to deduct</div></div><button type="button" class="ibtn" wire:click="$set('prepareOpen', false)"><x-ic name="x" /></button></div>
            <div class="mb"><div class="fld"><label>Month</label><input type="month" wire:model="month" max="{{ today()->format('Y-m') }}">@error('month')<div class="ferr">{{ $message }}</div>@enderror</div></div>
            <div class="mf"><button type="button" class="btn" wire:click="$set('prepareOpen', false)">Cancel</button><button class="btn pri">Prepare</button></div>
        </form></div>
    @endif
</div>
