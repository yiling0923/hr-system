@if ($slip)
    @php $l = $slip['line']; $d = $slip['d']; $run = $l->run; $f = fn ($s) => number_format($s / 100, 2); $n = max(count($d['earn']), count($d['ded']), 1); @endphp
    <div class="ov" wire:key="slip"><div class="mdl wide">
        <div class="mh"><div class="mt"><h3>Payslip</h3><div class="ms">{{ $l->employee->name }} · {{ $run->label() }}@if (! $run->isPaid()) · {{ $run->status }} (not released)@endif</div></div><button type="button" class="ibtn" wire:click="closeSlip"><x-ic name="x" /></button></div>
        <div class="mb"><div class="slip">
            <div class="lh"><div><b class="co">{{ \App\Support\Company::name() }}</b><div class="mut">Private &amp; Confidential</div></div><div class="ti"><h2>PAYSLIP</h2><div class="mut">{{ $run->start()->format("M 'y") }}</div></div></div>
            <div class="pp"><span>Pay period:<b>{{ $d['from'] }} to {{ $d['to'] }}</b></span><span>Payment date:<b>{{ $d['pay'] }}</b></span><span>Currency:<b>MYR</b></span></div>
            <table class="emp">
                @foreach (array_chunk($d['info'], 2) as $pair)
                    <tr><td class="k">{{ $pair[0][0] }}</td><td class="v">{{ $pair[0][1] }}</td><td class="k">{{ $pair[1][0] ?? '' }}</td><td class="v">{{ $pair[1][1] ?? '' }}</td></tr>
                @endforeach
            </table>
            <table class="amt"><thead><tr><th>Earnings</th><th class="r">Amount (RM)</th><th class="sp">Deductions</th><th class="r">Amount (RM)</th></tr></thead><tbody>
                @for ($i = 0; $i < $n; $i++)
                    @php $a = $d['earn'][$i] ?? null; $b = $d['ded'][$i] ?? null; @endphp
                    <tr><td>{!! $a ? e($a[0]) : '&nbsp;' !!}</td><td class="r">{{ $a ? ($a[1] < 0 ? '-'.$f(-$a[1]) : $f($a[1])) : '' }}</td><td class="sp">{!! $b ? e($b[0]) : ($i === 0 && ! $d['ded'] ? 'No deductions' : '&nbsp;') !!}</td><td class="r">{{ $b ? $f($b[1]) : '' }}</td></tr>
                @endfor
                <tr class="tot"><td>Gross pay</td><td class="r">{{ $f($l->gross_sen) }}</td><td class="sp">Total deductions</td><td class="r">{{ $f($l->deductionsSen()) }}</td></tr>
            </tbody></table>
            <div class="net"><span>NET PAY</span><span>RM {{ $f($l->net_sen) }}</span></div><div class="words">{{ \App\Support\Payslip::words($l->net_sen) }}</div>
            @if ($d['er'])<div class="er"><b>Employer contributions</b> (not deducted from your pay): {{ collect($d['er'])->map(fn ($x) => $x[0].' '.$f($x[1]))->join(' · ') }}</div>@endif
            <table class="ytd"><caption>Year to date ({{ substr($run->month, 0, 4) }}, {{ $d['months'] }} month{{ $d['months'] === 1 ? '' : 's' }})</caption><tr><th>Gross pay</th><th>EPF employee</th><th>SOCSO + EIS</th><th>PCB</th><th>Net pay</th></tr><tr><td>{{ $f($d['ytd']['gross']) }}</td><td>{{ $f($d['ytd']['epf']) }}</td><td>{{ $f($d['ytd']['socso'] + $d['ytd']['eis']) }}</td><td>{{ $f($d['ytd']['pcb']) }}</td><td>{{ $f($d['ytd']['net']) }}</td></tr></table>
            @if ($l->adjust_note)<div class="er">Note: {{ $l->adjust_note }}</div>@endif
            <div class="ft">This is a computer-generated payslip and does not require a signature. Payslip no. {{ $d['no'] }}.</div>
        </div></div>
        <div class="mf"><button type="button" class="btn" wire:click="closeSlip">Close</button><a class="btn pri" href="{{ route('payslip', [$l, 'dl' => 1]) }}"><x-ic name="download" :size="15" />Download PDF</a></div>
    </div></div>
@endif
