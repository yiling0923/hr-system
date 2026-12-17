<?php

namespace App\Support;

use App\Models\Claim;
use App\Models\Employee;
use App\Models\PanelVisit;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/** Medical benefits (docs/FLOW.md section 7b): panel clinics (company pays the clinic) and dental and optical (pay and claim). */
class Benefits
{
    private static function fail(string $field, string $msg): never
    {
        throw ValidationException::withMessages([$field => $msg]);
    }

    /** Confirmed employees only: not on probation, not an intern, not leaving. */
    public static function eligible(Employee $e): bool
    {
        return $e->status->value === 'Active';
    }

    /** Yearly limit in sen. Someone who joined after 1 January gets it prorated by the days left in the year. */
    public static function limit(Employee $e, string $which, ?int $year = null): int
    {
        $year ??= (int) today()->format('Y');
        $full = Setting::int($which === 'panel' ? 'panel_limit_sen' : 'dental_limit_sen');
        $j = $e->joined_on;
        if ($j && $j->year === $year && ($j->month > 1 || $j->day > 1)) {
            $start = CarbonImmutable::create($year, 1, 1);
            $end = CarbonImmutable::create($year, 12, 31);
            $days = $j->startOfDay()->diffInDays($end) + 1;

            return (int) floor($full * $days / ($start->diffInDays($end) + 1));
        }

        return $full;
    }

    public static function panelUsed(Employee $e, ?int $year = null): int
    {
        $year ??= (int) today()->format('Y');

        return (int) PanelVisit::where('employee_id', $e->id)->where('voided', false)->whereYear('visit_on', $year)->sum('company_pays_sen');
    }

    public static function panelLeft(Employee $e, ?int $year = null): int
    {
        return max(0, self::limit($e, 'panel', $year) - self::panelUsed($e, $year));
    }

    /** Dental and optical already counted this year (pending claims at the claimed amount, checked ones at the approved amount). */
    public static function dentalUsed(Employee $e, ?int $year = null, ?int $exceptClaimId = null): int
    {
        $year ??= (int) today()->format('Y');

        return (int) Claim::where('employee_id', $e->id)->where('type', Claim::DENTAL)->whereYear('receipt_on', $year)
            ->whereIn('status', ['Pending Manager', 'Pending HR Check', 'Awaiting Payment', 'Paid'])
            ->when($exceptClaimId, fn ($q) => $q->where('id', '!=', $exceptClaimId))
            ->get()->sum(fn (Claim $c) => $c->approved_sen ?? $c->amount_sen);
    }

    public static function dentalLeft(Employee $e, ?int $year = null, ?int $exceptClaimId = null): int
    {
        return max(0, self::limit($e, 'dental', $year) - self::dentalUsed($e, $year, $exceptClaimId));
    }

    public static function claimWindowEnd(CarbonImmutable|\Carbon\Carbon $receiptOn): CarbonImmutable
    {
        return CarbonImmutable::parse($receiptOn)->addDays(Setting::int('claim_window_days'));
    }

    // ---- panel visits (HR records them) ----

