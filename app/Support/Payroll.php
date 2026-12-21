<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\PayLine;
use App\Models\PayRun;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Monthly pay run (docs/FLOW.md section 8). One day of pay = salary ÷ the day divisor setting (26); joiners and leavers are paid by calendar days.
 * All rates are demo values kept in settings: an accountant must check them against the official EPF, PERKESO and LHDN tables.
 */
class Payroll
{
    public const RATE_KEYS = ['epf_ee_bp', 'epf_er_bp', 'epf_er_high_bp', 'epf_high_above_sen', 'epf_ee_60_bp', 'epf_er_60_bp', 'socso_ee_bp', 'socso_er_bp', 'socso_er_60_bp', 'eis_ee_bp', 'eis_er_bp', 'wage_ceiling_sen', 'intern_epf', 'intern_socso', 'intern_eis', 'hrd_bp', 'day_divisor', 'relief_self_sen', 'relief_spouse_sen', 'relief_child_sen', 'relief_epf_sen', 'relief_socso_sen'];

    /** Keys that are plain whole numbers (not percentages, not money, not Yes/No). */
    private const COUNT_KEYS = ['day_divisor'];

    private const FLAG_KEYS = ['intern_epf', 'intern_socso', 'intern_eis'];

    /** One day of pay = monthly pay / this (default 26). */
    public static function divisor(): int
    {
        return max(1, Setting::int('day_divisor'));
    }

    private static function fail(string $field, string $msg): never
    {
        throw ValidationException::withMessages([$field => $msg]);
    }

    // ---- statutory calculations (whole sen) ----

    /** EPF is rounded up to the next whole ringgit. */
    private static function ceilRm(int $gross, int $bp): int
    {
        return intdiv($gross * $bp + 999999, 1000000) * 100;
    }

    public static function age(Employee $e, CarbonImmutable $first): ?int
    {
        return $e->date_of_birth ? $e->date_of_birth->diffInYears($first->endOfMonth()) : null;
    }

    /** @return array{epf_ee: int, epf_er: int, socso_ee: int, socso_er: int, eis_ee: int, eis_er: int} */
    public static function statutory(int $gross, ?int $age, bool $intern): array
    {
        $s = fn (string $k) => Setting::int($k);
        $old = $age !== null && $age >= 60;
        if ($gross <= 0) {
            return ['epf_ee' => 0, 'epf_er' => 0, 'socso_ee' => 0, 'socso_er' => 0, 'eis_ee' => 0, 'eis_er' => 0, 'hrd_er' => 0];
        }
        $useEpf = ! ($intern && $s('intern_epf') === 0);
        $useSoc = ! ($intern && $s('intern_socso') === 0);
        $epfEe = $useEpf ? self::ceilRm($gross, $s($old ? 'epf_ee_60_bp' : 'epf_ee_bp')) : 0;
        $epfErBp = $old ? $s('epf_er_60_bp') : ($gross > $s('epf_high_above_sen') ? $s('epf_er_high_bp') : $s('epf_er_bp'));
        $epfEr = $useEpf ? self::ceilRm($gross, $epfErBp) : 0;
        $base = min($gross, $s('wage_ceiling_sen'));
        $socsoEe = $old || ! $useSoc ? 0 : (int) round($base * $s('socso_ee_bp') / 10000);
        $socsoEr = $useSoc ? (int) round($base * $s($old ? 'socso_er_60_bp' : 'socso_er_bp') / 10000) : 0;
        $eis = ! $old && ! ($intern && $s('intern_eis') === 0);

        return [
            'epf_ee' => $epfEe, 'epf_er' => $epfEr, 'socso_ee' => $socsoEe, 'socso_er' => $socsoEr,
            'eis_ee' => $eis ? (int) round($base * $s('eis_ee_bp') / 10000) : 0, 'eis_er' => $eis ? (int) round($base * $s('eis_er_bp') / 10000) : 0,
            'hrd_er' => (int) round($gross * $s('hrd_bp') / 10000),
        ];
    }

