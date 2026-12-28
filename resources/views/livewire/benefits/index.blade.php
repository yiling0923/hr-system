@php $rm = fn ($s) => number_format($s / 100, 2); @endphp
<div>
    <div class="top">
        <div><h1>Benefits</h1><p class="sub">Panel clinics, dental &amp; optical, and medical certificates.</p></div>
        <div style="display:flex;gap:8px">
            @if ($isHr)<button type="button" class="btn" wire:click="openLimits"><x-ic name="edit" :size="15" />Limits</button>@endif
        </div>
    </div>

    <div class="tabs">
        @if ($seesAll)<a class="{{ $tab === 'everyone' ? 'on' : '' }}" wire:click="setTab('everyone')">Everyone</a>@endif
        <a class="{{ $tab === 'my' ? 'on' : '' }}" wire:click="setTab('my')">{{ $subject->is($me) ? 'My Benefits' : $subject->name }}</a>
        @if ($seesAll)<a class="{{ $tab === 'visits' ? 'on' : '' }}" wire:click="setTab('visits')">Panel Visits</a>@endif
        <a class="{{ $tab === 'policy' ? 'on' : '' }}" wire:click="setTab('policy')">Policy</a>
    </div>

    @if ($tab === 'my')
        @if (! $subject->is($me))<div style="margin-bottom:12px"><span class="badge b-blue">{{ $subject->name }}</span> <button type="button" class="btn sm" wire:click="$set('person', '')">Back To Me</button></div>@endif
        @if (! $f['eligible'])
            <div class="note" style="margin-bottom:16px"><x-ic name="alert" :size="15" /> <span>{{ $subject->is($me) ? 'You are' : $subject->name.' is' }} not a confirmed employee yet, so the medical benefits do not apply.</span></div>
        @endif
        @php
            $pPct = $f['panelLimit'] ? min(100, round($f['panelUsed'] / $f['panelLimit'] * 100)) : 0;
            $dPct = $f['dentalLimit'] ? min(100, round($f['dentalUsed'] / $f['dentalLimit'] * 100)) : 0;
            $pFull = $f['panelLimit'] === $panelAll; $dFull = $f['dentalLimit'] === $dentalAll;
        @endphp
        <div class="grid g2" style="margin-bottom:var(--gap)">
            <div class="card">
                <h3 style="margin:0">Panel Clinics</h3><div class="muted small" style="margin:2px 0 12px">Basic consultation and medication, paid directly by the company. Show your HealthMetrics App.</div>
                <div style="display:flex;align-items:baseline;gap:8px"><b style="font-size:26px">RM {{ $rm($f['panelLeft']) }}</b><span class="muted">left of RM {{ $rm($f['panelLimit']) }}{{ $pFull ? '' : ' (prorated)' }}</span></div>
                <div class="hbar" style="max-width:none"><i style="width:{{ $pPct }}%;{{ $pPct >= 100 ? 'background:var(--red)' : '' }}"></i></div>
                <div class="small muted" style="margin-top:6px">RM {{ $rm($f['panelUsed']) }} used{{ $myExcess ? ' · RM '.$rm($myExcess).' borne by '.($subject->is($me) ? 'you' : 'the employee') : '' }}</div>
                <div class="small" style="margin-top:10px"><b>Without the app</b> the clinic charges you and there is no reimbursement.</div>
            </div>
            <div class="card">
                <h3 style="margin:0">Dental &amp; Optical</h3><div class="muted small" style="margin:2px 0 12px">Pay and claim. Submit the claim within {{ $window }} days of the receipt date and hand the original receipt to HR.</div>
                <div style="display:flex;align-items:baseline;gap:8px"><b style="font-size:26px">RM {{ $rm($f['dentalLeft']) }}</b><span class="muted">left of RM {{ $rm($f['dentalLimit']) }}{{ $dFull ? '' : ' (prorated)' }}</span></div>
                <div class="hbar" style="max-width:none"><i style="width:{{ $dPct }}%;{{ $dPct >= 100 ? 'background:var(--red)' : '' }}"></i></div>
                <div class="small muted" style="margin-top:6px">RM {{ $rm($f['dentalUsed']) }} used</div>
                @if ($f['eligible'] && $subject->is($me))<div style="margin-top:10px"><a class="btn sm pri" href="{{ route('claims', ['new' => 'dental']) }}"><x-ic name="receipt" :size="14" />Make A Dental &amp; Optical Claim</a></div>@endif
            </div>
        </div>

        <div class="card" style="margin-bottom:16px">
            <h3 style="margin:0 0 10px">{{ $subject->is($me) ? 'My' : 'Panel' }} Panel Clinic Visits · {{ $year }}</h3>
            <div class="tw"><table>
                <thead><tr><th>Date</th><th>Clinic</th><th>For</th><th>Bill (RM)</th><th>Company Paid (RM)</th><th>You Pay (RM)</th><th></th></tr></thead>
                <tbody>
                @forelse ($visits as $v)
                    <tr wire:key="v{{ $v->id }}" @if ($v->voided) style="opacity:.55" @endif>
                        <td style="white-space:nowrap" data-sort="{{ $v->visit_on->format('Y-m-d') }}">{{ $v->visit_on->format('j M y') }}</td>
                        <td>{{ $v->clinic }}</td>
                        <td>{{ $v->kind }}@if ($v->voided) <span class="badge b-grey">Voided</span><div class="muted small">{{ $v->void_reason }}</div>@endif
                            @if (! $v->voided && ! \App\Models\PanelVisit::KINDS[$v->kind][0])<span class="badge b-amber">Not Covered</span>@endif</td>
                        <td>{{ $rm($v->bill_sen) }}</td><td>{{ $rm($v->company_pays_sen) }}</td><td>{{ $rm($v->employee_pays_sen) }}</td>
                        <td><div class="acts">
                            @if ($v->letter_path)<a class="ibtn" href="{{ route('panel.letter', $v) }}" data-tip="Open Panel Letter"><x-ic name="file" :size="15" /></a>@endif
                            @if ($isHr && ! $v->voided)<button type="button" class="ibtn no" wire:click="openVoid({{ $v->id }})" data-tip="Void"><x-ic name="trash" :size="15" /></button>@endif
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">No panel visits recorded</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </div>

        <div class="card">
            <h3 style="margin:0 0 10px">{{ $subject->is($me) ? 'My' : '' }} Dental &amp; Optical Claims · {{ $year }}</h3>
            <div class="tw"><table>
                <thead><tr><th>Claim</th><th>Receipt Date</th><th>Claimed (RM)</th><th>Company Pays (RM)</th><th>Status</th></tr></thead>
                <tbody>
                @forelse ($claims as $c)
                    <tr><td class="idc">{{ $c->code }}</td><td>{{ $c->receipt_on->format('j M y') }}</td><td>{{ $c->rm() }}</td><td>{{ $c->approved_sen !== null ? $c->rm($c->approved_sen) : '—' }}</td><td><span class="badge {{ $c->badge() }}">{{ $c->label() }}</span></td></tr>
                @empty
                    <tr><td colspan="5" class="empty">No dental or optical claims</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </div>

        <div class="note blue" style="margin-top:var(--gap)"><x-ic name="shield" :size="14" /> <span>Medical certificates: only an MC from a <b>panel clinic</b> that bears your name is accepted. See the Policy tab.</span></div>

    @elseif ($tab === 'visits' && $seesAll)
        <div class="grid g4" style="margin-bottom:var(--gap)">
            <x-tile><x-slot name="label">Visits This Year</x-slot> {{ $visitStats['n'] }}</x-tile>
            <x-tile><x-slot name="label">Total Bills</x-slot> RM {{ $rm($visitStats['bills']) }}</x-tile>
            <x-tile><x-slot name="label">Paid By The Company</x-slot> <span style="color:#16a34a">RM {{ $rm($visitStats['company']) }}</span></x-tile>
            <x-tile><x-slot name="label">Borne By Employees</x-slot> <span style="color:#d97706">RM {{ $rm($visitStats['employee']) }}</span></x-tile>
        </div>
        <div class="card">
            <div class="calbar" style="margin:0 12px 8px"><div><h3 style="margin:0">Panel Clinic Visits · {{ $year }}</h3><div class="muted small">Recorded by HR from each clinic statement. The company pays the clinic directly.</div></div>@if ($isHr)<button type="button" class="btn pri" wire:click="openVisit"><x-ic name="plus" :size="15" />Record A Visit</button>@endif</div>
            <div class="tb">
                <div class="sbx"><x-ic name="search" :size="17" /><input wire:model.live.debounce.250ms="search" placeholder="Search by name, clinic or type…" autocomplete="off"></div>
                <div class="tbf"><span class="cnt">{{ $allVisits->count() }} Visits</span></div>
            </div>
            <div class="tw"><table>
                <thead><tr><th>ID</th><th>Employee</th><th>Date</th><th>Clinic</th><th>Type</th><th>Bill</th><th>Company Pays</th><th>Employee Pays</th><th></th></tr></thead>
                <tbody>
                @forelse ($allVisits as $v)
                    <tr wire:key="av{{ $v->id }}" @if ($v->voided) style="opacity:.5" @endif>
                        <td class="idc">PV-{{ str_pad((string) $v->id, 3, '0', STR_PAD_LEFT) }}</td>
                        <td><span class="who"><x-avatar :employee="$v->employee" /><b>{{ $v->employee->name }}</b></span></td>
                        <td style="white-space:nowrap" data-sort="{{ $v->visit_on->format('Y-m-d') }}">{{ $v->visit_on->format('j M y') }}</td>
                        <td>{{ $v->clinic }}</td>
                        <td>{{ $v->kind }}@if ($v->letter_path) <a class="chip" href="{{ route('panel.letter', $v) }}" title="Panel letter"><x-ic name="file" :size="12" />Letter</a>@endif @if ($v->voided) <span class="badge b-grey">Voided</span>@endif</td>
                        <td>{{ $rm($v->bill_sen) }}</td>
                        <td><b>{{ $v->voided ? '—' : $rm($v->company_pays_sen) }}</b></td>
                        <td>{!! $v->voided ? '—' : ($v->employee_pays_sen ? '<span style="color:#b45309;font-weight:600">'.$rm($v->employee_pays_sen).'</span>' : '<span class="muted">0.00</span>') !!}</td>
                        <td><div class="acts">@if ($isHr && ! $v->voided)<button type="button" class="ibtn no" wire:click="openVoid({{ $v->id }})" data-tip="Void This Record"><x-ic name="x" :size="15" /></button>@endif</div></td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="empty">No visits recorded</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </div>

    @elseif ($tab === 'everyone')
        <div class="card">
            <div class="tb">
                <div class="sbx"><x-ic name="search" :size="17" /><input wire:model.live.debounce.250ms="search" placeholder="Search by name or ID…" autocomplete="off"></div>
                <div class="tbf">
                    <select wire:model.live="dept" class="{{ $dept ? 'act' : '' }}"><option value="">All Departments</option>@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>
                    <select wire:model.live="confirmed" class="{{ $confirmed ? 'act' : '' }}"><option value="">All Confirmation</option><option value="yes">Confirmed</option><option value="no">Not Yet Confirmed</option></select>
                    <span class="cnt">{{ $everyone->count() }} {{ $everyone->count() === 1 ? 'Person' : 'People' }}</span>
                </div>
            </div>
            <div class="tw"><table>
            <thead><tr><th>ID</th><th>Employee</th><th>Department</th><th>Confirmed</th><th>Panel Used (RM)</th><th>Panel Left (RM)</th><th>Dental Used (RM)</th><th>Dental Left (RM)</th><th></th></tr></thead>
            <tbody>
            @forelse ($everyone as $row)
                @php $e = $row['e']; @endphp
                <tr wire:key="e{{ $e->id }}">
                    <td class="idc">{{ $e->code }}</td>
                    <td><span class="who"><x-avatar :employee="$e" /><b>{{ $e->name }}</b></span></td>
                    <td>{{ $e->department->name }}</td>
                    <td>{!! $row['eligible'] ? '<span class="badge b-green">Yes</span>' : '<span class="badge b-grey">Not Yet</span>' !!}</td>
                    @if ($row['eligible'])
                        <td data-sort="{{ $row['panelUsed'] }}">{{ $rm($row['panelUsed']) }}</td><td data-sort="{{ $row['panelLeft'] }}">{{ $rm($row['panelLeft']) }}</td>
                        <td data-sort="{{ $row['dentalUsed'] }}">{{ $rm($row['dentalUsed']) }}</td><td data-sort="{{ $row['dentalLeft'] }}">{{ $rm($row['dentalLeft']) }}</td>
                    @else<td colspan="4" class="muted">—</td>@endif
                    <td><div class="acts"><button type="button" class="ibtn" wire:click="$set('person', '{{ $e->code }}'); $set('tab', 'my')" data-tip="Open"><x-ic name="eye" :size="15" /></button></div></td>
                </tr>
            @empty
                <tr><td colspan="9" class="empty">No one matches</td></tr>
            @endforelse
            </tbody>
        </table></div></div>

    @else
        @php
            $pv = ['panel' => 'RM'.number_format($panelAll / 100), 'dental' => 'RM'.number_format($dentalAll / 100), 'window' => $window];
            $I = fn (array $xs) => array_map(fn ($x) => ['t' => null, 'x' => $x], $xs);
        @endphp
        <div class="grid g2" style="align-items:start">
            <div class="card"><livewire:policy-editor policy-key="benefits.panel" mode="list" heading="Panel Clinics" :vars="$pv" :default="$I([
                '**Confirmed employees only**, for self only.',
                'Maximum **{panel} per year** for medical expenses at all HealthMetrics panel clinics. Any excess amount is borne by the employee.',
                'The company pays **directly** for basic consultation and basic medication at panel clinics only.',
                'Just show your **HealthMetrics App** at the panel clinic for treatment. With the app, the clinic does not charge you.',
                'Without the app, the clinic charges you and there is **no reimbursement** from the company.'])" /></div>
            <div class="card"><livewire:policy-editor policy-key="benefits.dental" mode="list" heading="Dental & Optical" :vars="$pv" :default="$I([
                '**All confirmed employees**, for self only.',
                '**{dental} per year** subsidy for any dental treatment or optical.',
                '**Pay and claim** basis. Any excess over {dental} is borne by the employee.',
                'Submit the **original receipt** to the Human Resources Department for acknowledgement.',
                'Submit the claim within **{window} days** after the date on the original receipt.'])" /></div>
        </div>
        <div class="card" style="margin-top:var(--gap)"><livewire:policy-editor policy-key="benefits.special" mode="list" heading="Special Attention" :vars="$pv" :default="$I([
            'For employees who do not join for the full year as at 1 January, the annual limit is **prorated** by joining date.',
            'The company does **not** cover any pregnancy-related check-up or medication.',
            'The company does **not** cover any annual medical check-up.',
            'Special prescriptions, vitamins, supplements, vaccinations and tests are **not eligible**.',
            'Any further check-up or test needs an **official letter from the panel** for the Human Resources Manager\'s approval. Otherwise the employee covers the cost.',
            'A medical certificate (MC) from a **panel** clinic is **acceptable** and must bear the employee\'s name.',
            'An MC from a **non-panel** clinic is **not acceptable**.',
            'The company reserves the right to verify the MC and the medical bill with the panel clinics.',
            'Final warning or termination, and a recommendation to file a police report, if an employee abuses the medical benefits or the MC (tampering with an MC, producing a fake MC, buying a fake MC, and so on).'])" /></div>
    @endif

    @if ($visitOpen)
        <div class="ov" wire:key="visit"><form class="mdl" wire:submit="saveVisit">
            <div class="mh"><div class="mt"><h3>Record Panel Visit</h3><div class="ms">From the clinic statement</div></div><button type="button" class="ibtn" wire:click="closeModals"><x-ic name="x" /></button></div>
            <div class="mb">
                <div class="fld"><label>Employee<span class="req">*</span></label><select wire:model="vEmployee"><option value="">Choose…</option>@foreach ($eligibleList as $e)<option value="{{ $e->code }}">{{ $e->name }} ({{ $e->code }})</option>@endforeach</select>@error('vEmployee')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="row2">
                    <div class="fld"><label>Visit Date<span class="req">*</span></label><input type="date" wire:model="vDate" max="{{ today()->format('Y-m-d') }}">@error('vDate')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label>Clinic<span class="req">*</span></label><input wire:model="vClinic" maxlength="80">@error('vClinic')<div class="ferr">{{ $message }}</div>@enderror</div>
                </div>
                <div class="fld"><label>What Was It For<span class="req">*</span></label><select wire:model.live="vKind">@foreach ($kinds as $k => $info)<option value="{{ $k }}">{{ $k }}{{ $info[0] ? '' : ' (Not Covered)' }}</option>@endforeach</select>@error('vKind')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Bill (RM)<span class="req">*</span></label><input wire:model="vBill" inputmode="decimal" placeholder="65.00">@error('vBill')<div class="ferr">{{ $message }}</div>@enderror</div>
                @if ($kinds[$vKind][1] ?? false)
                    <div class="fld"><label>Panel's Official Letter<span class="req">*</span></label><input type="file" wire:model="vLetter" accept=".pdf,.jpg,.jpeg,.png" style="height:auto;padding:8px">@error('vLetter')<div class="ferr">{{ $message }}</div>@enderror</div>
                @endif
                <div class="fld"><label>Note (Optional)</label><input wire:model="vNote" maxlength="200"></div>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Cancel</button><button class="btn pri">Save Visit</button></div>
        </form></div>
    @endif

    @if ($voiding)
        <div class="ov" wire:key="void"><form class="mdl" wire:submit="saveVoid">
            <div class="mh"><div class="mt"><h3>Void Panel Visit</h3><div class="ms">{{ $voiding->employee->name }} · {{ $voiding->visit_on->format('j M y') }} · RM{{ $rm($voiding->bill_sen) }}</div></div><button type="button" class="ibtn" wire:click="closeModals"><x-ic name="x" /></button></div>
            <div class="mb"><div class="fld"><label>Reason</label><textarea wire:model="voidReason" rows="2"></textarea>@error('voidReason')<div class="ferr">{{ $message }}</div>@enderror</div></div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Cancel</button><button class="btn pri danger">Void Visit</button></div>
        </form></div>
    @endif

    @if ($limitsOpen)
        <div class="ov" wire:key="limits"><form class="mdl" wire:submit="saveLimits">
            <div class="mh"><div class="mt"><h3>Benefit Limits</h3><div class="ms">Changes are saved in the audit history</div></div><button type="button" class="ibtn" wire:click="closeModals"><x-ic name="x" /></button></div>
            <div class="mb">
                <div class="row2">
                    <div class="fld"><label>Panel Clinics (RM A Year)<span class="req">*</span></label><input wire:model="lPanel" inputmode="decimal">@error('lPanel')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label>Dental And Optical (RM A Year)<span class="req">*</span></label><input wire:model="lDental" inputmode="decimal">@error('lDental')<div class="ferr">{{ $message }}</div>@enderror</div>
                </div>
                <div class="fld"><label>Claim Window (Days After The Receipt)<span class="req">*</span></label><input wire:model="lWindow" inputmode="numeric">@error('lWindow')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Cancel</button><button class="btn pri">Save Limits</button></div>
        </form></div>
    @endif
</div>
