<?php

namespace App\Support;

use App\Models\PayLine;
use App\Models\PayRun;

/** The payslip PDF (A4) and the exports for a pay run. */
class Payslip
{
    /** 1234.50 → "Ringgit Malaysia One Thousand Two Hundred and Thirty Four and Sen Fifty Only". */
    public static function words(int $sen): string
    {
        $rm = intdiv(abs($sen), 100);
        $c = abs($sen) % 100;

        return ($sen < 0 ? 'Minus ' : '').'Ringgit Malaysia '.self::num($rm).($c ? ' and Sen '.self::num($c) : '').' Only';
    }

    private static function num(int $n): string
    {
        if ($n === 0) {
            return 'Zero';
        }
        $out = [];
        foreach ([[1000000, 'Million'], [1000, 'Thousand']] as [$v, $name]) {
            if ($n >= $v) {
                $out[] = self::hundreds(intdiv($n, $v)).' '.$name;
                $n %= $v;
            }
        }
        if ($n > 0) {
            $out[] = self::hundreds($n);
        }

        return implode(' ', $out);
    }

    private static function below100(int $n): string
    {
        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

        return $n < 20 ? $ones[$n] : $tens[intdiv($n, 10)].($n % 10 ? ' '.$ones[$n % 10] : '');
    }

    private static function hundreds(int $n): string
    {
        return $n >= 100 ? self::below100(intdiv($n, 100)).' Hundred'.($n % 100 ? ' and '.self::below100($n % 100) : '') : self::below100($n);
    }

    private static function mask(?string $v): string
    {
        $v = (string) $v;

        return $v === '' ? '-' : str_repeat('•', max(0, strlen($v) - 4)).substr($v, -4);
    }

    private static function money(int $sen): string
    {
        return number_format($sen / 100, 2);
    }

    /** Everything a payslip shows, shared by the PDF and the preview on screen. */
    public static function data(PayLine $l): array
    {
        $e = $l->employee()->with('department', 'details')->first();
        $run = $l->run;
        $d = $e->details;
        $earn = [[$l->intern ? 'Intern allowance' : 'Basic salary', $l->basic_sen]];
        $cut = $l->unpaid_sen + $l->absent_sen + $l->short_sen;
        if ($cut) {
            $days = round((float) $l->unpaid_days + $l->absent_days + ($l->short_minutes ? $l->short_minutes / (int) config('hr.attendance.required_minutes') : 0), 2);
            $earn[] = ['Less: unpaid leave / absent ('.rtrim(rtrim(number_format($days, 2), '0'), '.').' day'.($days == 1.0 ? '' : 's').')', -$cut];
        }
        if ($l->allowance_sen) {
            $earn[] = ['Allowances', $l->allowance_sen];
        }
        if ($l->bonus_sen) {
            $earn[] = ['Bonus', $l->bonus_sen];
        }
        $ded = [];
        if ($l->epf_ee_sen) {
            $ded[] = ['EPF employee ('.rtrim(rtrim(number_format(self::epfRate($l), 2), '0'), '.').'%)', $l->epf_ee_sen];
        }
        if ($l->socso_ee_sen) {
            $ded[] = ['SOCSO employee', $l->socso_ee_sen];
        }
        if ($l->eis_ee_sen) {
            $ded[] = ['EIS employee', $l->eis_ee_sen];
        }
        if ($l->pcb_sen) {
            $ded[] = ['PCB (monthly tax)'.($l->pcb_overridden ? '' : ' - estimate'), $l->pcb_sen];
        }
        if ($l->other_deduction_sen) {
            $ded[] = [$l->other_desc ?: 'Other deduction', $l->other_deduction_sen];
        }
        $er = array_values(array_filter([['EPF employer', $l->epf_er_sen], ['SOCSO employer', $l->socso_er_sen], ['EIS employer', $l->eis_er_sen], ['HRD levy', $l->hrd_er_sen]], fn ($x) => $x[1]));
        $employment = $l->intern ? 'Intern' : (in_array($e->status->value, ['Probation', 'Promotion probation'], true) ? 'Probation' : 'Confirmed');
        $no = 'PS-'.str_replace('-', '', $run->month).'-'.$e->code;
        $info = [
            ['Name', $e->name], ['Employee ID', $e->code], [$e->idLabel(), $e->id_number ?: '-'], ['Department', $e->department->name], ['Position', $e->level->value], ['Employment', $employment],
            ['EPF no.', $d?->epf_no ?: '-'], ['SOCSO no.', '-'], ['Income tax no.', $d?->tax_no ?: '-'],
            ['Bank', $d?->bank ? $d->bank.($d->bank_account ? ' '.self::mask($d->bank_account) : '') : '-'],
            ['Days paid', "{$l->paid_days} of {$l->month_days} calendar days"], ['Payslip no.', $no],
        ];

        return [
            'earn' => $earn, 'ded' => $ded, 'er' => $er, 'info' => $info, 'no' => $no, 'ytd' => Payroll::ytd($l), 'months' => Payroll::ytdMonths($l),
            'from' => $run->start()->format('d M Y'), 'to' => $run->start()->endOfMonth()->format('d M Y'),
            'pay' => $run->paid_at ? $run->paid_at->format('d M Y') : 'Not paid yet',
        ];
    }