    /**
     * A simplified monthly tax (PCB) estimate: yearly pay less the reliefs (self, EPF, SOCSO + EIS, spouse when married and not working, children),
     * taxed on the resident bands, rounded up to the next 5 sen. The relief amounts are settings. HR can overwrite the result.
     */
    public static function pcbEstimate(int $gross, int $epfEe, bool $spouseRelief = false, int $children = 0, int $socsoEis = 0): int
    {
        $relief = Setting::int('relief_self_sen') + min($epfEe * 12, Setting::int('relief_epf_sen')) + min($socsoEis * 12, Setting::int('relief_socso_sen'))
            + ($spouseRelief ? Setting::int('relief_spouse_sen') : 0) + $children * Setting::int('relief_child_sen');
        $chargeable = max(0.0, ($gross * 12 - $relief) / 100);
        $bands = [[5000, 0.0], [20000, 0.01], [35000, 0.03], [50000, 0.06], [70000, 0.11], [100000, 0.19], [400000, 0.25], [600000, 0.26], [2000000, 0.28], [PHP_INT_MAX, 0.30]];
        $tax = 0.0;
        $from = 0;
        foreach ($bands as [$to, $rate]) {
            if ($chargeable > $from) {
                $tax += (min($chargeable, $to) - $from) * $rate;
            }
            $from = $to;
        }
        if ($chargeable <= 35000) {
            $tax = max(0, $tax - 400);
        }

        return (int) (ceil($tax / 12 / 0.05 - 1e-9) * 5);
    }

    // ---- what is missing for a person ----

    /** @return array{bank: bool, statutory: bool} true = missing */
    public static function missing(Employee $e): array
    {
        $d = $e->details;

        return [
            'bank' => ! $d || ! $d->bank || ! $d->bank_account,
            'statutory' => ! $d || (! $d->epf_no && ! $d->epf_pending) || (! $d->tax_no && ! $d->tax_pending),
        ];
    }

    // ---- building a line ----

    /** The people in a month's run: joined by the month end and not gone before it starts. */
    public static function people(CarbonImmutable $first): Collection
    {
        $last = $first->endOfMonth();

        return Employee::with('details')->whereNotNull('joined_on')->whereDate('joined_on', '<=', $last->format('Y-m-d'))->orderBy('code')->get()
            ->filter(fn (Employee $e) => ! ($e->last_working_day && $e->last_working_day->lt($first)) && ! ($e->status->value === 'Exited' && ! $e->last_working_day))->values();
    }

    private static function unpaidDays(Employee $e, CarbonImmutable $first, CarbonImmutable $last): float
    {
        $days = 0.0;
        foreach (LeaveRequest::where('employee_id', $e->id)->where('type', 'Unpaid')->where('status', 'Approved')
            ->whereDate('from_on', '<=', $last->format('Y-m-d'))->whereDate('to_on', '>=', $first->format('Y-m-d'))->get() as $l) {
            $from = CarbonImmutable::parse($l->from_on)->max($first);
            $to = CarbonImmutable::parse($l->to_on)->min($last);
            $days += $l->half && $l->from_on->eq($l->to_on) ? 0.5 : WorkCalendar::countDays($from, $to);
        }

        return $days;
    }

