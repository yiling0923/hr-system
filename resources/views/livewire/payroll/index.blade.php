@php
    $S = fn ($k) => \App\Models\Setting::int($k);
    $pct = fn ($k) => rtrim(rtrim(number_format($S($k) / 100, 2, '.', ''), '0'), '.');
    $rmv = fn ($k) => number_format($S($k) / 100, 2);
@endphp
<div>
    <div class="top">
        <div><h1>Payroll</h1><p class="sub">Malaysia · monthly pay runs, payslips and statutory deductions (EPF, SOCSO, EIS, PCB)</p></div>
        @if ($isHr && $tab === 'runs')<button type="button" class="btn pri" wire:click="openPrepare"><x-ic name="plus" :size="15" />New Pay Run</button>@endif
    </div>
    <div class="tabs">
        @if ($seesAll)<a class="{{ $tab === 'runs' ? 'on' : '' }}" wire:click="setTab('runs')">Pay Runs</a>@endif
        <a class="{{ $tab === 'slips' ? 'on' : '' }}" wire:click="setTab('slips')">My Payslips</a>
        @if ($seesAll)<a class="{{ $tab === 'rates' ? 'on' : '' }}" wire:click="setTab('rates')">Settings</a>@endif
    </div>

    @if ($tab === 'runs')
        <div class="card"><div class="tw"><table>
            <thead><tr><th>ID</th><th>Month</th><th>Status</th><th>People</th><th>Gross Pay</th><th>Net Pay</th><th>Employer Cost</th><th>Prepared By</th><th></th></tr></thead>
            <tbody>
            @forelse ($runs as $r)
                @php $t = $totals[$r->id]; $f = fn ($s) => number_format($s / 100, 2); @endphp
                <tr wire:key="r{{ $r->id }}">
                    <td class="idc">{{ $r->code() }}</td>
                    <td data-sort="{{ $r->month }}"><b>{{ $r->start()->format("M 'y") }}</b></td>
                    <td><span class="badge {{ $r->badge() }}">{{ $r->status }}</span>@if ($r->sent_back_note && $r->status === 'Draft')<div class="muted small">Sent back: {{ $r->sent_back_note }}</div>@endif</td>
                    <td>{{ $t['n'] }}@if ($t['hidden']) <span class="muted small">+{{ $t['hidden'] }} restricted</span>@endif</td>
                    <td data-sort="{{ $t['gross'] }}">{{ $f($t['gross']) }}</td><td data-sort="{{ $t['net'] }}">{{ $f($t['net']) }}</td><td data-sort="{{ $t['cost'] }}">{{ $f($t['cost']) }}</td>
                    <td>{{ $r->preparer?->name ?? '—' }}</td>
                    <td><div class="acts"><a class="ibtn" href="{{ route('payroll.show', $r->month) }}" data-tip="Open Pay Run"><x-ic name="eye" :size="15" /></a></div></td>
                </tr>
            @empty
                <tr><td colspan="9" class="empty">No pay runs yet. HR creates one each month.</td></tr>
            @endforelse
            </tbody>
        </table></div><div class="small muted" style="margin-top:10px">Amounts in RM. A GM does not see the CEO's pay, so their totals leave it out.</div></div>
    @elseif ($tab === 'slips')
        @include('livewire.payroll._slips')
    @else
        <div class="note"><x-ic name="alert" :size="14" /> <span><b>Demo rates.</b> These are editable settings, not official figures. Confirm every rate, ceiling and the tax estimate against the current EPF, PERKESO and LHDN tables before real use.{{ $isHr ? ' Every change is saved in the audit history.' : ' Only HR can change them.' }}</span></div>
        <div class="card"><div class="calbar" style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:8px"><div><h3 style="margin:0">Statutory Settings</h3><div class="muted small">Effective from {{ \Carbon\Carbon::parse(\App\Models\Setting::get('rates_effective'))->format('j M y') }} · applies to new pay runs, and to drafts after Recalculate</div></div>@if ($isHr)<button type="button" class="btn pri" wire:click="openEdit"><x-ic name="edit" :size="15" />Edit Settings</button>@endif</div>
        <div class="tw"><table><thead><tr><th>Item</th><th>Setting</th><th>Notes</th></tr></thead><tbody>
            <tr><td><b>EPF Employee</b></td><td>{{ $pct('epf_ee_bp') }}%</td><td class="muted">Age 60+: {{ $pct('epf_ee_60_bp') }}%</td></tr>
            <tr><td><b>EPF Employer</b></td><td>{{ $pct('epf_er_bp') }}% (wages up to {{ $rmv('epf_high_above_sen') }}) · {{ $pct('epf_er_high_bp') }}% above</td><td class="muted">Age 60+: {{ $pct('epf_er_60_bp') }}% · rounded up to the next RM</td></tr>
            <tr><td><b>SOCSO</b></td><td>Employee {{ $pct('socso_ee_bp') }}% · employer {{ $pct('socso_er_bp') }}%</td><td class="muted">Wage ceiling {{ $rmv('wage_ceiling_sen') }} · age 60+: employer {{ $pct('socso_er_60_bp') }}% only</td></tr>
            <tr><td><b>EIS</b></td><td>Employee {{ $pct('eis_ee_bp') }}% · employer {{ $pct('eis_er_bp') }}%</td><td class="muted">Wage ceiling {{ $rmv('wage_ceiling_sen') }} · not for age 60+</td></tr>
            <tr><td><b>HRD Corp Levy</b></td><td>{{ $S('hrd_bp') > 0 ? 'On · '.$pct('hrd_bp').'% (employer)' : 'Off' }}</td><td class="muted">Employer only</td></tr>
            <tr><td><b>Interns</b></td><td>{{ collect(['EPF' => 'intern_epf', 'SOCSO' => 'intern_socso', 'EIS' => 'intern_eis'])->filter(fn ($k) => $S($k))->keys()->join(' + ') ?: 'No statutory deductions' }}</td><td class="muted">Interns are paid an allowance instead of a salary</td></tr>
            <tr><td><b>One Day Of Pay</b></td><td>Monthly pay ÷ {{ $S('day_divisor') }}</td><td class="muted">Used for unpaid leave and absent days</td></tr>
            <tr><td><b>Tax Estimate</b></td><td>Self {{ $rmv('relief_self_sen') }} · spouse {{ $rmv('relief_spouse_sen') }} · child {{ $rmv('relief_child_sen') }}</td><td class="muted">Simplified progressive estimate. HR can overwrite PCB per person</td></tr>
        </tbody></table></div></div>
    @endif

    @include('livewire.payroll._slip-modal')

    @if ($prepareOpen)
        <div class="ov" wire:key="prep"><form class="mdl" wire:submit="prepare">
            <div class="mh"><div class="mt"><h3>New Pay Run</h3><div class="ms">Pre-filled from salaries, leave and attendance</div></div><button type="button" class="ibtn" wire:click="$set('prepareOpen', false)"><x-ic name="x" /></button></div>
            <div class="mb"><div class="fld"><label>Month</label><select wire:model="month">@foreach ($monthOptions as [$v, $l])<option value="{{ $v }}">{{ $l }}</option>@endforeach</select>@error('month')<div class="ferr">{{ $message }}</div>@enderror</div>
                <p class="small muted">Unpaid leave, absent days and short hours that HR marked "Deduct from pay" are deducted automatically (one day = monthly pay ÷ {{ $S('day_divisor') }}). You can add allowances, bonuses and other deductions before submitting.</p></div>
            <div class="mf"><button type="button" class="btn" wire:click="$set('prepareOpen', false)">Cancel</button><button class="btn pri">Create Draft</button></div>
        </form></div>
    @endif

    @if ($editOpen)
        @php $grp = [
            'EPF' => ['epf_ee_bp', 'epf_er_bp', 'epf_er_high_bp', 'epf_high_above_sen', 'epf_ee_60_bp', 'epf_er_60_bp'],
            'SOCSO And EIS' => ['socso_ee_bp', 'socso_er_bp', 'socso_er_60_bp', 'wage_ceiling_sen', 'eis_ee_bp', 'eis_er_bp'],
        ]; @endphp
        <div class="ov" wire:key="setedit"><form class="mdl wide" wire:submit="saveRates">
            <div class="mh"><div class="mt"><h3>Statutory Settings</h3><div class="ms">Applies to new pay runs and to drafts after Recalculate</div></div><button type="button" class="ibtn" wire:click="$set('editOpen', false)"><x-ic name="x" /></button></div>
            <div class="mb">
                @foreach ($grp as $title => $keys)
                    <div class="sech"><b>{{ $title }}</b></div><div class="row2">
                    @foreach ($keys as $k)<div class="fld"><label>{{ $labels[$k] }}</label><input wire:model="rates.{{ $k }}" inputmode="decimal">@error('rates.'.$k)<div class="ferr">{{ $message }}</div>@enderror</div>@endforeach
                    </div>
                @endforeach
                <div class="sech"><b>Interns</b></div><div class="row2">
                    @foreach (['intern_epf' => 'EPF', 'intern_socso' => 'SOCSO', 'intern_eis' => 'EIS'] as $k => $n)<div class="fld"><label>{{ $n }} Applies To Interns</label><select wire:model="rates.{{ $k }}"><option value="1">Yes</option><option value="0">No</option></select>@error('rates.'.$k)<div class="ferr">{{ $message }}</div>@enderror</div>@endforeach
                </div>
                <div class="sech"><b>Other</b></div><div class="row2">
                    <div class="fld"><label>Days In A Month For One Day Of Pay</label><input wire:model="rates.day_divisor" inputmode="numeric">@error('rates.day_divisor')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label>HRD Corp Levy % (0 = Off)</label><input wire:model="rates.hrd_bp" inputmode="decimal">@error('rates.hrd_bp')<div class="ferr">{{ $message }}</div>@enderror</div>
                </div>
                <div class="sech"><b>Tax Estimate Reliefs (RM A Year)</b></div><div class="row2">
                    @foreach (['relief_self_sen' => 'Self', 'relief_spouse_sen' => 'Spouse', 'relief_child_sen' => 'Each Child', 'relief_epf_sen' => 'EPF (Up To)', 'relief_socso_sen' => 'SOCSO + EIS (Up To)'] as $k => $n)<div class="fld"><label>{{ $n }}</label><input wire:model="rates.{{ $k }}" inputmode="decimal">@error('rates.'.$k)<div class="ferr">{{ $message }}</div>@enderror</div>@endforeach
                </div>
                <div class="fld"><label>Effective From</label><input type="date" wire:model="effective">@error('effective')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="$set('editOpen', false)">Cancel</button><button class="btn pri">Save Settings</button></div>
        </form></div>
    @endif
</div>
