<?php

namespace App\Support;

use App\Models\PayLine;

/** The payslip PDF (A4) and the exports for a pay run. */
class Payslip
{
    /** 1234.50 → "One Thousand Two Hundred Thirty-Four Ringgit And Fifty Sen Only". */
    public static function words(int $sen): string
    {
        $rm = intdiv(abs($sen), 100);
        $c = abs($sen) % 100;
        $out = ($rm === 0 ? 'Zero' : self::num($rm)).' Ringgit';
        if ($c) {
            $out .= ' And '.self::num($c).' Sen';
        }

        return ($sen < 0 ? 'Minus ' : '').$out.' Only';
    }

    private static function num(int $n): string
    {
        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
        if ($n < 20) {
            return $ones[$n];
        }
        if ($n < 100) {
            return $tens[intdiv($n, 10)].($n % 10 ? '-'.$ones[$n % 10] : '');
        }
        if ($n < 1000) {
            return $ones[intdiv($n, 100)].' Hundred'.($n % 100 ? ' '.self::num($n % 100) : '');
        }
        if ($n < 1000000) {
            return self::num(intdiv($n, 1000)).' Thousand'.($n % 1000 ? ' '.self::num($n % 1000) : '');
        }

        return self::num(intdiv($n, 1000000)).' Million'.($n % 1000000 ? ' '.self::num($n % 1000000) : '');
    }

    private static function mask(?string $v): string
    {
        $v = (string) $v;

        return $v === '' ? '—' : str_repeat('•', max(0, strlen($v) - 4)).substr($v, -4);
    }

    public static function pdf(PayLine $l): string
    {
        $e = $l->employee()->with('department', 'details')->first();
        $run = $l->run;
        $rm = fn (int $s) => Payroll::rm($s);
        $navy = [27, 42, 107];
        $grey = [110, 118, 140];
        $p = new SimplePdf;

        $p->box(0, 0, SimplePdf::W, 84, $navy);
        $p->text(40, 38, 'LN Worldwide Resources', 17, true, 'left', [255, 255, 255]);
        $p->text(40, 58, 'Payslip', 11, false, 'left', [200, 210, 255]);
        $p->text(555, 38, $run->label(), 15, true, 'right', [255, 255, 255]);
        $p->text(555, 58, 'Pay period '.$run->start()->format('j M y').' - '.$run->start()->endOfMonth()->format('j M y'), 9.5, false, 'right', [200, 210, 255]);

        $y = 112;
        $info = [['Employee', $e->name], ['Employee ID', $e->code], ['Department', $e->department->name], ['Position', $e->level->value], ['Date Joined', $e->joined_on?->format('j M y') ?? '—']];
        $info2 = [[$e->idLabel(), self::mask($e->id_number)], ['EPF No.', self::mask($e->details?->epf_no)], ['Tax No.', self::mask($e->details?->tax_no)], ['Bank', ($e->details?->bank ?: '—')], ['Account No.', self::mask($e->details?->bank_account)]];
        foreach ($info as $i => [$k, $v]) {
            $p->text(40, $y + $i * 16, $k, 9, false, 'left', $grey)->text(125, $y + $i * 16, $v, 9.5, true);
        }
        foreach ($info2 as $i => [$k, $v]) {
            $p->text(310, $y + $i * 16, $k, 9, false, 'left', $grey)->text(392, $y + $i * 16, $v, 9.5, true);
        }

        $y = 212;
        $p->box(40, $y, 250, 20, [236, 240, 252])->text(48, $y + 14, 'Earnings', 10, true)->text(282, $y + 14, 'RM', 9, true, 'right');
        $p->box(305, $y, 250, 20, [236, 240, 252])->text(313, $y + 14, 'Deductions', 10, true)->text(547, $y + 14, 'RM', 9, true, 'right');

        $earn = [['Basic salary'.($l->paid_days < $l->month_days ? " ({$l->paid_days}/{$l->month_days} days)" : ''), $l->basic_sen]];
        if ($l->allowance_sen) {
            $earn[] = ['Allowance', $l->allowance_sen];
        }
        if ($l->bonus_sen) {
            $earn[] = ['Bonus', $l->bonus_sen];
        }
        $cut = [];
        if ($l->unpaid_sen) {
            $cut[] = ['Unpaid leave ('.rtrim(rtrim(number_format($l->unpaid_days, 1), '0'), '.').($l->unpaid_days == 1.0 ? ' day' : ' days').')', $l->unpaid_sen];
        }
        if ($l->absent_sen) {
            $cut[] = ['Absent ('.$l->absent_days.($l->absent_days == 1 ? ' day' : ' days').')', $l->absent_sen];
        }
        if ($l->short_sen) {
            $cut[] = ['Short hours ('.Attendance::hm($l->short_minutes).')', $l->short_sen];
        }
        $ded = [['EPF (employee)', $l->epf_ee_sen], ['SOCSO (employee)', $l->socso_ee_sen], ['EIS (employee)', $l->eis_ee_sen], ['PCB (monthly tax)', $l->pcb_sen]];
        if ($l->other_deduction_sen) {
            $ded[] = ['Other deduction', $l->other_deduction_sen];
        }
        // pay reductions are shown under earnings as negatives so that gross adds up
        foreach ($cut as [$k, $v]) {
            $earn[] = [$k, -$v];
        }
        $rows = max(count($earn), count($ded));
        for ($i = 0; $i < $rows; $i++) {
            $ry = $y + 38 + $i * 17;
            if (isset($earn[$i])) {
                $p->text(48, $ry, $earn[$i][0], 9.5)->text(282, $ry, ($earn[$i][1] < 0 ? '-' : '').$rm(abs($earn[$i][1])), 9.5, false, 'right');
            }
            if (isset($ded[$i])) {
                $p->text(313, $ry, $ded[$i][0], 9.5)->text(547, $ry, $rm($ded[$i][1]), 9.5, false, 'right');
            }
        }
        $ty = $y + 38 + $rows * 17 + 6;
        $p->line(40, $ty - 12, 290, $ty - 12)->line(305, $ty - 12, 555, $ty - 12);
        $p->text(48, $ty, 'Gross pay', 10, true)->text(282, $ty, $rm($l->gross_sen), 10, true, 'right');
        $p->text(313, $ty, 'Total deductions', 10, true)->text(547, $ty, $rm($l->deductionsSen()), 10, true, 'right');

        $ny = $ty + 28;
        $p->box(40, $ny, 515, 50, [240, 246, 255], [190, 205, 245]);
        $p->text(54, $ny + 22, 'NET PAY', 10, true, 'left', $grey)->text(541, $ny + 24, 'RM '.$rm($l->net_sen), 18, true, 'right', $navy);
        $p->text(54, $ny + 40, self::words($l->net_sen), 9, false, 'left', $grey);

        $ey = $ny + 84;
        $p->text(40, $ey, 'Employer contributions (not deducted from your pay)', 10, true);
        foreach ([['EPF (employer)', $l->epf_er_sen], ['SOCSO (employer)', $l->socso_er_sen], ['EIS (employer)', $l->eis_er_sen]] as $i => [$k, $v]) {
            $p->text(48, $ey + 20 + $i * 16, $k, 9.5)->text(282, $ey + 20 + $i * 16, $rm($v), 9.5, false, 'right');
        }
        $y2 = Payroll::ytd($l);
        $p->text(305, $ey, 'Year to date', 10, true);
        foreach ([['Gross pay', $y2['gross']], ['EPF (employee)', $y2['epf']], ['SOCSO + EIS (employee)', $y2['socso'] + $y2['eis']], ['PCB (monthly tax)', $y2['pcb']], ['Net pay', $y2['net']]] as $i => [$k, $v]) {
            $p->text(313, $ey + 20 + $i * 16, $k, 9.5)->text(547, $ey + 20 + $i * 16, $rm($v), 9.5, false, 'right');
        }
        $p->line(40, 790, 555, 790)->text(40, 806, 'This is a computer-generated payslip. Keep it private: it shows your pay.', 8.5, false, 'left', $grey);

        return $p->output();
    }