    private static function epfRate(PayLine $l): float
    {
        return $l->gross_sen > 0 ? round($l->epf_ee_sen / $l->gross_sen * 100, 2) : 0;
    }

    public static function pdf(PayLine $l): string
    {
        $x = self::data($l);
        $run = $l->run;
        $rm = fn (int $s) => self::money($s);
        $dk = [27, 37, 64];
        $grey = [107, 122, 153];
        $mid = [68, 80, 107];
        $ln = [200, 209, 227];
        $p = new SimplePdf;
        $M = 42;
        $R = 553;

        $y = 48;
        $p->text($M, $y, Company::name(), 17, true, 'left', $dk)->text($R, $y, 'PAYSLIP', 20, true, 'right', $dk);
        $y += 14;
        $p->text($M, $y, 'Private & Confidential', 9, false, 'left', $grey)->text($R, $y, $run->start()->format("M 'y"), 10, false, 'right', $grey);
        $y += 10;
        $p->line($M, $y, $R, $y, 1.6, $dk);
        $y += 16;
        $p->text($M, $y, 'Pay period:', 9.5, false, 'left', $grey)->text($M + 55, $y, $x['from'].' to '.$x['to'], 9.5, true, 'left', $dk)
            ->text($M + 250, $y, 'Payment date:', 9.5, false, 'left', $grey)->text($M + 318, $y, $x['pay'], 9.5, true, 'left', $dk)->text($R, $y, 'Currency: MYR', 9.5, true, 'right', $dk);
        $y += 9;
        $p->line($M, $y, $R, $y, 0.6, $ln);
        $y += 18;
        for ($i = 0; $i < count($x['info']); $i += 2) {
            foreach ([0, 1] as $k) {
                if (! isset($x['info'][$i + $k])) {
                    continue;
                }
                [$a, $b] = $x['info'][$i + $k];
                $p->text($M + $k * 260, $y, $a, 9, false, 'left', $grey)->text($M + $k * 260 + 78, $y, (string) $b, 9.5, true, 'left', $dk);
            }
            $y += 16;
        }
        $y += 6;

        $cw = ($R - $M) / 2;
        $x2 = $M + $cw;
        $n = max(count($x['earn']), count($x['ded']), 1);
        $rowH = 19;
        $bodyH = $n * $rowH + $rowH;
        $p->box($M, $y, $R - $M, 22, [238, 242, 248], $ln);
        $p->text($M + 10, $y + 15, 'EARNINGS', 8.5, true, 'left', $mid)->text($x2 - 10, $y + 15, 'AMOUNT (RM)', 8.5, true, 'right', $mid)
            ->text($x2 + 10, $y + 15, 'DEDUCTIONS', 8.5, true, 'left', $mid)->text($R - 10, $y + 15, 'AMOUNT (RM)', 8.5, true, 'right', $mid);
        $top = $y;
        $y += 22;
        $p->box($M, $y, $R - $M, $bodyH + 4, [255, 255, 255], $ln);
        $p->line($x2, $top, $x2, $y + $bodyH + 4, 0.6, $ln);
        for ($i = 0; $i < $n; $i++) {
            $ty = $y + 14 + $i * $rowH;
            if (isset($x['earn'][$i])) {
                [$a, $b] = $x['earn'][$i];
                $p->text($M + 10, $ty, $a, 9.5, false, 'left', $dk)->text($x2 - 10, $ty, ($b < 0 ? '-' : '').$rm(abs($b)), 9.5, false, 'right', $dk);
            }
            if (isset($x['ded'][$i])) {
                [$a, $b] = $x['ded'][$i];
                $p->text($x2 + 10, $ty, $a, 9.5, false, 'left', $dk)->text($R - 10, $ty, $rm($b), 9.5, false, 'right', $dk);
            } elseif ($i === 0 && ! $x['ded']) {
                $p->text($x2 + 10, $ty, 'No deductions', 9.5, false, 'left', $grey);
            }
        }
        $ty = $y + 14 + $n * $rowH + 4;
        $p->line($M, $ty - 14, $R, $ty - 14, 0.6, $ln);
        $p->box($M + 0.5, $ty - 13.5, $R - $M - 1, $rowH + 3.5, [247, 249, 252]);
        $p->text($M + 10, $ty, 'Gross pay', 9.5, true, 'left', $dk)->text($x2 - 10, $ty, $rm($l->gross_sen), 9.5, true, 'right', $dk)
            ->text($x2 + 10, $ty, 'Total deductions', 9.5, true, 'left', $dk)->text($R - 10, $ty, $rm($l->deductionsSen()), 9.5, true, 'right', $dk);
        $y += $bodyH + 4 + 22;

        $p->box($M, $y, $R - $M, 34, [255, 255, 255], $dk)->line($M, $y, $R, $y, 1.6, $dk)->line($M, $y + 34, $R, $y + 34, 1.6, $dk);
        $p->text($M + 14, $y + 21, 'NET PAY', 12, true, 'left', $dk)->text($R - 14, $y + 21, 'RM '.$rm($l->net_sen), 13, true, 'right', $dk);
        $y += 48;
        $p->text($M, $y, self::words($l->net_sen), 9, false, 'left', $mid);
        $y += 22;
        if ($x['er']) {
            $p->text($M, $y, 'Employer contributions (not deducted from your pay):', 9, true, 'left', $dk);
            $y += 13;
            $p->text($M, $y, implode('   |   ', array_map(fn ($e) => $e[0].' '.$rm($e[1]), $x['er'])), 9, false, 'left', $mid);
            $y += 24;
        }
        $t = $x['ytd'];
        $p->text($M, $y, sprintf('YEAR TO DATE  (%s, %d month%s)', substr($run->month, 0, 4), $x['months'], $x['months'] === 1 ? '' : 's'), 8.5, true, 'left', $mid);
        $y += 8;
        $cols = [['Gross pay', $t['gross']], ['EPF employee', $t['epf']], ['SOCSO + EIS', $t['socso'] + $t['eis']], ['PCB', $t['pcb']], ['Net pay', $t['net']]];
        $yw = ($R - $M) / 5;
        $p->box($M, $y, $R - $M, 17, [247, 249, 252], [213, 220, 234])->box($M, $y + 17, $R - $M, 17, [255, 255, 255], [213, 220, 234]);
        foreach ($cols as $i => [$a, $b]) {
            if ($i) {
                $p->line($M + $i * $yw, $y, $M + $i * $yw, $y + 34, 0.6, [213, 220, 234]);
            }
            $p->text($M + ($i + 1) * $yw - 8, $y + 12, $a, 8.5, true, 'right', $mid)->text($M + ($i + 1) * $yw - 8, $y + 29, $rm($b), 9, false, 'right', $dk);
        }
        $y += 52;
        if ($l->adjust_note) {
            $p->text($M, $y, 'Note: '.$l->adjust_note, 9, false, 'left', $mid);
        }
        $p->line($M, 790, $R, 790, 0.6, [213, 220, 234]);
        $p->text(SimplePdf::W / 2, 806, 'This is a computer-generated payslip and does not require a signature.', 8.5, false, 'center', $grey);
        $p->text(SimplePdf::W / 2, 818, 'Payslip no. '.$x['no'].'  |  Generated '.now()->format('d M Y'), 8.5, false, 'center', $grey);

        return $p->output();
    }

