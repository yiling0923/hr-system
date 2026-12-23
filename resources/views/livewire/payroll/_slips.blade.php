<div class="card"><div class="tw"><table class="cmp psl">
    <thead><tr><th>Month</th><th>Gross Pay</th><th>Deductions</th><th>Net Pay</th><th>Paid On</th><th></th></tr></thead>
    <tbody>
    @forelse ($lines as $l)
        <tr wire:key="p{{ $l->id }}">
            <td data-sort="{{ $l->run->month }}"><b>{{ $l->run->start()->format("M 'y") }}</b></td>
            <td>{{ \App\Support\Payroll::rm($l->gross_sen) }}</td><td>{{ \App\Support\Payroll::rm($l->deductionsSen()) }}</td><td><b>{{ \App\Support\Payroll::rm($l->net_sen) }}</b></td>
            <td data-sort="{{ $l->run->paid_at?->format('Y-m-d') }}">{{ $l->run->paid_at?->format('j M y') ?? '—' }}</td>
            <td><div class="acts">
                <button type="button" class="ibtn" wire:click="viewSlip({{ $l->id }})" data-tip="View Payslip"><x-ic name="eye" :size="15" /></button>
                <a class="ibtn" href="{{ route('payslip', [$l, 'dl' => 1]) }}" data-tip="Download Payslip"><x-ic name="download" :size="15" /></a>
            </div></td>
        </tr>
    @empty
        <tr><td colspan="6" class="empty">No payslips yet. They appear here once a pay run is paid.</td></tr>
    @endforelse
    </tbody>
</table></div><div class="small muted" style="margin-top:10px">Amounts in RM. Only you, HR, the GM and the CEO can see your payslip.</div></div>
