<?php

namespace App\Support;

use App\Enums\EmploymentStatus;
use App\Enums\Level;
use App\Models\BirthdayGift;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Leave rules (docs/FLOW.md section 4). */
class Leave
{
    private static function fail(string $field, string $msg): never
    {
        throw ValidationException::withMessages([$field => $msg]);
    }

    // ---- balances ----

    public static function used(Employee $e, string $type, ?int $year = null): float
    {
        $year ??= (int) today()->format('Y');

        return (float) LeaveRequest::where('employee_id', $e->id)->where('type', $type)->whereIn('status', ['Pending', 'Approved'])
            ->whereYear('from_on', $year)->sum('days');
    }

    /** Annual leave days a year, by level and years of service (company policy). Columns: 2 years & below, 3-4 years, 5 years & above. */
    public const ANNUAL = ['Managerial' => [16, 18, 20], 'Senior' => [14, 16, 18], 'Junior' => [14, 14, 14]];

    /** The table in use: the one HR saved on the Leave Policy page, else the built-in one. */
    public static function annualTable(): array
    {
        $saved = json_decode((string) Setting::whereKey('leave.annual_table')->value('value'), true);
        $out = self::ANNUAL;
        foreach (self::ANNUAL as $band => $row) {
            foreach ($row as $i => $v) {
                if (isset($saved[$band][$i]) && is_numeric($saved[$band][$i])) {
                    $out[$band][$i] = (float) $saved[$band][$i];
                }
            }
        }

        return $out;
    }

    /** Most unused annual days that may roll into the next year, and the last day they can be used. */
    public const CARRY_MAX = 6;

    public static function band(Employee $e): string
    {
        return match ($e->level) {
            Level::Ceo, Level::Gm, Level::Head => 'Managerial',
            Level::Senior1, Level::Senior2 => 'Senior',
            default => 'Junior',
        };
    }

    /** Which year of service a calendar year is: the joining year is year 1; people joining in October to December have year 1 stretch over the next year too. */
    public static function serviceYear(Employee $e, int $year): int
    {
        if (! $e->joined_on) {
            return 1;
        }
        $n = $year - $e->joined_on->year + 1;
        if ($e->joined_on->month >= 10) {
            $n--;
        }

        return max(1, $n);
    }

    /** Yearly entitlement for a leave type. Annual follows the policy table, pro-rated in the joining year; others are fixed. */
    public static function entitlement(Employee $e, string $type, ?int $year = null): ?float
    {
        if ($type !== 'Annual') {
            $v = config("hr.leave.entitlement.{$type}");

            return $v === null ? null : (float) $v;
        }
        $year ??= (int) today()->format('Y');
        $n = self::serviceYear($e, $year);
        $full = self::annualTable()[self::band($e)][$n <= 2 ? 0 : ($n <= 4 ? 1 : 2)];
        if ($e->joined_on && $e->joined_on->year === $year && $e->joined_on->format('md') > '0101') {
            // before the 15th the joining month counts; from the 15th it does not
            $months = 12 - $e->joined_on->month + ($e->joined_on->day < 15 ? 1 : 0);

            return round($full * $months / 12 * 2) / 2;
        }

        return (float) $full;
    }

    /** Annual days brought in from last year's unused balance (at most 6). Nothing for someone who had no leave year before. */
    public static function carried(Employee $e, int $year): float
    {
        if (! $e->joined_on || $e->joined_on->year >= $year) {
            return 0.0;
        }
        $prev = $year - 1;
        $left = self::entitlement($e, 'Annual', $prev) + self::carried($e, $prev) - self::used($e, 'Annual', $prev);

        return min((float) self::CARRY_MAX, max(0.0, $left));
    }

    /** Annual days used from 1 January to 31 March of a year (the days that still use carried-forward leave). */
    private static function usedByMarch(Employee $e, int $year): float
    {
        return (float) LeaveRequest::where('employee_id', $e->id)->where('type', 'Annual')->whereIn('status', ['Pending', 'Approved'])
            ->whereBetween('from_on', ["{$year}-01-01", "{$year}-03-31"])->sum('days');
    }

