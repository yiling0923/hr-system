<?php

namespace App\Support;

use App\Enums\EmploymentStatus as S;
use App\Enums\Level;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeExit;
use App\Models\EmployeeHistory;
use App\Models\ProbationExtension;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Probation, internship, promotion and exit rules (docs/FLOW.md sections 3 and 9).
 * Every method records the change in the audit history and on the person's job history.
 */
class Lifecycle
{
    /** Levels one can be promoted to from $from: Head of Dept goes to GM only; everyone else up to Head of Dept. Interns are converted, not promoted. */
    public static function promotionOptions(Level $from): array
    {
        return match (true) {
            $from === Level::Head => [Level::Gm],
            in_array($from, [Level::Ceo, Level::Gm, Level::Intern], true) => [],
            default => array_values(array_filter(Level::cases(), fn (Level $l) => $l->rank() >= Level::Head->rank() && $l->rank() < $from->rank())),
        };
    }

    private static function fail(string $msg): never
    {
        throw ValidationException::withMessages(['lifecycle' => $msg]);
    }

    private static function note(Employee $e, string $kind, string $text, ?Employee $actor): void
    {
        EmployeeHistory::create(['employee_id' => $e->id, 'kind' => $kind, 'text' => $text, 'effective_on' => today(), 'actor_id' => $actor?->id]);
    }

    /**
     * An optional new monthly salary that goes with a decision (convert, confirm, promote). Only HR, the GM and the CEO may set it, and only
     * for people whose pay they may see. Returns the old salary in sen when it changed, else null. History and audit entries are written.
     */
    private static function salaryChange(Employee $e, ?string $rm, Employee $actor, string $why): ?int
    {
        $rm = trim((string) $rm);
        if ($rm === '') {
            return null;
        }
        if (! ($actor->seesAll() && $actor->canSeeSensitive($e))) {
            self::fail('Only HR, the GM or the CEO can set a salary.');
        }
        if (! preg_match('/^\d{1,7}(\.\d{1,2})?$/', $rm) || (float) $rm <= 0) {
            self::fail('Enter the new monthly salary in numbers only, more than 0, e.g. 3500.');
        }
        $new = (int) round(((float) $rm) * 100);
        $old = (int) $e->salary_sen;
        if ($new === $old) {
            return null;
        }
        $e->update(['salary_sen' => $new]);
        self::note($e, 'salary', 'Salary RM '.number_format($old / 100, 2).' → RM '.number_format($new / 100, 2).' ('.$why.')', $actor);
        Audit::record('Salary Changed', $e->name, 'Salary changed with the decision: '.$why, $e, ['salary_sen' => '(changed)'], ['salary_sen' => '(changed)'], $actor);

        return $old;
    }

    // ---- probation ----

    public static function confirm(Employee $e, Employee $actor, ?string $newSalary = null): void
    {
        if (! in_array($e->status, [S::Probation, S::PromotionProbation], true)) {
            self::fail('Only someone on probation can be confirmed.');
        }
        DB::transaction(function () use ($e, $actor, $newSalary) {
            $promo = $e->status === S::PromotionProbation;
            $e->update(['status' => S::Active, 'prev_level' => null, 'promotion_snapshot' => null]);
            self::salaryChange($e, $newSalary, $actor, $promo ? 'promotion confirmed' : 'probation confirmed');
            self::note($e, 'confirm', $promo ? "Promotion to {$e->level->value} confirmed" : 'Probation passed: confirmed', $actor);
            Audit::record($promo ? 'Promotion Confirmed' : 'Probation Confirmed', $e->name, $e->level->value.', now Active', $e, null, null, $actor);
        });
    }

    public static function extend(Employee $e, int $months, string $reason, Employee $actor): void
    {
        if (! in_array($e->status, [S::Probation, S::PromotionProbation], true) || ! $e->period_end) {
            self::fail('Only a probation period can be extended.');
        }
        if ($months < 1 || $months > 3) {
            self::fail('Extend by 1 to 3 months.');
        }
        DB::transaction(function () use ($e, $months, $reason, $actor) {
            $from = $e->period_end;
            $to = $from->copy()->addMonths($months);
            ProbationExtension::create(['employee_id' => $e->id, 'from_on' => $from, 'to_on' => $to, 'months' => $months, 'reason' => $reason, 'decided_by' => $actor->id]);
            $e->update(['period_end' => $to]);
            self::note($e, 'extend', "Probation extended by {$months} month".($months > 1 ? 's' : '').' to '.$to->format('j M y'), $actor);
            Audit::record('Probation Extended', $e->name, "+{$months} month".($months > 1 ? 's' : '').' to '.$to->format('j M y').'. Reason: '.$reason, $e, null, null, $actor);
        });
    }

