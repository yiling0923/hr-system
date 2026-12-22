<?php

namespace App\Support;

use App\Enums\CandidateStage;
use App\Enums\EmploymentStatus;
use App\Models\Candidate;
use App\Models\Claim;
use App\Models\Employee;
use App\Models\Interview;
use App\Models\JobOpening;
use App\Models\LeaveRequest;
use App\Models\PayRun;
use Illuminate\Support\Collection;

/**
 * Everything waiting for one person, in one list (docs/FLOW.md section 11).
 * Leave, medical certificates and the manager and HR-check stages of claims can be decided in bulk;
 * pay-outs, offers, openings, probation decisions, interviews and pay runs are decided one by one on their own page.
 */
class Approvals
{
    public const KINDS = ['Leave', 'Medical Certificate', 'Leave Notice', 'Claim', 'Opening', 'Offer', 'Probation', 'Interview', 'Pay Run', 'Exit'];

    /** @return Collection<int, array{key: string, kind: string, who: ?Employee, title: string, detail: string, at: ?\Carbon\CarbonInterface, url: string, bulk: bool, step: ?string}> */
    public static function for(Employee $me): Collection
    {
        $items = collect();

        foreach (LeaveRequest::with('employee')->where('status', 'Pending')->where('auto_recorded', false)->orderBy('id')->get() as $r) {
            if ($me->canDecideLeave($r)) {
                $items->push(self::item("leave:{$r->id}", 'Leave', $r->employee, "{$r->type} leave · ".self::days($r->days).($r->stage > 1 ? ' · 2nd approval' : ' · 1st approval'), $r->from_on->format('j M y').($r->to_on->ne($r->from_on) ? ' – '.$r->to_on->format('j M y') : '').($r->reason ? ' · '.$r->reasonTitle() : ''), $r->created_at, route('leave', ['tab' => 'approve']), true, 'Approve', $r->from_on));
            }
        }
        if ($me->isHr()) {
            foreach (LeaveRequest::with('employee')->where('type', 'Sick')->where('mc_status', 'Pending check')->whereNotIn('status', ['Rejected', 'Cancelled'])->orderBy('id')->get() as $r) {
                $items->push(self::item("mc:{$r->id}", 'Medical Certificate', $r->employee, 'MC to check · '.$r->code, $r->from_on->format('j M y').' · panel clinic and bears the name?', $r->created_at, route('leave', ['tab' => 'approve']), true, 'Verify', $r->from_on));
            }
        }
        if ($me->isGm() || $me->isHr()) {
            foreach (LeaveRequest::with(['employee', 'acknowledgedBy'])->where('auto_recorded', true)->whereDate('to_on', '>=', today())->orderBy('from_on')->get() as $r) {
                if (! $r->acknowledgedBy->contains('id', $me->id)) {
                    $items->push(self::item("notice:{$r->id}", 'Leave Notice', $r->employee, "Away {$r->from_on->format('j M y')}".($r->to_on->ne($r->from_on) ? ' – '.$r->to_on->format('j M y') : ''), 'The CEO recorded this leave. Acknowledge that you have seen it.', $r->created_at, route('leave', ['tab' => 'approve']), false, 'Acknowledge', $r->from_on));
                }
            }
        }
        foreach (Claim::with('employee')->whereIn('status', ['Pending Manager', 'Pending HR Check', 'Awaiting Payment'])->orderBy('id')->get() as $c) {
            if ($step = Claims::waitingFor($me, $c)) {
                // the HR check of dental and optical (original receipt) and every pay-out are decided one by one
                $items->push(self::item("claim:{$c->id}", 'Claim', $c->employee, "{$c->code} · {$c->type} · RM{$c->rm()}", \App\Support\Text::title($c->description), $c->created_at, route('claims', ['tab' => 'review', 'view' => $c->id]), $step !== 'Pay' && ! ($step === 'Check' && $c->isDental()), $step));
            }
        }
        if ($me->canDecideOpening()) {
            foreach (JobOpening::with('department')->where('status', JobOpening::PENDING)->get() as $o) {
                $items->push(self::item("opening:{$o->id}", 'Opening', null, "{$o->code} · {$o->title}", $o->department->name.' · headcount '.$o->headcount, $o->created_at, route('recruitment'), false, 'Decide'));
            }
        }
        foreach (Candidate::with('opening')->where('stage', CandidateStage::HireDecision)->get() as $c) {
            if ($me->canManageCandidate($c)) {
                $items->push(self::item("offer:{$c->id}", 'Offer', null, "{$c->name} · {$c->opening->title}", 'Ready for the hire decision', $c->updated_at, route('candidates.show', $c->code), false, 'Decide'));
            }
        }
        foreach (Candidate::with(['opening', 'offer'])->where('stage', CandidateStage::Offer)->get() as $c) {
            if ($c->offer && $c->offer->isExpired() && $me->canManageCandidate($c)) {
                $items->push(self::item("offerlate:{$c->id}", 'Offer', null, "{$c->name} · {$c->opening->title}", 'Offer ended '.$c->offer->valid_until->format('j M y').': follow up', $c->offer->valid_until, route('candidates.show', $c->code), false, 'Follow up', $c->offer->valid_until));
            }
        }
        $soon = today()->addDays(30);
        foreach (Employee::visibleTo($me)->with('department')->whereIn('status', [EmploymentStatus::Probation->value, EmploymentStatus::Intern->value, EmploymentStatus::PromotionProbation->value])->whereDate('period_end', '<=', $soon->format('Y-m-d'))->get() as $e) {
            if ($me->canDecideLifecycle($e)) {
                $items->push(self::item("probation:{$e->id}", 'Probation', $e, $e->status->value.' ends '.$e->period_end->format('j M y'), $e->period_end->lt(today()) ? 'Overdue: decide now' : 'Decide before it ends', $e->period_end, route('people.show', $e), false, 'Decide', $e->period_end));
            }
        }
        foreach (Interview::with(['candidate', 'interviewers', 'scorecards'])->whereNull('result')->where('starts_at', '<=', now())->get() as $iv) {
            if ($iv->interviewers->contains('id', $me->id) && ! $iv->scorecards->contains('employee_id', $me->id)) {
                $items->push(self::item("interview:{$iv->id}", 'Interview', null, "Scorecard · {$iv->candidate->name}", 'Round '.$iv->round.' · '.$iv->starts_at->format('j M y'), $iv->starts_at, route('candidates.show', $iv->candidate->code), false, 'Score', $iv->starts_at));
            }
        }
        foreach (PayRun::where('status', 'Pending Approval')->get() as $run) {
            if (Payroll::canApprove($me, $run)) {
                $items->push(self::item("payrun:{$run->id}", 'Pay Run', null, 'Pay run · '.$run->label(), 'Waiting for your approval', $run->submitted_at, route('payroll.show', $run->month), false, 'Review'));
            }
        }

        if ($me->isHr()) {
            // work permits and passports that end within 90 days (or already have)
            $limit = today()->addDays(self::EXPIRY_DAYS);
            foreach (Employee::active()->with('details')->whereHas('details', fn ($q) => $q->whereDate('permit_expires_on', '<=', $limit)->orWhereDate('passport_expires_on', '<=', $limit))->get() as $e) {
                foreach ([['permit_expires_on', 'Work permit', 'P'], ['passport_expires_on', 'Passport', 'S']] as [$f, $label, $k]) {
                    $d = $e->details->{$f};
                    if ($d && $d->lte($limit)) {
                        $items->push(self::item("expiry:{$e->id}{$k}", 'Expiry', $e, $label.' expires '.$d->format('j M y'), $d->isPast() ? 'Expired: renew it now' : 'Renew it before it expires', $d, route('people.show', $e), false, 'Renew', $d));
                    }
                }
            }
            foreach (Employee::where('status', EmploymentStatus::Exited->value)->whereHas('exit', fn ($q) => $q->where('status', 'Open'))->get() as $e) {
                $items->push(self::item("exit:{$e->id}", 'Exit', $e, $e->name, 'Exit checklist still open', $e->last_working_day, route('onboarding', ['tab' => 'exit', 'focus' => $e->code]), false, 'Open', $e->last_working_day));
            }
        }

        return $items->values();
    }