    /** Pay figures that come from the month itself (days, unpaid leave, absent days, short hours HR chose to deduct). */
    private static function fromTheMonth(Employee $e, CarbonImmutable $first): array
    {
        $last = $first->endOfMonth();
        $start = CarbonImmutable::parse($e->joined_on)->max($first);
        $end = $e->last_working_day ? CarbonImmutable::parse($e->last_working_day)->min($last) : $last;
        $monthDays = $first->daysInMonth;
        $paidDays = max(0, (int) $start->startOfDay()->diffInDays($end->startOfDay()) + 1);
        $salary = (int) $e->salary_sen;
        $daily = $salary / self::divisor();

        $absent = 0;
        $shortMin = 0;
        foreach (Attendance::month($e, $first)['rows'] as $row) {
            if ($row['date']->lt($start) || $row['date']->gt($end)) {
                continue;
            }
            if ($row['status'] === 'Absent') {
                $absent++;
            }
            if ($row['record'] && $row['record']->decision === 'deducted') {
                $shortMin += (int) $row['record']->deduct_minutes;
            }
        }
        $unpaid = self::unpaidDays($e, $start, $end);

        return [
            'salary_sen' => $salary, 'paid_days' => $paidDays, 'month_days' => $monthDays, 'basic_sen' => (int) round($salary * $paidDays / $monthDays),
            'unpaid_days' => $unpaid, 'unpaid_sen' => (int) round($unpaid * $daily),
            'absent_days' => $absent, 'absent_sen' => (int) round($absent * $daily),
            'short_minutes' => $shortMin, 'short_sen' => (int) round($shortMin / (int) config('hr.attendance.required_minutes') * $daily),
        ];
    }

    /** Add up gross, statutory and net for a line's attributes (the adjustments are already in it). */
    private static function totals(array $a, Employee $e, CarbonImmutable $first, ?int $pcbOverride): array
    {
        $a['gross_sen'] = max(0, $a['basic_sen'] - $a['unpaid_sen'] - $a['absent_sen'] - $a['short_sen'] + $a['allowance_sen'] + $a['bonus_sen']);
        $intern = $e->status->value === 'Intern';
        $st = self::statutory($a['gross_sen'], self::age($e, $first), $intern);
        $a += ['intern' => $intern, 'epf_ee_sen' => $st['epf_ee'], 'socso_ee_sen' => $st['socso_ee'], 'eis_ee_sen' => $st['eis_ee'], 'epf_er_sen' => $st['epf_er'], 'socso_er_sen' => $st['socso_er'], 'eis_er_sen' => $st['eis_er'], 'hrd_er_sen' => $st['hrd_er']];
        $d = $e->details;
        $a['pcb_overridden'] = $pcbOverride !== null;
        $a['pcb_sen'] = $pcbOverride ?? self::pcbEstimate($a['gross_sen'], $a['epf_ee_sen'], $d && $d->marital_status === 'Married' && ! $d->spouse_works, (int) ($d?->children ?? 0), $a['socso_ee_sen'] + $a['eis_ee_sen']);
        $a['net_sen'] = $a['gross_sen'] - $a['epf_ee_sen'] - $a['socso_ee_sen'] - $a['eis_ee_sen'] - $a['pcb_sen'] - $a['other_deduction_sen'];

        return $a;
    }

    // ---- the run ----

    private static function isHr(Employee $me): void
    {
        if (! $me->isHr()) {
            self::fail('run', 'Only HR prepares the pay run.');
        }
    }

    public static function prepare(Employee $hr, string $month): PayRun
    {
        self::isHr($hr);
        try {
            $first = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->startOfDay();
        } catch (\Throwable) {
            self::fail('month', 'Choose a month.');
        }
        if ($first->gt(today()->startOfMonth())) {
            self::fail('month', 'A pay run cannot be prepared for a future month.');
        }
        if (PayRun::where('month', $month)->exists()) {
            self::fail('month', 'A pay run for '.$first->format('F Y').' already exists.');
        }

        return DB::transaction(function () use ($hr, $first, $month) {
            $run = PayRun::create(['month' => $month, 'prepared_by' => $hr->id]);
            foreach (self::people($first) as $e) {
                $run->lines()->create(self::totals(self::fromTheMonth($e, $first) + ['allowance_sen' => 0, 'bonus_sen' => 0, 'other_deduction_sen' => 0], $e, $first, null) + ['employee_id' => $e->id]);
            }
            Audit::record('Pay Run Prepared', $first->format('F Y'), $run->lines()->count().' people', null, actor: $hr);
            $run->log('Pay run created', $hr);

            return $run->refresh();
        });
    }

    private static function editable(PayRun $run): void
    {
        if ($run->status !== 'Draft') {
            self::fail('run', 'This pay run is '.strtolower($run->status).' and cannot be changed.');
        }
    }