    // ---- exports (HR) ----

    /** @return array{csv: string, left_out: list<string>} bank transfer file; people without bank details are left out and named. */
    public static function bankFile(PayRun $run): array
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['ID', 'Name', 'Bank', 'Account no.', 'Net pay (RM)']);
        $left = [];
        foreach ($run->lines()->with('employee.details')->get()->sortBy(fn ($l) => $l->employee->code) as $l) {
            $d = $l->employee->details;
            if (Payroll::missing($l->employee)['bank'] || $l->net_sen <= 0) {
                $left[] = $l->employee->name;

                continue;
            }
            fputcsv($out, [$l->employee->code, $d->bank_account_name ?: $l->employee->name, $d->bank, $d->bank_account, number_format($l->net_sen / 100, 2, '.', '')]);
        }
        rewind($out);

        return ['csv' => stream_get_contents($out), 'left_out' => $left];
    }

    public static function statutoryFile(PayRun $run): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['ID', 'Name', 'EPF no.', 'SOCSO no.', 'Tax no.', 'Gross', 'EPF employee', 'EPF employer', 'SOCSO employee', 'SOCSO employer', 'EIS employee', 'EIS employer', 'PCB', 'HRD levy']);
        foreach ($run->lines()->with('employee.details')->get()->sortBy(fn ($l) => $l->employee->code) as $l) {
            $d = $l->employee->details;
            fputcsv($out, array_merge([$l->employee->code, $l->employee->name, $d?->epf_no, '', $d?->tax_no],
                array_map(fn ($s) => number_format($s / 100, 2, '.', ''), [$l->gross_sen, $l->epf_ee_sen, $l->epf_er_sen, $l->socso_ee_sen, $l->socso_er_sen, $l->eis_ee_sen, $l->eis_er_sen, $l->pcb_sen, $l->hrd_er_sen])));
        }
        rewind($out);

        return stream_get_contents($out);
    }
}