    /** The inbox chip each kind belongs to. */
    public const GROUPS = ['Leave' => 'Leave', 'Medical Certificate' => 'Leave', 'Opening' => 'Hiring', 'Offer' => 'Hiring', 'Probation' => 'Probation & Interns', 'Interview' => 'Interviews', 'Claim' => 'Claims', 'Pay Run' => 'Payroll', 'Leave Notice' => 'Notices', 'Exit' => 'Notices', 'Expiry' => 'Expiry'];

    /** How many days ahead a work permit or passport expiry is raised. */
    public const EXPIRY_DAYS = 90;

    private static function item(string $key, string $kind, ?Employee $who, string $title, string $detail, $at, string $url, bool $bulk, ?string $step, $due = null): array
    {
        $group = self::GROUPS[$kind] ?? $kind;
        [$id] = [strtoupper(str_replace(':', '-', $key))];
        $need = match ($kind) {
            'Medical Certificate' => ['Verify', 'b-amber'],
            'Leave Notice' => ['For Information', 'b-grey'],
            'Probation' => ['Decision', 'b-orange'],
            'Exit' => ['Reminder', 'b-red'],
            'Expiry' => ['Renew', 'b-red'],
            'Interview' => ['Scorecard', 'b-teal'],
            'Claim' => match ($step) { 'Check' => ['HR Check', 'b-orange'], 'Pay' => ['To Pay', 'b-blue'], default => ['Approval', 'b-amber'] },
            default => ['Approval', 'b-amber'],
        };
        $when = null;
        if ($due) {
            $d = (int) today()->diffInDays($due->copy()->startOfDay(), false);
            $verb = match ($kind) { 'Probation' => 'Ends', 'Expiry' => 'Expires', default => 'Starts' };
            $when = $d < 0 ? [($kind === 'Expiry' ? 'Expired '.(-$d).'d ago' : 'Overdue '.(-$d).'d'), 'b-red'] : ($d === 0 ? [$verb.' Today', 'b-red'] : [$verb.' In '.$d.' '.($d === 1 ? 'Day' : 'Days'), $kind === 'Expiry' ? ($d <= 30 ? 'b-red' : ($d <= 60 ? 'b-orange' : 'b-amber')) : ($d <= 14 ? 'b-amber' : 'b-blue')]);
        }

        if ($kind === 'Exit' && $due) {
            $when = ['Left '.$due->format('j M y'), 'b-red'];
        }

        return compact('key', 'kind', 'who', 'title', 'detail', 'at', 'url', 'bulk', 'step', 'group', 'id', 'need', 'when', 'due');
    }

    private static function days(float $d): string
    {
        return rtrim(rtrim(number_format($d, 1), '0'), '.').($d == 1.0 ? ' day' : ' days');
    }

    public static function count(Employee $me): int
    {
        return self::for($me)->count();
    }
}
