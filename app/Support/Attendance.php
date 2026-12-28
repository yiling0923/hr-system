<?php

namespace App\Support;

use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\LeaveRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Attendance rules (docs/FLOW.md section 5): flexible hours, a full day is 8 hours.
 * Arrive any time from 08:00 to 10:00 and work 8 hours (arrive at 08:00, leave at 16:00). After 10:00 is Late.
 * Arriving before 08:00 counts from 08:00. A half-day leave needs 4 hours. HR decides each short day.
 */
class Attendance
{
    private static function fail(string $field, string $msg): never
    {
        throw ValidationException::withMessages([$field => $msg]);
    }

    public static function earliest(): int
    {
        return self::minutes(config('hr.attendance.earliest'));
    }

    public static function latest(): int
    {
        return self::minutes(config('hr.attendance.latest'));
    }

    public static function minutes(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm));

        return $h * 60 + $m;
    }

    public static function clock(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60) % 24, $minutes % 60);
    }

    public static function hm(int $minutes): string
    {
        return intdiv($minutes, 60).'h '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT).'m';
    }

    // ---- the day ----

    /** Approved leave on a date: 'full', 'half' (one half-day), or null. Two half days (AM and PM) count as a full day. */
    public static function leaveOn(Employee $e, $date): ?string
    {
        $d = CarbonImmutable::parse($date);
        $rows = LeaveRequest::where('employee_id', $e->id)->where('status', 'Approved')->whereDate('from_on', '<=', $d)->whereDate('to_on', '>=', $d)->get();
        if ($rows->isEmpty()) {
            return null;
        }
        if ($rows->contains(fn ($r) => ! $r->half) || $rows->pluck('half')->unique()->count() >= 2) {
            return 'full';
        }

        return 'half';
    }

    public static function requiredMinutes(Employee $e, $date): int
    {
        $req = (int) config('hr.attendance.required_minutes');

        return self::leaveOn($e, $date) === 'half' ? intdiv($req, 2) : $req;
    }

    public static function worked(?AttendanceRecord $r): ?int
    {
        if (! $r || ! $r->check_in || ! $r->check_out) {
            return null;
        }

        return max(0, self::minutes($r->check_out) - max(self::minutes($r->check_in), self::earliest()));
    }

    /** The earliest clock time one can leave to have worked the required time. */
    public static function leaveAt(string $checkIn, int $required): string
    {
        return self::clock(max(self::minutes($checkIn), self::earliest()) + $required);
    }

    /** Minutes short of the required time, for a checked-out day (0 when the day is full). */
    public static function short(Employee $e, ?AttendanceRecord $r): int
    {
        $w = self::worked($r);
        if ($w === null) {
            return 0;
        }

        return max(0, self::requiredMinutes($e, $r->work_date) - $w);
    }

    /** What a day looks like for a person: status words used on screen. */
    public static function status(Employee $e, $date, ?AttendanceRecord $r = null): string
    {
        $d = CarbonImmutable::parse($date)->startOfDay();
        $r ??= AttendanceRecord::where('employee_id', $e->id)->whereDate('work_date', $d)->first();
        $leave = self::leaveOn($e, $d);
        if ($leave === 'full' && ! $r) {
            return 'On leave';
        }
        if ($r && $r->check_in) {
            if ($leave === 'half') {
                return 'Half-day leave';
            }

            return $r->late ? 'Late' : ($r->check_out || ! $d->isToday() ? 'Present' : 'Present');
        }
        if (! WorkCalendar::isWorkday($d)) {
            return WorkCalendar::holidayName($d) ? 'Holiday' : 'Weekend';
        }
        if ($d->isFuture()) {
            return '—';
        }

        return $d->isToday() ? 'Not checked in' : 'Absent';
    }

    // ---- check in and out ----

    public static function mayCheckIn(Employee $e, $now = null): bool
    {
        $now = CarbonImmutable::parse($now ?? now());

        return $e->status->value !== 'Exited' && WorkCalendar::isWorkday($now) && self::leaveOn($e, $now) !== 'full'
            && ! AttendanceRecord::where('employee_id', $e->id)->whereDate('work_date', $now->startOfDay())->exists();
    }

    /** @param array{lat?: float|int|string|null, lng?: float|int|string|null, acc?: int|string|null}|null $loc where the person is, from the browser */
    public static function checkIn(Employee $e, $now = null, ?array $loc = null): AttendanceRecord
    {
        $now = CarbonImmutable::parse($now ?? now());
        if (! WorkCalendar::isWorkday($now)) {
            self::fail('attendance', 'Today is not a working day.');
        }
        if (self::leaveOn($e, $now) === 'full') {
            self::fail('attendance', 'You are on leave today.');
        }
        if (AttendanceRecord::where('employee_id', $e->id)->whereDate('work_date', $now->startOfDay())->exists()) {
            self::fail('attendance', 'You have already checked in today.');
        }
        $lat = isset($loc['lat']) && is_numeric($loc['lat']) ? round((float) $loc['lat'], 6) : null;
        $lng = isset($loc['lng']) && is_numeric($loc['lng']) ? round((float) $loc['lng'], 6) : null;
        if ($lat !== null && ($lat < -90 || $lat > 90)) {
            $lat = $lng = null;
        }
        if ($lng !== null && ($lng < -180 || $lng > 180)) {
            $lat = $lng = null;
        }
        if ($lat === null || $lng === null) {
            $lat = $lng = null;
            if (config('hr.attendance.require_location')) {
                self::fail('attendance', 'Allow your location to check in. Your browser asks for it when you press Check In; if you said No, allow it in the address bar and try again.');
            }
        }
        $time = $now->format('H:i');
        $r = AttendanceRecord::create(['employee_id' => $e->id, 'work_date' => $now->startOfDay(), 'check_in' => $time, 'late' => self::minutes($time) > self::latest(),
            'in_lat' => $lat, 'in_lng' => $lng, 'in_acc' => $lat !== null && isset($loc['acc']) && is_numeric($loc['acc']) ? max(0, min(99999, (int) $loc['acc'])) : null]);
        Audit::record('Checked In', $e->code, "{$e->name} at {$time}".($r->late ? ' (late)' : '').($lat !== null ? ', location recorded' : ', no location'), $e);

        return $r;
    }

    /** @throws EarlyCheckout when it is before the time one can leave and the person has not confirmed */
    public static function checkOut(Employee $e, bool $confirmEarly = false, $now = null): AttendanceRecord
    {
        $now = CarbonImmutable::parse($now ?? now());
        $r = AttendanceRecord::where('employee_id', $e->id)->whereDate('work_date', $now->startOfDay())->first();
        if (! $r || ! $r->check_in) {
            self::fail('attendance', 'You have not checked in today.');
        }
        if ($r->check_out) {
            self::fail('attendance', 'You have already checked out today.');
        }
        $time = $now->format('H:i');
        $need = self::requiredMinutes($e, $now);
        $from = self::leaveAt($r->check_in, $need);
        if (! $confirmEarly && self::minutes($time) < self::minutes($from)) {
            throw new EarlyCheckout($from);
        }
        if (self::minutes($time) <= self::minutes($r->check_in)) {
            self::fail('attendance', 'The check-out time must be after the check-in time.');
        }
        $r->update(['check_out' => $time]);
        $short = self::short($e, $r->fresh());
        Audit::record('Checked Out', $e->code, "{$e->name} at {$time}".($short ? ', short by '.self::hm($short) : ''), $e);

        return $r->fresh();
    }

    // ---- HR: correct a time, decide a short day ----

    /** Only HR corrects a wrong clock-in or clock-out. A reason is required. Creates the day when there was no record. */
    public static function correct(Employee $e, $date, ?string $in, ?string $out, string $reason, Employee $hr): AttendanceRecord
    {
        if (! $hr->isHr()) {
            self::fail('correct', 'Only HR can correct attendance.');
        }
        $d = CarbonImmutable::parse($date)->startOfDay();
        if ($d->isFuture()) {
            self::fail('correct', 'You cannot correct a day that has not happened.');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            self::fail('reason', 'Give a reason for the correction.');
        }
        foreach (['in' => $in, 'out' => $out] as $field => $v) {
            if ($v !== null && $v !== '' && ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v)) {
                self::fail($field, 'Enter the time as HH:MM, e.g. 08:45.');
            }
        }
        $in = $in ?: null;
        $out = $out ?: null;
        if ($out && ! $in) {
            self::fail('in', 'A check-out needs a check-in.');
        }
        if ($in && $out && self::minutes($out) <= self::minutes($in)) {
            self::fail('out', 'The check-out must be after the check-in.');
        }

        return DB::transaction(function () use ($e, $d, $in, $out, $reason, $hr) {
            $r = AttendanceRecord::where('employee_id', $e->id)->whereDate('work_date', $d)->first() ?? new AttendanceRecord(['employee_id' => $e->id, 'work_date' => $d]);
            $old = ['in' => $r->check_in, 'out' => $r->check_out];
            if (! $in && ! $r->exists) {
                self::fail('in', 'Enter a check-in time.');
            }
            $r->fill(['check_in' => $in, 'check_out' => $out, 'late' => $in !== null && self::minutes($in) > self::latest(), 'corrected_by' => $hr->id, 'correction_reason' => $reason,
                'decision' => 'open', 'deduct_minutes' => null, 'decision_reason' => null, 'decided_by' => null, 'decided_at' => null]);
            $r->save();
            Audit::record('Attendance Corrected', $e->name, $d->format('j M y').': in '.($old['in'] ?? '—').' → '.($in ?? '—').', out '.($old['out'] ?? '—').' → '.($out ?? '—').'. Reason: '.$reason, $e, $old, ['in' => $in, 'out' => $out], $hr);

            return $r;
        });
    }

    /** HR decides a short day: leave it open, accept it as a full day, or deduct the shortfall from pay (a reason is required). */
    public static function decide(AttendanceRecord $r, string $decision, ?string $reason, Employee $hr): void
    {
        if (! $hr->isHr()) {
            self::fail('decision', 'Only HR can decide a short day.');
        }
        $e = $r->employee;
        $short = self::short($e, $r);
        if ($short <= 0) {
            self::fail('decision', 'This day is not short.');
        }
        if (! in_array($decision, ['open', 'accepted', 'deducted'], true)) {
            self::fail('decision', 'Choose what to do.');
        }
        $reason = trim((string) $reason);
        if ($decision === 'deducted' && mb_strlen($reason) < 3) {
            self::fail('reason', 'Give a reason for the deduction.');
        }
        $r->update(['decision' => $decision, 'deduct_minutes' => $decision === 'deducted' ? $short : null, 'decision_reason' => $reason ?: null, 'decided_by' => $hr->id, 'decided_at' => now()]);
        $label = ['open' => 'left open', 'accepted' => 'accepted as a full day', 'deducted' => 'deducted from pay ('.self::hm($short).')'][$decision];
        Audit::record('Short Day Decided', $e->name, $r->work_date->format('j M y').', short '.self::hm($short).': '.$label.($reason ? '. Reason: '.$reason : ''), $e, null, null, $hr);
    }

    // ---- month report ----

    /**
     * One person's month: a row for each day up to today that is a working day or has a record.
     *
     * @return array{rows: list<array>, totals: array<string, int|float>}
     */
    public static function month(Employee $e, CarbonImmutable $month): array
    {
        $first = $month->startOfMonth();
        $last = $month->endOfMonth()->min(today()->toImmutable());
        $records = AttendanceRecord::where('employee_id', $e->id)->whereBetween('work_date', [$first->format('Y-m-d'), $month->endOfMonth()->format('Y-m-d')])->get()->keyBy(fn ($r) => $r->work_date->format('Y-m-d'));
        $rows = [];
        $t = ['working' => 0, 'present' => 0, 'late' => 0, 'absent' => 0, 'leave' => 0, 'short' => 0, 'shortOpen' => 0, 'minutes' => 0, 'deducted' => 0, 'required' => 0, 'rate' => null];
        for ($d = $first; $d->lte($last); $d = $d->addDay()) {
            $r = $records->get($d->format('Y-m-d'));
            $status = self::status($e, $d, $r);
            if (in_array($status, ['Weekend', 'Holiday'], true) && ! $r) {
                continue;
            }
            $worked = self::worked($r);
            $short = $r ? self::short($e, $r) : 0;
            $rows[] = ['date' => $d, 'status' => $status, 'record' => $r, 'worked' => $worked, 'short' => $short, 'required' => self::requiredMinutes($e, $d)];
            if (WorkCalendar::isWorkday($d)) {
                $t['working']++;
            }
            if ($r && $r->check_in) {
                $t['present']++;
                $t['late'] += $r->late ? 1 : 0;
                $t['minutes'] += $worked ?? 0;
                if ($worked !== null) {
                    $t['required'] += self::requiredMinutes($e, $d);
                }
                if ($short > 0) {
                    $t['short']++;
                    if ($r->decision !== 'accepted') {
                        $t['shortOpen']++;
                    }
                }
                if ($r->decision === 'deducted') {
                    $t['deducted'] += (int) $r->deduct_minutes;
                }
            } elseif ($status === 'Absent') {
                $t['absent']++;
            }
            if (in_array($status, ['On leave', 'Half-day leave'], true)) {
                $t['leave'] += $status === 'On leave' ? 1 : 0.5;
            }
        }

        $base = $t['working'] - $t['leave'];
        $t['rate'] = $base > 0 ? (int) round(min($t['present'], $base) / $base * 100) : null;

        return ['rows' => $rows, 'totals' => $t];
    }
}