    /** Probation not passed: they leave (exit flow). A failed promotion is undone instead, and they stay. */
    public static function notPassed(Employee $e, ?string $lastDay, Employee $actor): void
    {
        if ($e->status === S::PromotionProbation) {
            self::revertPromotion($e, $actor);

            return;
        }
        if ($e->status !== S::Probation) {
            self::fail('Only someone on probation can be marked not passed.');
        }
        self::startExit($e, 'Probation not passed', $lastDay ?? today()->addDays(14)->format('Y-m-d'), $actor);
    }

    // ---- internship ----

    /** Convert an intern to probation: they stay in the company. */
    public static function convertIntern(Employee $e, Level $level, Employee $actor, ?int $months = null, ?string $newSalary = null): void
    {
        if ($e->status !== S::Intern) {
            self::fail('Only an intern can be converted to probation.');
        }
        if (! in_array($level, [Level::Junior1, Level::Junior2, Level::Senior1], true)) {
            self::fail('Choose Junior 1, Junior 2 or Senior 1.');
        }
        $months ??= (int) config('hr.probation_months');
        if (! in_array($months, [1, 2, 3, 6], true)) {
            self::fail('Probation is 1, 2, 3 or 6 months.');
        }
        DB::transaction(function () use ($e, $level, $actor, $months, $newSalary) {
            self::salaryChange($e, $newSalary, $actor, 'internship converted to probation');
            $e->update(['status' => S::Probation, 'level' => $level, 'probation_months' => $months, 'period_start' => today(), 'period_end' => today()->addMonths($months)]);
            self::note($e, 'convert', "Internship converted to probation as {$level->value} ({$months} months)", $actor);
            Audit::record('Intern Converted', $e->name, "Now {$level->value} on {$months}-month probation", $e, null, null, $actor);
        });
    }

    public static function endInternship(Employee $e, string $lastDay, Employee $actor): void
    {
        if ($e->status !== S::Intern) {
            self::fail('Only an intern can have the internship ended.');
        }
        self::startExit($e, 'Internship ended', $lastDay, $actor);
    }

    // ---- promotion ----

    public static function promote(Employee $e, Level $new, int $months, Employee $actor, ?string $newSalary = null): void
    {
        if ($e->status !== S::Active) {
            self::fail('Only someone who is confirmed and active can be promoted.');
        }
        if (! in_array($new, self::promotionOptions($e->level), true)) {
            self::fail("{$e->level->value} cannot be promoted to {$new->value}.");
        }
        if (! in_array($months, [2, 3, 6], true)) {
            self::fail('Promotion probation is 2, 3 or 6 months.');
        }
        $dept = $e->department;
        if ($new === Level::Head && $dept->head_employee_id && $dept->head_employee_id !== $e->id) {
            self::fail("{$dept->name} already has a Head of Department.");
        }

        DB::transaction(function () use ($e, $new, $months, $actor, $dept, $newSalary) {
            $old = $e->level;
            $snap = ['department_id' => $e->department_id, 'manager_id' => $e->manager_id, 'team' => $e->team, 'head_of' => $e->level === Level::Head ? $e->department_id : null, 'moved_reports' => []];
            $org = '';
            $update = ['level' => $new, 'status' => S::PromotionProbation, 'prev_level' => $old->value, 'period_start' => today(), 'period_end' => today()->addMonths($months), 'probation_months' => $months];

            if ($new === Level::Gm) {
                $ceo = Employee::where('level', Level::Ceo->value)->first();
                $exec = Department::where('code', 'EXEC')->first();
                $reports = Employee::where('manager_id', $e->id)->where('id', '!=', $e->id)->where('status', '!=', S::Exited->value)->get();
                foreach ($reports as $r) {
                    $r->update(['manager_id' => $e->manager_id]);
                }
                $snap['moved_reports'] = $reports->pluck('id')->all();
                if ($dept->head_employee_id === $e->id) {
                    $dept->update(['head_employee_id' => null]);
                }
                $update += ['manager_id' => $ceo?->id, 'department_id' => $exec?->id ?? $e->department_id, 'team' => null];
                $org = '; joined the Executive team under '.($ceo?->name ?? 'the CEO').($reports->count() ? ', '.$reports->count().' direct report'.($reports->count() > 1 ? 's' : '').' moved to '.($e->manager?->name ?? 'the GM') : '');
            } elseif ($new === Level::Head) {
                $gm = Employee::where('level', Level::Gm->value)->where('id', '!=', $e->id)->first() ?? Employee::where('level', Level::Ceo->value)->first();
                $dept->update(['head_employee_id' => $e->id]);
                $update += ['manager_id' => $gm?->id];
                $org = '; now Head of '.$dept->name;
            }

            $before = self::salaryChange($e, $newSalary, $actor, 'promotion to '.$new->value);
            if ($before !== null) {
                $snap['salary_before'] = $before;   // put back if the promotion is not passed
            }
            $e->update($update + ['promotion_snapshot' => $snap]);
            self::note($e, 'promote', "Promoted {$old->value} → {$new->value} on {$months}-month probation{$org}", $actor);
            Audit::record('Promoted (On Probation)', $e->name, "{$old->value} → {$new->value}, probation until ".today()->addMonths($months)->format('j M y').$org, $e, null, null, $actor);
        });
    }