    public static function recordVisit(Employee $hr, Employee $e, array $in, ?UploadedFile $letter = null): PanelVisit
    {
        if (! $hr->isHr()) {
            self::fail('employee', 'Only HR records panel visits.');
        }
        if (! self::eligible($e)) {
            self::fail('employee', "{$e->name} is not a confirmed employee, so the panel benefit does not apply.");
        }
        $kind = $in['kind'] ?? '';
        if (! isset(PanelVisit::KINDS[$kind])) {
            self::fail('kind', 'Choose what the visit was for.');
        }
        $on = self::date($in['date'] ?? '', 'date');
        if ($on->gt(today())) {
            self::fail('date', 'The visit cannot be in the future.');
        }
        if (trim((string) ($in['clinic'] ?? '')) === '') {
            self::fail('clinic', 'Enter the clinic name.');
        }
        $bill = self::sen($in['bill'] ?? '', 'bill');
        [$covered, $needsLetter] = PanelVisit::KINDS[$kind];
        if ($needsLetter && ! $letter) {
            self::fail('letter', 'Upload the panel\'s official letter for a further check-up or test.');
        }
        $left = self::panelLeft($e, $on->year);
        $company = $covered ? min($bill, $left) : 0;

        $v = PanelVisit::create([
            'employee_id' => $e->id, 'visit_on' => $on->format('Y-m-d'), 'clinic' => trim($in['clinic']), 'kind' => $kind, 'bill_sen' => $bill,
            'company_pays_sen' => $company, 'employee_pays_sen' => $bill - $company, 'note' => trim((string) ($in['note'] ?? '')) ?: null, 'recorded_by' => $hr->id,
            'letter_path' => $needsLetter && $letter ? $letter->storeAs('panel-letters', bin2hex(random_bytes(12)).'.'.strtolower($letter->getClientOriginalExtension() ?: 'pdf'), 'local') : null,
            'letter_name' => $needsLetter && $letter ? $letter->getClientOriginalName() : null,
        ]);
        Audit::record('Panel Visit Recorded', $e->code, "{$e->name}: {$kind} at {$v->clinic}, bill RM".number_format($bill / 100, 2).', company pays RM'.number_format($company / 100, 2), $e, actor: $hr);

        return $v;
    }

    public static function voidVisit(Employee $hr, PanelVisit $v, string $reason): void
    {
        if (! $hr->isHr()) {
            self::fail('reason', 'Only HR can void a panel visit.');
        }
        if ($v->voided) {
            self::fail('reason', 'This visit is already voided.');
        }
        if (trim($reason) === '') {
            self::fail('reason', 'Give a reason for voiding.');
        }
        $v->update(['voided' => true, 'void_reason' => trim($reason), 'voided_by' => $hr->id]);
        Audit::record('Panel Visit Voided', $v->employee->code, $v->employee->name.': '.$v->kind.' on '.$v->visit_on->format('j M y').' — '.trim($reason), $v->employee, actor: $hr);
    }

    // ---- limits (HR only) ----

    public static function saveSettings(Employee $hr, array $in): void
    {
        if (! $hr->isHr()) {
            self::fail('panel', 'Only HR can change the benefit limits.');
        }
        $new = [
            'panel_limit_sen' => self::sen($in['panel'] ?? '', 'panel'),
            'dental_limit_sen' => self::sen($in['dental'] ?? '', 'dental'),
            'claim_window_days' => self::days($in['window'] ?? ''),
        ];
        $old = collect($new)->map(fn ($v, $k) => Setting::int($k))->all();
        if ($old === $new) {
            return;
        }
        foreach ($new as $k => $v) {
            Setting::put($k, $v);
        }
        Audit::record('Benefit Limits Changed', 'Benefits', 'Panel RM'.number_format($new['panel_limit_sen'] / 100, 2).', Dental & Optical RM'.number_format($new['dental_limit_sen'] / 100, 2).', claim window '.$new['claim_window_days'].' days', null, $old, $new, $hr);
    }

    // ---- small helpers shared with Claims ----

    public static function sen(mixed $v, string $field): int
    {
        $v = trim((string) $v);
        if (! preg_match('/^\d{1,7}(\.\d{1,2})?$/', $v) || (float) $v <= 0) {
            self::fail($field, 'Enter an amount in numbers only, more than 0, e.g. 35.50.');
        }

        return (int) round(((float) $v) * 100);
    }

    public static function days(mixed $v): int
    {
        $v = trim((string) $v);
        if (! ctype_digit($v) || (int) $v < 1 || (int) $v > 365) {
            self::fail('window', 'Enter a number of days between 1 and 365.');
        }

        return (int) $v;
    }

    public static function date(string $v, string $field): CarbonImmutable
    {
        try {
            return CarbonImmutable::createFromFormat('Y-m-d', $v)->startOfDay();
        } catch (\Throwable) {
            self::fail($field, 'Choose a date.');
        }
    }
}