    /** Pull the month's leave, attendance and salary again (keeps the adjustments HR typed). */
    public static function refresh(Employee $hr, PayRun $run): void
    {
        self::isHr($hr);
        self::editable($run);
        $first = $run->start();
        DB::transaction(function () use ($run, $first) {
            foreach ($run->lines()->with('employee.details')->get() as $line) {
                $line->update(self::totals(self::fromTheMonth($line->employee, $first) + $line->only(['allowance_sen', 'bonus_sen', 'other_deduction_sen']), $line->employee, $first, $line->pcb_overridden ? $line->pcb_sen : null));
            }
            foreach (self::people($first) as $e) {   // someone who has since appeared (a late joiner record)
                if (! $run->lines()->where('employee_id', $e->id)->exists()) {
                    $run->lines()->create(self::totals(self::fromTheMonth($e, $first) + ['allowance_sen' => 0, 'bonus_sen' => 0, 'other_deduction_sen' => 0], $e, $first, null) + ['employee_id' => $e->id]);
                }
            }
        });
        Audit::record('Pay Run Refreshed', $first->format('F Y'), 'Leave, attendance and salary pulled again', null, actor: $hr);
        $run->log('Recalculated from latest data and settings', $hr);
    }

    /** HR adds an allowance, a bonus or another deduction, or overwrites the PCB estimate (blank = use the estimate). */
    public static function adjust(Employee $hr, PayLine $line, mixed $allowance, mixed $bonus, mixed $other, mixed $pcb, string $note, string $otherDesc = ''): void
    {
        self::isHr($hr);
        $run = $line->run()->first();
        self::editable($run);
        $money = fn ($v, $f, $zeroOk = true) => trim((string) $v) === '' ? 0 : (preg_match('/^\d{1,7}(\.\d{1,2})?$/', trim((string) $v)) ? (int) round((float) $v * 100) : self::fail($f, 'Enter an amount in numbers only, e.g. 150 (or leave blank).'));
        $a = $money($allowance, 'allowance');
        $b = $money($bonus, 'bonus');
        $o = $money($other, 'other');
        $override = trim((string) $pcb) === '' ? null : $money($pcb, 'pcb');
        $note = trim($note);
        $otherDesc = trim($otherDesc);
        if (mb_strlen($otherDesc) > 80) {
            self::fail('otherDesc', 'Keep the deduction description to 80 characters.');
        }
        if (mb_strlen($note) > 200) {
            self::fail('note', 'Keep the note to 200 characters.');
        }
        $old = $line->only(['allowance_sen', 'bonus_sen', 'other_deduction_sen', 'pcb_sen', 'net_sen']);
        $e = $line->employee()->with('details')->first();
        $line->update(self::totals([
            'salary_sen' => $line->salary_sen, 'paid_days' => $line->paid_days, 'month_days' => $line->month_days, 'basic_sen' => $line->basic_sen, 'unpaid_days' => $line->unpaid_days, 'unpaid_sen' => $line->unpaid_sen,
            'absent_days' => $line->absent_days, 'absent_sen' => $line->absent_sen, 'short_minutes' => $line->short_minutes, 'short_sen' => $line->short_sen,
            'allowance_sen' => $a, 'bonus_sen' => $b, 'other_deduction_sen' => $o,
        ], $e, $run->start(), $override) + ['adjust_note' => $note ?: null, 'other_desc' => $otherDesc ?: null]);
        $line->refresh();
        $ch = [];
        foreach ([['allowance_sen', 'allowances'], ['bonus_sen', 'bonus'], ['other_deduction_sen', 'other deduction'], ['pcb_sen', 'PCB']] as [$k, $lab]) {
            if ((int) $old[$k] !== (int) $line->$k) {
                $ch[] = $lab.' '.self::rm((int) $old[$k]).' → '.self::rm((int) $line->$k);
            }
        }
        Audit::record('Pay Line Adjusted', $run->label(), "{$e->name}: ".($ch ? implode('; ', $ch) : 'no change').($note !== '' ? ' — '.$note : ''), $e, $old, $line->only(['allowance_sen', 'bonus_sen', 'other_deduction_sen', 'pcb_sen', 'net_sen']), $hr);
        $run->log("Edited {$e->name}'s line".($ch ? ': '.implode('; ', $ch) : ''), $hr);
    }