    /** A failed promotion: level, department, manager, team and the department Head are put back. The person stays in the company. */
    public static function revertPromotion(Employee $e, Employee $actor): void
    {
        if ($e->status !== S::PromotionProbation || ! $e->prev_level) {
            self::fail('This person is not on promotion probation.');
        }
        DB::transaction(function () use ($e, $actor) {
            $snap = $e->promotion_snapshot ?? [];
            $failed = $e->level;
            $back = Level::from($e->prev_level);

            // the department Head seat: clear it if the failed promotion made them Head, restore it if they were Head and became GM
            Department::where('head_employee_id', $e->id)->update(['head_employee_id' => null]);
            if (! empty($snap['head_of'])) {
                Department::whereKey($snap['head_of'])->update(['head_employee_id' => $e->id]);
            }
            // reports moved up when they became GM go back to them, if they still report to the manager they were moved to
            foreach ($snap['moved_reports'] ?? [] as $id) {
                Employee::whereKey($id)->where('manager_id', $snap['manager_id'] ?? null)->where('status', '!=', S::Exited->value)->update(['manager_id' => $e->id]);
            }
            $e->update([
                'level' => $back, 'status' => S::Active, 'department_id' => $snap['department_id'] ?? $e->department_id, 'manager_id' => $snap['manager_id'] ?? $e->manager_id,
                'team' => $snap['team'] ?? $e->team, 'prev_level' => null, 'promotion_snapshot' => null,
            ]);
            if (isset($snap['salary_before'])) {
                $cur = (int) $e->salary_sen;
                $e->update(['salary_sen' => (int) $snap['salary_before']]);
                self::note($e, 'salary', 'Salary RM '.number_format($cur / 100, 2).' → RM '.number_format($snap['salary_before'] / 100, 2).' (promotion not passed)', $actor);
            }
            self::note($e, 'promotion failed', "Promotion to {$failed->value} not passed: back to {$back->value}", $actor);
            Audit::record('Promotion Not Passed', $e->name, "Back to {$back->value}; department, manager and team put back", $e, null, null, $actor);
        });
    }

    // ---- exits ----

    public static function startExit(Employee $e, string $reason, string $lastDay, Employee $actor): EmployeeExit
    {
        if (in_array($e->status, [S::Exiting, S::Exited], true)) {
            self::fail('This person is already leaving.');
        }
        if (! in_array($reason, EmployeeExit::REASONS, true)) {
            self::fail('Choose a reason.');
        }
        $last = \Carbon\CarbonImmutable::parse($lastDay);
        if ($last->lt(today())) {
            self::fail('The last working day cannot be in the past.');
        }

        return DB::transaction(function () use ($e, $reason, $last, $actor) {
            $e->update(['prev_status' => $e->status->value, 'status' => S::Exiting, 'last_working_day' => $last]);
            $exit = EmployeeExit::create(['employee_id' => $e->id, 'reason' => $reason, 'last_working_day' => $last, 'status' => 'Open', 'started_by' => $actor->id]);
            foreach (EmployeeExit::TASKS as $i => $title) {
                $exit->tasks()->create(['sort' => $i + 1, 'title' => $title]);
            }
            self::note($e, 'exit', "Exit started: {$reason}, last day ".$last->format('j M y'), $actor);
            Audit::record('Exit Started', $e->name, "{$reason}; last working day ".$last->format('j M y'), $e, null, null, $actor);

            return $exit;
        });
    }

