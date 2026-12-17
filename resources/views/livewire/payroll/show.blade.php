@php $rm = fn ($s) => \App\Support\Payroll::rm((int) $s); $paid = $run->isPaid(); $draft = $run->status === 'Draft'; @endphp
<div>
    <div class="top">
        <div><h1>Pay Run — {{ $run->label() }} <span class="badge {{ $run->badge() }}" style="vertical-align:middle">{{ $run->status }}</span></h1>
            <p class="sub"><a class="lnk" href="{{ route('payroll') }}">All pay runs</a>
                @if ($run->prepared_by) · prepared by {{ $run->preparer->name }}@endif @if ($run->approved_by) · approved by {{ $run->approver->name }} {{ $run->approved_at->format('j M y') }}@endif @if ($paid) · paid {{ $run->paid_at->format('j M y') }} by {{ $run->payer->name }}, locked @endif</p></div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            @if ($isHr && $draft)<button type="button" class="btn" wire:click="refreshRun"><x-ic name="redo" :size="15" />Pull Again</button><button type="button" class="btn pri" wire:click="submit" wire:confirm="Submit this pay run to the GM or CEO?"><x-ic name="check" :size="15" />Submit For Approval</button>@endif
            @if ($canApprove)<button type="button" class="btn" wire:click="openBack">Send Back</button><button type="button" class="btn pri" wire:click="approve"><x-ic name="check" :size="15" />Approve</button>@endif
            @if ($isHr && $run->status === 'Approved')<button type="button" class="btn pri" wire:click="openPaid"><x-ic name="wallet" :size="15" />Mark As Paid</button>@endif
            @if ($isHr && in_array($run->status, ['Approved', 'Paid']))<a class="btn" href="{{ route('payroll.bank', $run) }}"><x-ic name="download" :size="15" />Bank File</a>@endif
            @if ($isHr)<a class="btn" href="{{ route('payroll.statutory', $run) }}"><x-ic name="download" :size="15" />Statutory Summary</a>@endif
        </div>
    </div>

    @if ($run->sent_back_note && $draft)<div class="note" style="margin-bottom:14px"><x-ic name="alert" :size="15" /> <span><b>Sent back:</b> {{ $run->sent_back_note }}</span></div>@endif
    @php $noBank = $lines->filter(fn ($l) => $missing[$l->id]['bank']); $noStat = $lines->filter(fn ($l) => $missing[$l->id]['statutory']); @endphp
    @if ($isHr && ($noBank->isNotEmpty() || $noStat->isNotEmpty()) && ! $paid)
        <div class="note" style="margin-bottom:14px"><x-ic name="alert" :size="15" /> <span>
            @if ($noBank->isNotEmpty())<b>Bank details missing:</b> {{ $noBank->pluck('employee.name')->join(', ') }}. They are left out of the bank file and "Mark As Paid" is blocked until the employee form has them.@endif
            @if ($noStat->isNotEmpty())<div><b>EPF or tax number missing:</b> {{ $noStat->pluck('employee.name')->join(', ') }}.</div>@endif</span></div>
    @endif
    @if ($hidden)<div class="muted small" style="margin-bottom:10px">One line is hidden from you and left out of the totals.</div>@endif

    <div class="grid g4" style="margin-bottom:16px">
        <div class="card stat"><b>{{ $lines->count() }}</b><span>People</span></div>
        <div class="card stat"><b>RM{{ $rm($tot['gross']) }}</b><span>Gross Pay</span></div>
        <div class="card stat"><b>RM{{ $rm($tot['net']) }}</b><span>Net Pay</span></div>
        <div class="card stat"><b>RM{{ $rm($tot['er']) }}</b><span>Employer Contributions</span></div>
    </div>

    <div class="card"><div class="tw"><table>
        <thead><tr><th>ID</th><th>Employee</th><th>Basic</th><th>Pay Changes</th><th>Allowance / Bonus</th><th>Gross</th><th>EPF</th><th>SOCSO + EIS</th><th>PCB</th><th>Other</th><th>Net Pay</th><th></th></tr></thead>
        <tbody>
        @foreach ($lines as $l)
            @php $e = $l->employee; $chg = $l->unpaid_sen + $l->absent_sen + $l->short_sen; $m = $missing[$l->id]; @endphp
            <tr wire:key="l{{ $l->id }}">
                <td class="idc">{{ $e->code }}</td>
                <td><span class="who"><x-avatar :employee="$e" /><b>{{ $e->name }}</b></span>
                    @if ($l->paid_days < $l->month_days)<div class="muted small">{{ $l->paid_days }} of {{ $l->month_days }} days</div>@endif
                    @if ($m['bank'] || $m['statutory'])<span class="badge b-amber">Details Missing</span>@endif</td>
                <td data-sort="{{ $l->basic_sen }}">{{ $rm($l->basic_sen) }}</td>
                <td data-sort="{{ $chg }}">{{ $chg ? '-'.$rm($chg) : '—' }}@if ($chg)<div class="muted small">@if ($l->unpaid_sen){{ rtrim(rtrim(number_format($l->unpaid_days, 1), '0'), '.') }} unpaid @endif @if ($l->absent_sen){{ $l->absent_days }} absent @endif @if ($l->short_sen)short {{ \App\Support\Attendance::hm($l->short_minutes) }}@endif</div>@endif</td>
                <td>{{ ($l->allowance_sen + $l->bonus_sen) ? $rm($l->allowance_sen + $l->bonus_sen) : '—' }}@if ($l->adjust_note)<div class="muted small">{{ $l->adjust_note }}</div>@endif</td>
                <td data-sort="{{ $l->gross_sen }}">{{ $rm($l->gross_sen) }}</td>
                <td>{{ $rm($l->epf_ee_sen) }}</td><td>{{ $rm($l->socso_ee_sen + $l->eis_ee_sen) }}</td>
                <td>{{ $rm($l->pcb_sen) }}@if ($l->pcb_overridden)<div class="muted small">Typed by HR</div>@endif</td>
                <td>{{ $l->other_deduction_sen ? $rm($l->other_deduction_sen) : '—' }}</td>
                <td data-sort="{{ $l->net_sen }}"><b>{{ $rm($l->net_sen) }}</b></td>
                <td><div class="acts">
                    @if ($isHr && $draft)<button type="button" class="ibtn" wire:click="openEdit({{ $l->id }})" data-tip="Add Allowance, Bonus Or Deduction"><x-ic name="edit" :size="15" /></button>@endif
                    @if ($paid)<a class="ibtn" href="{{ route('payslip', $l) }}" target="_blank" data-tip="Open Payslip (PDF)"><x-ic name="file" :size="15" /></a>@endif
                </div></td>
            </tr>
        @endforeach
        </tbody>
        <tfoot><tr><td colspan="5"><b>Total</b></td><td><b>{{ $rm($tot['gross']) }}</b></td><td colspan="4"><span class="muted small">Deductions {{ $rm($tot['ded']) }}</span></td><td><b>{{ $rm($tot['net']) }}</b></td><td></td></tr></tfoot>
    </table></div>
    <p class="small muted" style="margin:10px 0 0">Amounts are in RM. All rates are demo values until an accountant checks them. Pay changes are unpaid leave, absent days and short hours HR chose to deduct.</p></div>

    @if ($editing)
        <div class="ov" wire:key="edit"><form class="mdl" wire:submit="saveEdit">
            <div class="mh"><div class="mt"><h3>Adjust Pay — {{ $editing->employee->name }}</h3><div class="ms">Statutory amounts are worked out again after you save</div></div><button type="button" class="ibtn" wire:click="closeModals"><x-ic name="x" /></button></div>
            <div class="mb">
                <div class="row2">
                    <div class="fld"><label>Allowance (RM)</label><input wire:model="eAllowance" inputmode="decimal">@error('eAllowance')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label>Bonus (RM)</label><input wire:model="eBonus" inputmode="decimal">@error('eBonus')<div class="ferr">{{ $message }}</div>@enderror</div>
                </div>
                <div class="row2">
                    <div class="fld"><label>Other Deduction (RM)</label><input wire:model="eOther" inputmode="decimal">@error('eOther')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label>PCB (Blank = Estimate)</label><input wire:model="ePcb" inputmode="decimal" placeholder="Estimate: {{ $rm($editing->pcb_sen) }}">@error('ePcb')<div class="ferr">{{ $message }}</div>@enderror</div>
                </div>
                <div class="fld"><label>Reason (Required, Saved In The Audit History)</label><input wire:model="eNote" maxlength="200" placeholder="Transport allowance">@error('eNote')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Cancel</button><button class="btn pri">Save</button></div>
        </form></div>
    @endif

    @if ($backOpen)
        <div class="ov" wire:key="back"><form class="mdl" wire:submit="saveBack">
            <div class="mh"><div class="mt"><h3>Send Back To HR</h3><div class="ms">{{ $run->label() }}</div></div><button type="button" class="ibtn" wire:click="closeModals"><x-ic name="x" /></button></div>
            <div class="mb"><div class="fld"><label>What Should HR Change</label><textarea wire:model="backNote" rows="2"></textarea>@error('backNote')<div class="ferr">{{ $message }}</div>@enderror</div></div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Cancel</button><button class="btn pri">Send Back</button></div>
        </form></div>
    @endif

    @if ($paidOpen)
        <div class="ov" wire:key="paid"><form class="mdl" wire:submit="savePaid">
            <div class="mh"><div class="mt"><h3>Mark As Paid</h3><div class="ms">{{ $run->label() }} · RM{{ $rm($tot['net']) }} · the run is locked and staff can open their payslips</div></div><button type="button" class="ibtn" wire:click="closeModals"><x-ic name="x" /></button></div>
            <div class="mb"><div class="fld"><label>Note (Optional, For Example The Bank Batch Reference)</label><input wire:model="paidNote" maxlength="100"></div></div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Cancel</button><button class="btn pri">Mark As Paid</button></div>
        </form></div>
    @endif
</div>
