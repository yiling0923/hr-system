@php
    $rm = fn ($s) => \App\Support\Payroll::rm((int) $s); $paid = $run->isPaid(); $draft = $run->status === 'Draft';
    $steps = ['Draft', 'Pending Approval', 'Approved', 'Paid']; $caps = ['HR prepares', 'GM / CEO approves', 'HR pays', 'Locked']; $idx = array_search($run->status, $steps, true);
    $mon = $run->start()->format("M 'y");
@endphp
<div>
    <div class="top">
        <div><h1>Payroll</h1><p class="sub">Malaysia · monthly pay runs, payslips and statutory deductions (EPF, SOCSO, EIS, PCB)</p></div>
    </div>
    <div style="margin-bottom:14px"><a class="btn sm" href="{{ route('payroll') }}"><x-ic name="back" :size="15" />Back To All Pay Runs</a></div>

    <div class="card" style="margin-bottom:16px">
        <div class="calbar" style="margin:0 0 14px;display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap">
            <div><h2 style="margin:0">{{ $mon }} Pay Run <span class="idc" style="font-size:13px">{{ $run->code() }}</span></h2>
                <div class="muted small">Prepared by {{ $run->preparer?->name ?? '—' }}@if ($run->approved_by) · approved by {{ $run->approver->name }}@endif @if ($paid) · paid {{ $run->paid_at->format('j M y') }}@endif</div></div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-start">
                @if ($isHr && $draft)<button type="button" class="btn" wire:click="refreshRun"><x-ic name="redo" :size="15" />Recalculate</button><button type="button" class="btn pri" wire:click="ask('submit')"><x-ic name="check" :size="15" />Submit For Approval</button>@endif
                @if ($canApprove)<button type="button" class="btn" wire:click="openBack"><x-ic name="x" :size="15" />Send Back</button><button type="button" class="btn pri" wire:click="ask('approve')"><x-ic name="check" :size="15" />Approve</button>@endif
                @if ($isHr && $run->status === 'Approved')<button type="button" class="btn pri" wire:click="openPaid"><x-ic name="check" :size="15" />Mark As Paid</button>@endif
                @if ($isHr && in_array($run->status, ['Approved', 'Paid']))<button type="button" class="btn" wire:click="bank"><x-ic name="download" :size="15" />Bank File</button><button type="button" class="btn" wire:click="statutory"><x-ic name="download" :size="15" />Statutory Summary</button>@endif
            </div>
        </div>
        <div class="lc">
            @foreach ($steps as $i => $st)
                @php $cls = $paid || $i < $idx ? 'd' : ($i === $idx ? 'c' : ''); @endphp
                <div class="st {{ $cls }}"><i>@if ($cls === 'd')<x-ic name="check" :size="14" />@else{{ $i + 1 }}@endif</i><b>{{ $st === 'Pending Approval' ? 'Pending Approval' : $st }}</b><small>{{ $caps[$i] }}</small></div>
            @endforeach
        </div>
    </div>

    @if ($run->sent_back_note && $draft)<div class="note" style="margin-bottom:14px"><x-ic name="alert" :size="15" /> <span><b>Sent back:</b> {{ $run->sent_back_note }}</span></div>@endif

    <div class="grid g4" style="margin-bottom:16px">
        <x-tile><x-slot name="label">Gross Pay (RM)</x-slot> {{ $rm($tot['gross']) }}</x-tile>
        <x-tile><x-slot name="label">Net Pay (RM)</x-slot> {{ $rm($tot['net']) }}</x-tile>
        <x-tile><x-slot name="label">Employee Deductions (RM)</x-slot> {{ $rm($tot['ded']) }}</x-tile>
        <x-tile><x-slot name="label">Employer Cost (RM)</x-slot> {{ $rm($tot['er']) }}</x-tile>
    </div>

    @php $withMissing = $all->filter(fn ($l) => $missing->has($l->id) && ($missing[$l->id]['bank'] || $missing[$l->id]['statutory'])); @endphp
    @if ($isHr && $draft && $withMissing->isNotEmpty())
        <div class="note" style="margin-bottom:14px"><x-ic name="alert" :size="14" /> <span>{{ $withMissing->count() }} {{ $withMissing->count() === 1 ? 'person is' : 'people are' }} missing bank or statutory details. Fill them in from Onboarding before paying.</span></div>
    @endif
    @if ($hidden)<div class="note blue" style="margin-bottom:14px"><x-ic name="shield" :size="14" /> <span>{{ $hidden }} line{{ $hidden > 1 ? 's are' : ' is' }} restricted from you and left out of the totals.</span></div>@endif

    <div class="card"><div class="tw"><table class="cmp prl">
        <thead><tr><th>ID</th><th>Employee</th><th>Basic / Allowance</th><th>Unpaid &amp; Absent</th><th>Allow. + Bonus</th><th>Gross</th><th>EPF</th><th>SOCSO + EIS</th><th>PCB</th><th>Other</th><th>Net</th><th></th></tr></thead>
        <tbody>
        @foreach ($all as $l)
            @php $e = $l->employee; @endphp
            @if (! in_array($l->id, $visibleIds))
                <tr class="rstr" wire:key="l{{ $l->id }}"><td class="idc">{{ $e->code }}</td><td><span class="who"><x-avatar :employee="$e" /><b>{{ $e->name }}</b></span></td><td colspan="9"><x-ic name="shield" :size="13" /> Restricted</td><td></td></tr>
                @continue
            @endif
            @php $chg = $l->unpaid_sen + $l->absent_sen + $l->short_sen; $days = round((float) $l->unpaid_days + $l->absent_days + ($l->short_minutes ? $l->short_minutes / (int) config('hr.attendance.required_minutes') : 0), 2); $m = $missing[$l->id] ?? ['bank' => false, 'statutory' => false]; $miss = array_values(array_filter([$m['bank'] ? 'bank account' : null, $m['statutory'] ? 'EPF or tax no.' : null])); @endphp
            <tr wire:key="l{{ $l->id }}">
                <td class="idc">{{ $e->code }}</td>
                <td><div style="display:flex;align-items:center;gap:8px;white-space:nowrap"><span class="who"><x-avatar :employee="$e" /><b>{{ $e->name }}</b></span>@if ($l->intern)<span class="badge b-purple">Intern</span>@endif @if ($isHr && $miss)<span class="badge b-amber" data-tip="Missing: {{ implode(', ', $miss) }}" title="Missing: {{ implode(', ', $miss) }}">Details Missing</span>@endif</div>
                    @if ($l->paid_days < $l->month_days)<div class="muted small">{{ $l->paid_days }} of {{ $l->month_days }} days</div>@endif</td>
                <td data-sort="{{ $l->basic_sen }}">{{ $rm($l->basic_sen) }}</td>
                <td data-sort="{{ $chg }}">@if ($chg)<span style="color:var(--red)">-{{ $rm($chg) }}</span> <span class="muted small">{{ rtrim(rtrim(number_format($days, 2), '0'), '.') }}d</span>@else<span class="muted">—</span>@endif</td>
                <td>{{ ($l->allowance_sen + $l->bonus_sen) ? $rm($l->allowance_sen + $l->bonus_sen) : '—' }}</td>
                <td data-sort="{{ $l->gross_sen }}"><b>{{ $rm($l->gross_sen) }}</b></td>
                <td>{{ $l->epf_ee_sen ? $rm($l->epf_ee_sen) : '—' }}</td><td>{{ ($l->socso_ee_sen + $l->eis_ee_sen) ? $rm($l->socso_ee_sen + $l->eis_ee_sen) : '—' }}</td>
                <td>{{ $l->pcb_sen ? $rm($l->pcb_sen) : '—' }}@if ($l->pcb_sen && ! $l->pcb_overridden)<span class="muted small" title="Simplified estimate"> est.</span>@endif</td>
                <td>{{ $l->other_deduction_sen ? $rm($l->other_deduction_sen) : '—' }}@if ($l->other_deduction_sen && $l->other_desc)<div class="muted small">{{ $l->other_desc }}</div>@endif</td>
                <td data-sort="{{ $l->net_sen }}"><b>{{ $rm($l->net_sen) }}</b></td>
                <td><div class="acts">
                    <button type="button" class="ibtn" wire:click="viewSlip({{ $l->id }})" data-tip="View Payslip"><x-ic name="eye" :size="15" /></button>
                    @if ($isHr && $draft)<button type="button" class="ibtn" wire:click="openEdit({{ $l->id }})" data-tip="Edit Pay Line"><x-ic name="edit" :size="15" /></button>@endif
                </div></td>
            </tr>
        @endforeach
        </tbody>
    </table></div></div>

    <div class="card" style="margin-top:16px"><h3>History</h3><div class="dtl">
        @forelse ($events as $ev)<div><b>{{ $ev->text }}</b><small>{{ $ev->actor_name }} · {{ $ev->created_at->format('j M y · H:i') }}</small></div>@empty<div class="muted small">No history yet.</div>@endforelse
    </div></div>

    @include('livewire.payroll._slip-modal')

    @if ($editing)
        <div class="ov" wire:key="edit"><form class="mdl wide" wire:submit="saveEdit">
            <div class="mh"><div class="mt"><h3>Edit Pay Line</h3><div class="ms">{{ $editing->employee->name }} · {{ $mon }}</div></div><button type="button" class="ibtn" wire:click="closeModals"><x-ic name="x" /></button></div>
            <div class="mb">
                <div class="row2">
                    <div class="fld"><label>Allowances (RM)</label><input wire:model="eAllowance" inputmode="decimal">@error('eAllowance')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label>Bonus (RM)</label><input wire:model="eBonus" inputmode="decimal">@error('eBonus')<div class="ferr">{{ $message }}</div>@enderror</div>
                </div>
                <div class="row2">
                    <div class="fld"><label>Other Deduction (RM)</label><input wire:model="eOther" inputmode="decimal">@error('eOther')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label>Deduction Description</label><input wire:model="eOtherDesc" maxlength="80" placeholder="e.g. Salary advance">@error('eOtherDesc')<div class="ferr">{{ $message }}</div>@enderror</div>
                </div>
                <div class="fld"><label>PCB Override (RM) — Leave Blank To Use The Estimate</label><input wire:model="ePcb" inputmode="decimal" placeholder="{{ $editing->pcb_overridden ? 'Blank = estimate' : 'Estimate: '.$rm($editing->pcb_sen) }}">@error('ePcb')<div class="ferr">{{ $message }}</div>@enderror<div class="fhelp">The estimate is simplified. Enter the amount from your tax software to overwrite it.</div></div>
                <div class="fld"><label>Note On The Payslip (Optional)</label><textarea wire:model="eNote" rows="2" maxlength="200"></textarea>@error('eNote')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Cancel</button><button class="btn pri">Save Line</button></div>
        </form></div>
    @endif

    @if ($confirm === 'submit')
        <div class="ov" wire:key="c-sub"><div class="mdl cf">
            <div class="mb"><h3>Submit {{ $run->label() }} Pay Run?</h3><div class="cft">{{ $all->count() }} people. After submitting you can no longer edit the lines unless it is sent back.@if ($noBankNames->isNotEmpty())<br><br><b>{{ $noBankNames->count() }} {{ $noBankNames->count() > 1 ? 'people have' : 'person has' }} no bank details</b> ({{ $noBankNames->take(6)->join(', ') }}{{ $noBankNames->count() > 6 ? ' and '.($noBankNames->count() - 6).' more' : '' }}). You can still submit, but add their bank details before you export the bank file or mark the run as paid.@endif</div></div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Cancel</button><button type="button" class="btn pri" wire:click="submit">Submit</button></div>
        </div></div>
    @endif
    @if ($confirm === 'approve')
        <div class="ov" wire:key="c-app"><div class="mdl cf">
            <div class="mb"><h3>Approve {{ $run->label() }} Pay Run?</h3><div class="cft">Approving confirms the figures are correct.@if ($hidden)<br>{{ $hidden }} line{{ $hidden > 1 ? 's are' : ' is' }} restricted from you and {{ $hidden > 1 ? 'are' : 'is' }} included.@endif</div></div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Cancel</button><button type="button" class="btn pri" wire:click="approve">Approve</button></div>
        </div></div>
    @endif

    @if ($backOpen)
        <div class="ov" wire:key="back"><form class="mdl" wire:submit="saveBack">
            <div class="mh"><div class="mt"><h3>Send Back To HR</h3><div class="ms">{{ $run->label() }} Pay Run</div></div><button type="button" class="ibtn" wire:click="closeModals"><x-ic name="x" /></button></div>
            <div class="mb"><div class="fld"><label>Reason<span class="req">*</span></label><textarea wire:model="backNote" rows="2"></textarea>@error('backNote')<div class="ferr">{{ $message }}</div>@enderror</div></div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Cancel</button><button class="btn pri">Send Back</button></div>
        </form></div>
    @endif

    @if ($paidOpen)
        <div class="ov" wire:key="paid"><form class="mdl cf" wire:submit="savePaid">
            <div class="mb"><h3>Mark {{ $run->label() }} As Paid?</h3><div class="cft">This locks the pay run. Nothing in it can be changed afterwards, and payslips are released to staff.</div>
                <div class="fld" style="text-align:left;margin-top:14px"><label>Note (Optional, For Example The Bank Batch Reference)</label><input wire:model="paidNote" maxlength="100"></div></div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Cancel</button><button class="btn pri">Mark As Paid</button></div>
        </form></div>
    @endif

    @if ($cannotPayOpen)
        <div class="ov" wire:key="nopay"><div class="mdl">
            <div class="mh"><div class="mt"><h3>Cannot Mark As Paid Yet</h3><div class="ms">{{ $noBankNames->count() }} {{ $noBankNames->count() > 1 ? 'people have' : 'person has' }} no bank details</div></div><button type="button" class="ibtn" wire:click="closeModals"><x-ic name="x" /></button></div>
            <div class="mb"><div class="note" style="margin-bottom:10px"><x-ic name="alert" :size="14" /> <span>The salary cannot be transferred to: <b>{{ $noBankNames->take(6)->join(', ') }}{{ $noBankNames->count() > 6 ? ' and '.($noBankNames->count() - 6).' more' : '' }}</b>.</span></div>
                <p class="small muted">Add their bank and account number in the employee form (profile, Edit details), export the bank file again, then mark the run as paid.</p></div>
            <div class="mf"><button type="button" class="btn pri" wire:click="closeModals">Close</button></div>
        </div></div>
    @endif

    @if ($bankWarnOpen)
        <div class="ov" wire:key="bankwarn"><div class="mdl cf">
            <div class="mb"><h3>Some People Have No Bank Details</h3><div class="cft">{{ $noBankNames->count() }} {{ $noBankNames->count() > 1 ? 'people have' : 'person has' }} no bank account on record, so they are <b>left out of the bank file</b>: {{ $noBankNames->take(6)->join(', ') }}{{ $noBankNames->count() > 6 ? ' and '.($noBankNames->count() - 6).' more' : '' }}.<br><br>HR cannot transfer their salary until the details are collected. Open their profile, then Edit details, and add the bank and account number. Then export again.</div></div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Cancel</button><button type="button" class="btn pri" wire:click="bank(true)">Export Without Them</button></div>
        </div></div>
    @endif
</div>