    /** Days left this year for Annual, Sick, Other; null for types without a yearly allowance. $on: the leave date being checked (carried days are gone after 31 March). */
    public static function left(Employee $e, string $type, ?int $year = null, ?CarbonImmutable $on = null): ?float
    {
        $year ??= (int) today()->format('Y');
        $ent = self::entitlement($e, $type, $year);
        if ($ent === null) {
            return null;
        }
        if ($type === 'Annual') {
            $carry = self::carried($e, $year);
            $on ??= today()->year === $year ? CarbonImmutable::today() : CarbonImmutable::create($year, 1, 1);
            $ent += $on->format('md') <= '0331' ? $carry : min($carry, self::usedByMarch($e, $year));
        }

        return max(0.0, $ent - self::used($e, $type, $year));
    }

    /** Annual leave rules for a new or changed request: confirmed staff only, and enough notice. */
    private static function annualRules(Employee $e, CarbonImmutable $from, float $days, bool $emergency = false, string $reason = '', bool $hasDoc = false): bool
    {
        if (in_array($e->status, [EmploymentStatus::Probation, EmploymentStatus::Intern], true)) {
            self::fail('type', 'Annual leave can be used after you are confirmed from probation. Use Unpaid or Other leave, or ask HR.');
        }
        if (! config('hr.leave.enforce_notice')) {
            return false;
        }
        $ahead = (int) today()->diffInDays($from, false);
        $short = ($days > 3 && $ahead < 7) || ($days <= 3 && $ahead < 3);
        if (! $short) {
            return false;
        }
        if (! $emergency) {
            self::fail('from', $days > 3 ? 'For more than 3 days, apply at least 1 week in advance. If it is an emergency, tick Emergency and attach a supporting document.' : 'For 3 days or less, apply at least 3 days in advance. If it is an emergency, tick Emergency and attach a supporting document.');
        }
        if (mb_strlen($reason) < 10) {
            self::fail('reason', 'Emergency leave needs a clear reason (at least 10 characters). Tell your manager as well.');
        }
        if (! $hasDoc) {
            self::fail('mc', 'Emergency leave needs a supporting document (PDF or photo).');
        }

        return true;   // accepted as emergency leave
    }

    // ---- birthday leave ----

    /** The birthday in a given year (29 Feb falls on 28 Feb in other years). */
    public static function birthday(Employee $e, int $year): ?CarbonImmutable
    {
        $dob = $e->date_of_birth;
        if (! $dob) {
            return null;
        }
        $day = ($dob->month === 2 && $dob->day === 29 && ! checkdate(2, 29, $year)) ? 28 : $dob->day;

        return CarbonImmutable::create($year, $dob->month, $day)->startOfDay();
    }

    public static function isBirthdayMonth(Employee $e, $on = null): bool
    {
        $on = CarbonImmutable::parse($on ?? today());

        return $e->date_of_birth !== null && $e->date_of_birth->month === $on->month;
    }

    /** The one day birthday leave is set to: the birthday, or the next working day this month if it is a weekend, holiday or already past. */
    public static function birthdayLeaveDate(Employee $e, $on = null): ?CarbonImmutable
    {
        $on = CarbonImmutable::parse($on ?? today())->startOfDay();
        if (! self::isBirthdayMonth($e, $on)) {
            return null;
        }
        $d = self::birthday($e, $on->year);
        if ($d->lt($on)) {
            $d = $on;
        }
        while ($d->month === $on->month && ! WorkCalendar::isWorkday($d)) {
            $d = $d->addDay();
        }

        return $d->month === $on->month ? $d : null;
    }

    /** Whole days of birthday leave still available this year (1 day in the birthday month, use it or lose it). */
    public static function birthdayLeft(Employee $e, ?int $year = null): float
    {
        return max(0.0, 1.0 - self::used($e, 'Birthday', $year));
    }