    // ---- exports (HR) ----

    /** @return array{csv: string, left_out: list<string>} bank transfer file; people without bank details are left out and named. */
    public static function bankFile(\App\Models\PayRun $run): array
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['Bank', 'Account Number', 'Account Name', 'Amount (RM)', 'Reference']);
        $left = [];
        foreach ($run->lines()->with('employee.details')->get()->sortBy(fn ($l) => $l->employee->code) as $l) {
            $d = $l->employee->details;
            if (Payroll::missing($l->employee)['bank'] || $l->net_sen <= 0) {
                $left[] = $l->employee->name;

                continue;
            }
            fputcsv($out, [$d->bank, $d->bank_account, $l->employee->name, number_format($l->net_sen / 100, 2, '.', ''), 'Salary '.$run->label()]);
        }
        rewind($out);

        return ['csv' => stream_get_contents($out), 'left_out' => $left];
    }

    public static function statutoryFile(\App\Models\PayRun $run): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['ID', 'Name', 'Gross (RM)', 'EPF Employee', 'EPF Employer', 'SOCSO Employee', 'SOCSO Employer', 'EIS Employee', 'EIS Employer', 'PCB']);
        foreach ($run->lines()->with('employee')->get()->sortBy(fn ($l) => $l->employee->code) as $l) {
            fputcsv($out, array_merge([$l->employee->code, $l->employee->name], array_map(fn ($s) => number_format($s / 100, 2, '.', ''), [$l->gross_sen, $l->epf_ee_sen, $l->epf_er_sen, $l->socso_ee_sen, $l->socso_er_sen, $l->eis_ee_sen, $l->eis_er_sen, $l->pcb_sen])));
        }
        rewind($out);

        return stream_get_contents($out);
    }
}
