@php $rm = fn ($s) => number_format($s / 100, 2); @endphp
<div>
    <div class="top">
        <div><h1>Medical Benefits</h1><p class="sub">For confirmed employees, for yourself only. Panel clinics: the company pays the clinic directly. Dental and optical: you pay and claim.</p></div>
        <div style="display:flex;gap:8px">
            @if ($isHr)<button type="button" class="btn" wire:click="openLimits"><x-ic name="edit" :size="15" />Limits</button><button type="button" class="btn pri" wire:click="openVisit"><x-ic name="plus" :size="15" />Record Panel Visit</button>@endif
        </div>
    </div>

    <div class="tabs">
        <a class="{{ $tab === 'my' ? 'on' : '' }}" wire:click="setTab('my')">{{ $subject->is($me) ? 'My Benefits' : $subject->name }}</a>
        @if ($seesAll)<a class="{{ $tab === 'everyone' ? 'on' : '' }}" wire:click="setTab('everyone')">Everyone</a>@endif
        <a class="{{ $tab === 'policy' ? 'on' : '' }}" wire:click="setTab('policy')">Policy</a>
    </div>

    @if ($tab === 'my')
        @if (! $subject->is($me))<div style="margin-bottom:12px"><span class="badge b-blue">{{ $subject->name }}</span> <button type="button" class="btn sm" wire:click="$set('person', '')">Back To Me</button></div>@endif
        @if (! $f['eligible'])
            <div class="note" style="margin-bottom:16px"><x-ic name="alert" :size="15" /> <span>{{ $subject->is($me) ? 'You are' : $subject->name.' is' }} not a confirmed employee yet, so the medical benefits do not apply.</span></div>
        @endif
        <div class="grid g2" style="margin-bottom:16px">
            <div class="card">
                <b>Panel Clinics</b> <span class="muted small">· company pays the clinic</span>
                <div style="font-size:22px;font-weight:700;margin:6px 0">RM{{ $rm($f['panelLeft']) }} <span class="muted" style="font-size:13px;font-weight:500">left of RM{{ $rm($f['panelLimit']) }}</span></div>
                <div class="bar2"><i style="width:{{ $f['panelLimit'] ? min(100, $f['panelUsed'] / $f['panelLimit'] * 100) : 0 }}%"></i></div>
                <div class="small muted" style="margin-top:6px">Company paid RM{{ $rm($f['panelUsed']) }} this year. Show the HealthMetrics App at the clinic; without it there is no reimbursement.</div>
            </div>
            <div class="card">
                <b>Dental And Optical</b> <span class="muted small">· pay and claim</span>
                <div style="font-size:22px;font-weight:700;margin:6px 0">RM{{ $rm($f['dentalLeft']) }} <span class="muted" style="font-size:13px;font-weight:500">left of RM{{ $rm($f['dentalLimit']) }}</span></div>
                <div class="bar2"><i style="width:{{ $f['dentalLimit'] ? min(100, $f['dentalUsed'] / $f['dentalLimit'] * 100) : 0 }}%"></i></div>
                <div class="small muted" style="margin-top:6px">RM{{ $rm($f['dentalUsed']) }} claimed or paid. Send the claim within {{ $window }} days of the receipt date. <a class="lnk" href="{{ route('claims') }}">New claim</a></div>
            </div>
        </div>

        <div class="card" style="margin-bottom:16px">
            <h3 style="margin:0 0 10px">Panel Visits</h3>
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
            <h3 style="margin:0 0 10px">Dental And Optical Claims</h3>
            <div class="tw"><table>
                <thead><tr><th>Claim</th><th>Receipt Date</th><th>Claimed (RM)</th><th>Approved (RM)</th><th>Status</th></tr></thead>
                <tbody>
                @forelse ($claims as $c)
                    <tr><td class="idc">{{ $c->code }}</td><td>{{ $c->receipt_on->format('j M y') }}</td><td>{{ $c->rm() }}</td><td>{{ $c->approved_sen !== null ? $c->rm($c->approved_sen) : '—' }}</td><td><span class="badge {{ $c->badge() }}">{{ $c->status }}</span></td></tr>
                @empty
                    <tr><td colspan="5" class="empty">No dental or optical claims</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </div>

    @elseif ($tab === 'everyone')
        <div class="card"><div class="tw"><table>
            <thead><tr><th>ID</th><th>Employee</th><th>Department</th><th>Confirmed</th><th>Panel Used (RM)</th><th>Panel Left (RM)</th><th>Dental Used (RM)</th><th>Dental Left (RM)</th><th></th></tr></thead>
            <tbody>
            @foreach ($everyone as $row)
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
            @endforeach
            </tbody>
        </table></div></div>

    @else
        <div class="card" style="max-width:820px"><ul class="plain" style="line-height:1.75;margin:0;padding-left:18px">
            <li><b>Panel clinics:</b> confirmed employees, for yourself only. Up to RM{{ $rm($panelAll) }} a year for basic consultation and basic medication at HealthMetrics panel clinics. The company pays the clinic directly. Without the HealthMetrics App there is no reimbursement. Any excess is yours.</li>
            <li><b>Not covered (you pay):</b> pregnancy-related, annual check-up, special prescriptions, vitamins, supplements, vaccinations and tests without the panel's official letter. HR records them as Not Covered.</li>
            <li><b>Dental and optical:</b> confirmed employees, for yourself only, up to RM{{ $rm($dentalAll) }} a year. Pay first, then send a claim with the receipt within {{ $window }} days of the receipt date. The company pays up to the balance. The original receipt must reach HR.</li>
            <li><b>Joined after 1 January:</b> both yearly limits are prorated by your joining date.</li>
            <li><b>Medical certificates:</b> sick leave needs an MC from a panel clinic that bears your name. HR marks it Verified or Not Acceptable; a non-panel MC turns the sick leave into unpaid leave.</li>
            <li><b>Abuse:</b> tampering with, producing or buying a fake MC, or abusing the benefits, leads to a final warning or termination, and a police report may be recommended. The company may verify MCs and bills with the clinics.</li>
        </ul></div>
    @endif

    @if ($visitOpen)
        <div class="ov" wire:key="visit"><form class="mdl" wire:submit="saveVisit">
            <div class="mh"><div class="mt"><h3>Record Panel Visit</h3><div class="ms">From the clinic statement</div></div><button type="button" class="ibtn" wire:click="closeModals"><x-ic name="x" /></button></div>
            <div class="mb">
                <div class="fld"><label>Employee</label><select wire:model="vEmployee"><option value="">Choose…</option>@foreach ($eligibleList as $e)<option value="{{ $e->code }}">{{ $e->name }} ({{ $e->code }})</option>@endforeach</select>@error('vEmployee')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="row2">
                    <div class="fld"><label>Visit Date</label><input type="date" wire:model="vDate" max="{{ today()->format('Y-m-d') }}">@error('vDate')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label>Clinic</label><input wire:model="vClinic" maxlength="80">@error('vClinic')<div class="ferr">{{ $message }}</div>@enderror</div>
                </div>
                <div class="fld"><label>What Was It For</label><select wire:model.live="vKind">@foreach ($kinds as $k => $info)<option value="{{ $k }}">{{ $k }}{{ $info[0] ? '' : ' (Not Covered)' }}</option>@endforeach</select>@error('vKind')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Bill (RM)</label><input wire:model="vBill" inputmode="decimal" placeholder="65.00">@error('vBill')<div class="ferr">{{ $message }}</div>@enderror</div>
                @if ($kinds[$vKind][1] ?? false)
                    <div class="fld"><label>Panel's Official Letter (Required)</label><input type="file" wire:model="vLetter" accept=".pdf,.jpg,.jpeg,.png" style="height:auto;padding:8px">@error('vLetter')<div class="ferr">{{ $message }}</div>@enderror</div>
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
                    <div class="fld"><label>Panel Clinics (RM A Year)</label><input wire:model="lPanel" inputmode="decimal">@error('lPanel')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label>Dental And Optical (RM A Year)</label><input wire:model="lDental" inputmode="decimal">@error('lDental')<div class="ferr">{{ $message }}</div>@enderror</div>
                </div>
                <div class="fld"><label>Claim Window (Days After The Receipt)</label><input wire:model="lWindow" inputmode="numeric">@error('lWindow')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Cancel</button><button class="btn pri">Save Limits</button></div>
        </form></div>
    @endif
</div>