    public static function cancelExit(Employee $e, Employee $actor): void
    {
        if ($e->status !== S::Exiting || ! $e->exit || $e->exit->status !== 'Open') {
            self::fail('There is no exit to cancel.');
        }
        DB::transaction(function () use ($e, $actor) {
            $e->update(['status' => S::from($e->prev_status ?: 'Active'), 'last_working_day' => null, 'prev_status' => null]);
            $e->exit->update(['status' => 'Cancelled']);
            self::note($e, 'exit cancelled', 'Exit cancelled', $actor);
            Audit::record('Exit Cancelled', $e->name, null, $e, null, null, $actor);
        });
    }

    /**
     * After the last working day a leaver drops off the org chart and their direct reports move to the leaver's manager.
     * Safe to run any number of times (a daily schedule and the dashboard both call it).
     *
     * @return int how many people were moved to Exited
     */
    public static function processExits(): int
    {
        $n = 0;
        $due = Employee::where('status', S::Exiting->value)->whereDate('last_working_day', '<', today())->get();
        foreach ($due as $e) {
            DB::transaction(function () use ($e) {
                $boss = $e->manager_id ?? Employee::where('level', Level::Gm->value)->value('id');
                Employee::where('manager_id', $e->id)->where('status', '!=', S::Exited->value)->update(['manager_id' => $boss]);
                Department::where('head_employee_id', $e->id)->update(['head_employee_id' => null]);
                $e->update(['status' => S::Exited]);
                self::note($e, 'exited', 'Left the company', null);
                Audit::record('Left The Company', $e->name, 'After the last working day; direct reports moved to '.(Employee::find($boss)?->name ?? 'the GM'), $e, null, null, null, true);
            });
            $n++;
        }

        return $n;
    }

    /**
     * The lifecycle strip on a profile: what has happened (from the job history), then what comes next.
     *
     * @return list<array{t: string, s: string, st: string}> st: d = done, x = bad, c = current, '' = still to come
     */
    public static function steps(Employee $e): array
    {
        $steps = [];
        $map = [['/^Internship ended/', 'Converted To Probation'], ['/^Probation extended/', 'Extended'], ['/Probation passed|Promotion confirmed|Promotion to .* confirmed/', 'Confirmed'], ['/^Promoted/', 'Promoted'], ['/not passed/i', 'Not Passed'], ['/^Exit started/', 'Exit Started'], ['/^Exit completed/', 'Exited']];
        foreach ($e->history()->orderBy('effective_on')->orderBy('id')->get() as $i => $h) {
            if ($i === 0) {
                $steps[] = ['t' => 'Joined', 's' => $h->effective_on->format('j M y').' · '.\Illuminate\Support\Str::limit(preg_replace(['/^Joined (as )?/', '/^Hired from recruitment \(.*?\) as /'], '', $h->text), 28), 'st' => 'd'];

                continue;
            }
            $label = null;
            foreach ($map as [$re, $name]) {
                if (preg_match($re, $h->text)) {
                    $label = $name;
                    break;
                }
            }
            if ($h->kind === 'salary') {
                continue;
            }
            $steps[] = ['t' => $label ?? \Illuminate\Support\Str::limit($h->text, 24), 's' => $h->effective_on->format('j M y'), 'st' => preg_match('/Exit started|not passed/i', $h->text) ? 'x' : 'd'];
        }
        $left = $e->period_end ? (int) today()->diffInDays($e->period_end, false) : 0;
        $due = $e->period_end ? ('ends '.$e->period_end->format('j M y').' · '.($left < 0 ? 'overdue '.(-$left).'d' : $left.' days left')) : '';
        $v = $e->status->value;
        if ($v === 'Intern') {
            array_push($steps, ['t' => 'Internship Ends', 's' => $due, 'st' => 'c'], ['t' => 'Probation', 's' => 'next step', 'st' => ''], ['t' => 'Confirmed', 's' => 'after probation', 'st' => '']);
        } elseif ($v === 'Probation') {
            array_push($steps, ['t' => 'Probation Review', 's' => $due, 'st' => 'c'], ['t' => 'Confirmed', 's' => 'pending decision', 'st' => '']);
        } elseif ($v === 'Promotion probation') {
            array_push($steps, ['t' => 'Promotion Review', 's' => $due, 'st' => 'c'], ['t' => 'Confirmed', 's' => 'as '.$e->level->value, 'st' => '']);
        } elseif ($v === 'Active') {
            $steps[] = ['t' => 'Active', 's' => 'Permanent employee', 'st' => 'c'];
        } elseif ($v === 'Exiting') {
            array_push($steps, ['t' => 'Exit Checklist', 's' => 'in progress', 'st' => 'c'], ['t' => 'Exited', 's' => 'record kept', 'st' => '']);
        }

        return $steps;
    }
}