    /** @return list<string> warnings (details missing); submitting still goes ahead. */
    public static function submit(Employee $hr, PayRun $run): array
    {
        self::isHr($hr);
        self::editable($run);
        if (! $run->lines()->exists()) {
            self::fail('run', 'There is nobody in this pay run.');
        }
        $run->update(['status' => 'Pending Approval', 'submitted_at' => now(), 'sent_back_note' => null]);
        Audit::record('Pay Run Submitted', $run->label(), 'Waiting for the GM or CEO', null, actor: $hr);
        $run->log('Submitted for approval', $hr);

        return self::warnings($run);
    }

    public static function warnings(PayRun $run): array
    {
        $out = [];
        foreach ($run->lines()->with('employee.details')->get() as $l) {
            $m = self::missing($l->employee);
            if ($m['bank']) {
                $out[] = "{$l->employee->name}: bank details missing";
            }
            if ($m['statutory']) {
                $out[] = "{$l->employee->name}: EPF or tax number missing";
            }
        }

        return $out;
    }

    public static function canApprove(Employee $me, PayRun $run): bool
    {
        return $run->status === 'Pending Approval' && Permissions::allows('payroll.approve', $me);
    }

    public static function approve(Employee $me, PayRun $run): void
    {
        if (! self::canApprove($me, $run)) {
            self::fail('run', 'Only the GM or CEO approves a pay run that is waiting for approval.');
        }
        $run->update(['status' => 'Approved', 'approved_by' => $me->id, 'approved_at' => now()]);
        Audit::record('Pay Run Approved', $run->label(), 'Ready to pay', null, actor: $me);
        $run->log('Approved', $me);
    }

    public static function sendBack(Employee $me, PayRun $run, string $note): void
    {
        if (! self::canApprove($me, $run)) {
            self::fail('note', 'Only the GM or CEO can send a pay run back.');
        }
        if (trim($note) === '') {
            self::fail('note', 'Say what HR should change.');
        }
        $run->update(['status' => 'Draft', 'sent_back_note' => trim($note), 'submitted_at' => null]);
        Audit::record('Pay Run Sent Back', $run->label(), trim($note), null, actor: $me);
        $run->log('Sent back — '.trim($note), $me);
    }

    /** People in the run without bank details (they are left out of the bank file and block "Mark as paid"). */
    public static function withoutBank(PayRun $run): Collection
    {
        return $run->lines()->with('employee.details')->get()->filter(fn (PayLine $l) => self::missing($l->employee)['bank'])->map(fn (PayLine $l) => $l->employee);
    }

    public static function markPaid(Employee $hr, PayRun $run, string $note = ''): void
    {
        self::isHr($hr);
        if ($run->status !== 'Approved') {
            self::fail('run', 'Only an approved pay run can be marked as paid.');
        }
        $missing = self::withoutBank($run);
        if ($missing->isNotEmpty()) {
            self::fail('run', 'Bank details are missing for '.$missing->pluck('name')->join(', ', ' and ').'. Add them in the employee form first.');
        }
        $run->update(['status' => 'Paid', 'paid_by' => $hr->id, 'paid_at' => now(), 'payment_note' => trim($note) ?: null]);
        Audit::record('Pay Run Paid', $run->label(), 'Locked. Payslips are now open to staff', null, actor: $hr);
        $run->log('Marked as paid — run locked', $hr);
    }

    // ---- who sees what ----

    public static function canSeeLine(Employee $me, PayLine $line): bool
    {
        return $me->seesAll() && $me->canSeeSensitive($line->employee);
    }

