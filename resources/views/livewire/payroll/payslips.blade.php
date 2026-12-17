<div>
    <div class="top"><div><h1>My Payslips</h1><p class="sub">Your payslip appears here after the month's pay run is paid. Keep it private: it shows your pay.</p></div></div>
    <div class="card"><div class="tw"><table>
        <thead><tr><th>Month</th><th>Gross (RM)</th><th>Deductions (RM)</th><th>Net Pay (RM)</th><th></th></tr></thead>
        <tbody>
        @forelse ($lines as $l)
            <tr wire:key="p{{ $l->id }}">
                <td data-sort="{{ $l->run->month }}"><b>{{ $l->run->label() }}</b></td>
                <td>{{ \App\Support\Payroll::rm($l->gross_sen) }}</td><td>{{ \App\Support\Payroll::rm($l->deductionsSen()) }}</td><td><b>{{ \App\Support\Payroll::rm($l->net_sen) }}</b></td>
                <td><div class="acts"><a class="ibtn" href="{{ route('payslip', $l) }}" target="_blank" data-tip="Open Payslip (PDF)"><x-ic name="file" :size="15" /></a></div></td>
            </tr>
        @empty
            <tr><td colspan="5" class="empty">No payslips yet</td></tr>
        @endforelse
        </tbody>
    </table></div></div>
</div>