    // ---- requesting ----

    /** Two requests clash unless they are the two halves of one day. */
    private static function clashes(Employee $e, CarbonImmutable $from, CarbonImmutable $to, ?string $half, ?int $ignore = null): bool
    {
        return LeaveRequest::where('employee_id', $e->id)->whereIn('status', ['Pending', 'Approved'])->when($ignore, fn ($q) => $q->where('id', '!=', $ignore))
            ->whereDate('from_on', '<=', $to)->whereDate('to_on', '>=', $from)->get()
            ->contains(fn (LeaveRequest $o) => ! ($half && $o->half && $o->half !== $half && $o->from_on->equalTo($o->to_on) && $from->equalTo($to)));
    }

    /**
     * Create a leave request. Throws ValidationException (keyed by form field) when a rule is broken.
     *
     * @param  array{type: string, from: string, to?: string|null, half?: string|null, reason?: string|null, mc_panel?: bool, mc_bears_name?: bool}  $d
     */
    public static function request(Employee $e, array $d, ?UploadedFile $mc = null): LeaveRequest
    {
        $type = $d['type'] ?? '';
        if (! in_array($type, LeaveRequest::TYPES, true)) {
            self::fail('type', 'Choose a leave type.');
        }
        $half = ($d['half'] ?? null) ?: null;
        if ($half !== null && ! in_array($half, ['AM', 'PM'], true)) {
            self::fail('half', 'Choose morning or afternoon.');
        }

        if ($type === 'Birthday') {
            if (! $e->date_of_birth) {
                self::fail('type', 'Birthday leave needs a date of birth on your record. Ask HR.');
            }
            if (! self::isBirthdayMonth($e)) {
                self::fail('type', 'Birthday leave can only be taken in your birthday month ('.$e->date_of_birth->format('F').').');
            }
            $day = self::birthdayLeaveDate($e);
            if (! $day) {
                self::fail('type', 'There is no working day left this month for birthday leave.');
            }
            $from = $to = $day;
        } else {
            try {
                $from = CarbonImmutable::createFromFormat('Y-m-d', (string) ($d['from'] ?? ''))->startOfDay();
                $to = CarbonImmutable::createFromFormat('Y-m-d', (string) (($d['to'] ?? null) ?: $d['from']))->startOfDay();
            } catch (\Throwable) {
                self::fail('from', 'Enter the dates.');
            }
        }
        if ($to->lt($from)) {
            self::fail('to', 'The end date is before the start date.');
        }
        if ($half && ! $from->equalTo($to)) {
            self::fail('half', 'A half day is for one date only.');
        }
        $earliest = $type === 'Sick' ? today()->subDays((int) config('hr.leave.backdate_sick_days')) : today();
        if ($from->lt($earliest)) {
            self::fail('from', $type === 'Sick' ? 'Sick leave can be recorded up to '.config('hr.leave.backdate_sick_days').' days back.' : 'Leave cannot start in the past.');
        }

        $days = WorkCalendar::countDays($from, $to, $half);
        if ($days <= 0) {
            self::fail('from', 'There is no working day in those dates (weekends and public holidays are not counted).');
        }
        $reason = trim((string) ($d['reason'] ?? ''));
        if ($type !== 'Birthday' && mb_strlen($reason) < 3) {
            self::fail('reason', 'Give a short reason for your manager.');
        }
        if (mb_strlen($reason) > 200) {
            self::fail('reason', 'Keep the reason under 200 characters.');
        }
        if (self::clashes($e, $from, $to, $half)) {
            self::fail('from', 'You already have leave on some of these dates.');
        }

        $year = $from->year;
        $emergency = false;
        if ($type === 'Annual') {
            $emergency = self::annualRules($e, $from, $days, ! empty($d['emergency']), $reason, (bool) $mc);
        }
        if ($type === 'Birthday') {
            if ($days > self::birthdayLeft($e, $year)) {
                self::fail('type', 'You have already used your birthday leave this year.');
            }
        } elseif (($left = self::left($e, $type, $year, $from)) !== null && $days > $left) {
            self::fail('from', "This is {$days} day".($days == 1 ? '' : 's')." but you only have {$left} {$type} day".($left == 1 ? '' : 's').' left this year.');
        }
        if ($type === 'Sick' && ! $mc) {
            self::fail('mc', 'Attach your MC. Only an MC from a panel clinic that bears your name is accepted.');
        }
        if ($type === 'Sick' && (empty($d['mc_panel']) || empty($d['mc_bears_name']))) {
            self::fail('mc', 'Tick to confirm the MC is from a panel clinic and bears your name.');
        }

        return DB::transaction(function () use ($e, $type, $from, $to, $half, $reason, $days, $d, $mc, $emergency) {
            $ceo = $e->isCeo();
            $max = LeaveRequest::pluck('code')->map(fn ($c) => (int) preg_replace('/\D/', '', $c))->max() ?? 0;
            $req = new LeaveRequest([
                'code' => 'LV-'.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT), 'employee_id' => $e->id, 'type' => $type, 'from_on' => $from, 'to_on' => $to, 'days' => $days, 'half' => $half,
                'reason' => $reason ?: null, 'status' => $ceo ? 'Approved' : 'Pending', 'auto_recorded' => $ceo, 'decided_at' => $ceo ? now() : null,
            ]);
            if ($emergency && $mc) {
                $req->emergency = true;
                $req->mc_path = $mc->storeAs('mc', bin2hex(random_bytes(12)).'.'.strtolower($mc->getClientOriginalExtension() ?: 'pdf'), 'local');
                $req->mc_name = mb_substr(preg_replace('/[^A-Za-z0-9._ \-]/', '', $mc->getClientOriginalName()), 0, 120) ?: 'document';
            }
            if ($type === 'Sick' && $mc) {
                $req->mc_path = $mc->storeAs('mc', bin2hex(random_bytes(12)).'.'.strtolower($mc->getClientOriginalExtension() ?: 'pdf'), 'local');
                $req->mc_name = mb_substr(preg_replace('/[^A-Za-z0-9._ \-]/', '', $mc->getClientOriginalName()), 0, 120) ?: 'mc';
                $req->mc_panel = (bool) ($d['mc_panel'] ?? false);
                $req->mc_bears_name = (bool) ($d['mc_bears_name'] ?? false);
                $req->mc_status = 'Pending check';
            }
            $req->save();
            Audit::record($ceo ? 'Leave Recorded' : 'Leave Requested', $req->code, ($req->emergency ? 'EMERGENCY ' : '')."{$type}, ".$from->format('j M y').($to->equalTo($from) ? '' : ' to '.$to->format('j M y')).", {$days} day".($days == 1 ? '' : 's').($half ? " ({$half})" : '').($ceo ? ' (CEO: recorded automatically)' : ''), $e);

            return $req;
        });
    }

    /** The person who asked (or HR) may change a request until the first approval has been given. */
    public static function canEdit(LeaveRequest $r, Employee $by): bool
    {
        return $r->status === 'Pending' && $r->stage <= 1 && ! $r->auto_recorded && ($r->employee_id === $by->id || $by->isHr());
    }

    /**
     * Change the dates, half day, reason (and the type between Annual, Unpaid and Other) of a request that is still waiting for its first approval.
     * Sick and Birthday leave keep their type; the MC stays as it was.
     *
     * @param  array{type?: string, from?: string, to?: string|null, half?: string|null, reason?: string|null}  $d
     */
    public static function update(LeaveRequest $r, Employee $by, array $d): LeaveRequest
    {
        if (! self::canEdit($r, $by)) {
            self::fail('status', 'This request can no longer be changed: it has already been approved or decided.');
        }
        $e = $r->employee;
        $keep = in_array($r->type, ['Sick', 'Birthday'], true);
        $type = $keep ? $r->type : (string) ($d['type'] ?? $r->type);
        if (! $keep && ! in_array($type, ['Annual', 'Unpaid', 'Other'], true)) {
            self::fail('type', 'Choose a leave type.');
        }
        $half = ($d['half'] ?? null) ?: null;
        if ($half !== null && ! in_array($half, ['AM', 'PM'], true)) {
            self::fail('half', 'Choose morning or afternoon.');
        }
        if ($r->type === 'Birthday') {
            $from = $to = CarbonImmutable::parse($r->from_on)->startOfDay();
            $half = null;
        } else {
            try {
                $from = CarbonImmutable::createFromFormat('Y-m-d', (string) ($d['from'] ?? ''))->startOfDay();
                $to = CarbonImmutable::createFromFormat('Y-m-d', (string) (($d['to'] ?? null) ?: $d['from']))->startOfDay();
            } catch (\Throwable) {
                self::fail('from', 'Enter the dates.');
            }
        }
        if ($to->lt($from)) {
            self::fail('to', 'The end date is before the start date.');
        }
        if ($half && ! $from->equalTo($to)) {
            self::fail('half', 'A half day is for one date only.');
        }
        $changedDates = ! $from->equalTo($r->from_on) || ! $to->equalTo($r->to_on);
        $earliest = $type === 'Sick' ? today()->subDays((int) config('hr.leave.backdate_sick_days')) : today();
        if ($changedDates && $from->lt($earliest)) {
            self::fail('from', $type === 'Sick' ? 'Sick leave can be recorded up to '.config('hr.leave.backdate_sick_days').' days back.' : 'Leave cannot start in the past.');
        }
        $days = WorkCalendar::countDays($from, $to, $half);
        if ($days <= 0) {
            self::fail('from', 'There is no working day in those dates (weekends and public holidays are not counted).');
        }
        $reason = trim((string) ($d['reason'] ?? ''));
        if ($type !== 'Birthday' && mb_strlen($reason) < 3) {
            self::fail('reason', 'Give a short reason for the manager.');
        }
        if (mb_strlen($reason) > 200) {
            self::fail('reason', 'Keep the reason under 200 characters.');
        }
        if (self::clashes($e, $from, $to, $half, $r->id)) {
            self::fail('from', 'There is already leave on some of these dates.');
        }
        if ($type === 'Annual' && ($changedDates || $r->type !== 'Annual')) {
            if (! $r->emergency) {
                self::annualRules($e, $from, $days);
            }
        }
        if ($type !== 'Birthday') {
            $left = self::left($e, $type, $from->year, $from);
            if ($left !== null && $r->type === $type && (int) $r->from_on->format('Y') === $from->year) {
                $left += (float) $r->days;   // this request's own days are given back before checking
            }
            if ($left !== null && $days > $left) {
                self::fail('from', "This is {$days} day".($days == 1 ? '' : 's')." but only {$left} {$type} day".($left == 1 ? '' : 's').' are left this year.');
            }
        }

        $before = ['type' => $r->type, 'from' => $r->from_on->format('Y-m-d'), 'to' => $r->to_on->format('Y-m-d'), 'days' => (float) $r->days, 'half' => $r->half, 'reason' => $r->reason];
        $r->update(['type' => $type, 'from_on' => $from, 'to_on' => $to, 'days' => $days, 'half' => $half, 'reason' => $reason ?: null]);
        $after = ['type' => $type, 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'days' => (float) $days, 'half' => $half, 'reason' => $reason ?: null];
        Audit::record('Leave Edited', $r->code, ($by->is($e) ? '' : $by->name.' edited for '.$e->name.': ')."{$type}, ".$from->format('j M y').($to->equalTo($from) ? '' : ' to '.$to->format('j M y')).", {$days} day".($days == 1 ? '' : 's'), $e, $before, $after, $by);

        return $r;
    }

    /** Who is asked first, in words: the Head of the person's department, else the GM (the CEO for the GM). */
    public static function firstApproverName(Employee $e): string
    {
        if ($e->isGm()) {
            return Employee::where('level', \App\Enums\Level::Ceo->value)->value('name') ?? 'the CEO';
        }
        if (\App\Support\Permissions::hasOwnHead($e)) {
            return $e->department->head->name;
        }

        return Employee::where('level', \App\Enums\Level::Gm->value)->value('name') ?? 'the GM';
    }

    // ---- deciding ----

    public static function approve(LeaveRequest $r, Employee $by): void
    {
        self::mustBePending($r);
        if ($r->stage <= 1) {
            // first step done: it now waits for HR
            $r->update(['stage' => 2, 'first_by' => $by->id, 'first_at' => now()]);
            Audit::record('Leave First Approval', $r->code, "{$r->type}, {$r->days} day".($r->days == 1 ? '' : 's').', '.$r->from_on->format('j M y').'. Now waiting for the second approval.', $r->employee, null, null, $by);

            return;
        }
        $r->update(['status' => 'Approved', 'decided_by' => $by->id, 'decided_at' => now()]);
        Audit::record('Leave Approved', $r->code, "{$r->type}, {$r->days} day".($r->days == 1 ? '' : 's').', '.$r->from_on->format('j M y'), $r->employee, null, null, $by);
    }

    public static function reject(LeaveRequest $r, Employee $by, string $note): void
    {
        self::mustBePending($r);
        if (mb_strlen(trim($note)) < 3) {
            self::fail('note', 'Give a reason for rejecting.');
        }
        $r->update(['status' => 'Rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => trim($note)]);
        Audit::record('Leave Rejected', $r->code, "{$r->type}, ".$r->from_on->format('j M y').'. Reason: '.trim($note), $r->employee, null, null, $by);
    }

    public static function cancel(LeaveRequest $r, Employee $by): void
    {
        self::mustBePending($r);
        $r->update(['status' => 'Cancelled']);
        Audit::record('Leave Cancelled', $r->code, "{$r->type}, ".$r->from_on->format('j M y'), $r->employee, null, null, $by);
    }

    private static function mustBePending(LeaveRequest $r): void
    {
        if ($r->status !== 'Pending') {
            self::fail('status', 'This request has already been decided.');
        }
    }

    // ---- medical certificates (HR) ----

    public static function verifyMc(LeaveRequest $r, Employee $hr): void
    {
        self::mcCheckable($r);
        $r->update(['mc_status' => 'Verified', 'mc_checked_by' => $hr->id, 'mc_checked_at' => now()]);
        Audit::record('MC Verified', $r->code, $r->employee->name.': panel clinic, bears the name', $r->employee, null, null, $hr);
    }

    /** An MC that is not from a panel clinic, or does not bear the name, is not acceptable: the sick leave becomes unpaid. */
    public static function rejectMc(LeaveRequest $r, Employee $hr, ?string $reason = null): void
    {
        self::mcCheckable($r);
        $reason = trim((string) $reason);
        $r->update(['mc_status' => 'Not acceptable', 'mc_checked_by' => $hr->id, 'mc_checked_at' => now(), 'type' => 'Unpaid', 'converted_from' => 'Sick']
            + ($reason !== '' ? ['decision_note' => mb_substr('Sick leave converted to unpaid: MC not acceptable ('.$reason.')', 0, 250)] : []));
        Audit::record('MC Not Acceptable', $r->code, $r->employee->name.': the sick leave is now unpaid leave'.($reason !== '' ? '. Reason: '.$reason : ''), $r->employee, null, null, $hr);
    }

    /** Rule 12: absent without approval before or after the annual leave means no entitlement to it. HR turns it into unpaid leave. */
    public static function withdrawAnnual(LeaveRequest $r, Employee $hr, string $reason): void
    {
        $reason = trim($reason);
        if (! $hr->isHr()) {
            self::fail('status', 'Only HR can do this.');
        }
        if ($r->type !== 'Annual' || ! in_array($r->status, ['Pending', 'Approved'], true)) {
            self::fail('status', 'Only annual leave that is pending or approved can be changed.');
        }
        if (mb_strlen($reason) < 5) {
            self::fail('reason', 'Write the reason (for example: absent without approval on 12 Jan).');
        }
        $r->update(['type' => 'Unpaid', 'converted_from' => 'Annual', 'decision_note' => mb_substr('Annual leave withdrawn: '.$reason, 0, 250)]);
        Audit::record('Annual Leave Withdrawn', $r->code, $r->employee->name.': now unpaid leave. '.$reason, $r->employee, null, null, $hr);
    }

    /** Rule 13: who else in the department is already away (or waiting) on these dates, earliest request first, to help the approver. */
    public static function overlaps(LeaveRequest $r): \Illuminate\Support\Collection
    {
        return LeaveRequest::with('employee')->whereHas('employee', fn ($q) => $q->where('department_id', $r->employee->department_id))
            ->where('employee_id', '!=', $r->employee_id)->whereIn('status', ['Pending', 'Approved'])
            ->whereDate('from_on', '<=', $r->to_on)->whereDate('to_on', '>=', $r->from_on)->orderBy('id')->get();
    }

    /** Rule 14: annual days left on the last working day (this year's entitlement is pro-rated to that day). */
    public static function exitBalance(Employee $e): float
    {
        $last = $e->last_working_day ? CarbonImmutable::parse($e->last_working_day) : CarbonImmutable::today();
        $year = $last->year;
        $earned = self::entitlement($e, 'Annual', $year) * ($last->dayOfYear / max(1, $last->isLeapYear() ? 366 : 365)) + ($last->format('md') <= '0331' ? self::carried($e, $year) : min(self::carried($e, $year), self::usedByMarch($e, $year)));

        return max(0.0, round(($earned - self::used($e, 'Annual', $year)) * 2) / 2);
    }

    private static function mcCheckable(LeaveRequest $r): void
    {
        if ($r->type !== 'Sick' || $r->mc_status !== 'Pending check' || in_array($r->status, ['Rejected', 'Cancelled'], true)) {
            self::fail('mc', 'There is no medical certificate waiting to be checked.');
        }
    }

    // ---- birthday reward (given outside payroll; the choices are on the Settings page) ----

    /** @return list<string> the reward choices, first is the default */
    public static function rewardChoices(): array
    {
        $lines = preg_split('/\R/', (string) Setting::get('birthday_rewards')) ?: [];
        $out = array_values(array_filter(array_map(fn ($l) => mb_substr(trim($l), 0, 40), $lines)));

        return $out ?: ['RM 100'];
    }

    public static function giveGift(Employee $target, Employee $hr, ?string $note = null, ?int $year = null, ?string $on = null, ?string $reward = null): BirthdayGift
    {
        $year ??= (int) today()->format('Y');
        if (BirthdayGift::where('employee_id', $target->id)->where('year', $year)->exists()) {
            self::fail('gift', 'This reward is already marked as given.');
        }
        $choices = self::rewardChoices();
        $reward = in_array($reward, $choices, true) ? $reward : $choices[0];
        $g = BirthdayGift::create(['employee_id' => $target->id, 'year' => $year, 'given_on' => $on ?: today(), 'given_by' => $hr->id, 'note' => $note ? mb_substr($note, 0, 120) : null, 'reward' => $reward]);
        Audit::record('Birthday Gift Given', $target->name, $reward.' for '.$year.($note ? ". {$note}" : ''), $target, null, null, $hr);

        return $g;
    }

    public static function undoGift(Employee $target, Employee $hr, ?int $year = null): void
    {
        $year ??= (int) today()->format('Y');
        if (BirthdayGift::where('employee_id', $target->id)->where('year', $year)->delete()) {
            Audit::record('Birthday Gift Undone', $target->name, "Gift for {$year} marked as not given", $target, null, null, $hr);
        }
    }
}