    public static function canSeePayslip(Employee $me, PayLine $line): bool
    {
        // staff: their own, once paid. HR, GM and CEO may open any line they are allowed to see, before the release too.
        return ($line->run->isPaid() && $line->employee_id === $me->id) || self::canSeeLine($me, $line);
    }

    public static function rm(int $sen): string
    {
        return number_format($sen / 100, 2);
    }

    /** Year to date (this year's paid runs up to and including this month). */
    public static function ytd(PayLine $line): array
    {
        $year = substr($line->run->month, 0, 4);
        $q = PayLine::where('employee_id', $line->employee_id)->whereHas('run', fn ($r) => $r->where(fn ($w) => $w->where('status', 'Paid')->orWhere('id', $line->pay_run_id))->where('month', 'like', $year.'-%')->where('month', '<=', $line->run->month))->get();

        return ['gross' => (int) $q->sum('gross_sen'), 'epf' => (int) $q->sum('epf_ee_sen'), 'socso' => (int) $q->sum('socso_ee_sen'), 'eis' => (int) $q->sum('eis_ee_sen'), 'pcb' => (int) $q->sum('pcb_sen'), 'net' => (int) $q->sum('net_sen')];
    }

    /** How many of this year's months are in the year-to-date figures. */
    public static function ytdMonths(PayLine $line): int
    {
        $year = substr($line->run->month, 0, 4);

        return PayLine::where('employee_id', $line->employee_id)->whereHas('run', fn ($r) => $r->where(fn ($w) => $w->where('status', 'Paid')->orWhere('id', $line->pay_run_id))->where('month', 'like', $year.'-%')->where('month', '<=', $line->run->month))->count();
    }

    // ---- rates (HR edits, GM views) ----

    public static function saveRates(Employee $hr, array $in): void
    {
        self::isHr($hr);
        $new = [];
        foreach (self::RATE_KEYS as $k) {
            $v = trim((string) ($in[$k] ?? ''));
            if (str_ends_with($k, '_bp')) {      // typed as a percentage, e.g. 11 or 0.5
                if (! preg_match('/^\d{1,2}(\.\d{1,2})?$/', $v)) {
                    self::fail($k, 'Enter a percentage like 11 or 0.5.');
                }
                $new[$k] = (int) round((float) $v * 100);
            } elseif (str_ends_with($k, '_sen')) {
                if (! preg_match('/^\d{1,7}(\.\d{1,2})?$/', $v)) {
                    self::fail($k, 'Enter an amount in numbers only.');
                }
                $new[$k] = (int) round((float) $v * 100);
            } elseif (in_array($k, self::COUNT_KEYS, true)) {
                if (! preg_match('/^\d{1,2}$/', $v) || (int) $v < 1 || (int) $v > 31) {
                    self::fail($k, 'Enter a number of days between 1 and 31.');
                }
                $new[$k] = (int) $v;
            } else {
                if (! in_array($v, ['0', '1'], true)) {
                    self::fail($k, 'Choose Yes or No.');
                }
                $new[$k] = (int) $v;
            }
        }
        $old = collect($new)->map(fn ($v, $k) => Setting::int($k))->all();
        $eff = trim((string) ($in['rates_effective'] ?? Setting::get('rates_effective')));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $eff)) {
            self::fail('rates_effective', 'Choose a valid date.');
        }
        $changed = array_keys(array_filter($new, fn ($v, $k) => $old[$k] !== $v, ARRAY_FILTER_USE_BOTH));
        $effChanged = $eff !== Setting::get('rates_effective');
        if (! $changed && ! $effChanged) {
            return;
        }
        foreach ($new as $k => $v) {
            Setting::put($k, $v);
        }
        Setting::put('rates_effective', $eff);
        $names = $changed;
        if ($effChanged) {
            $names[] = 'rates_effective';
        }
        Audit::record('Payroll Rates Changed', 'Payroll', implode(', ', $names), null, array_intersect_key($old, array_flip($changed)), array_intersect_key($new, array_flip($changed)), $hr);
    }
}
