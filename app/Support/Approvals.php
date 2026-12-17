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
    public const KINDS = ['Leave', 'Medical Certificate', 'Leave Notice', 'Claim', 'Opening', 'Offer', 'Probation', 'Interview', 'Pay Run'];

    /** @return Collection<int, array{key: string, kind: string, who: ?Employee, title: string, detail: string, at: ?\Carbon\CarbonInterface, url: string, bulk: bool, step: ?string}> */
    public static function for(Employee $me): Collection
    {
        $items = collect();

        foreach (LeaveRequest::with('employee')->where('status', 'Pending')->where('auto_recorded', false)->orderBy('id')->get() as $r) {
            if ($me->canApproveLeave($r->employee)) {
                $items->push(self::item("leave:{$r->id}", 'Leave', $r->employee, "{$r->type} leave · ".self::days($r->days), $r->from_on->format('j M y').($r->to_on->ne($r->from_on) ? ' – '.$r->to_on->format('j M y') : '').($r->reason ? ' · '.$r->reason : ''), $r->created_at, route('leave', ['tab' => 'approve']), true, 'Approve'));
            }
        }
        if ($me->isHr()) {
            foreach (LeaveRequest::with('employee')->where('type', 'Sick')->where('mc_status', 'Pending check')->whereNotIn('status', ['Rejected', 'Cancelled'])->orderBy('id')->get() as $r) {
                $items->push(self::item("mc:{$r->id}", 'Medical Certificate', $r->employee, 'MC to check · '.$r->code, $r->from_on->format('j M y').' · panel clinic and bears the name?', $r->created_at, route('leave', ['tab' => 'approve']), true, 'Verify'));
            }
        }
        if ($me->isGm() || $me->isHr()) {
            foreach (LeaveRequest::with(['employee', 'acknowledgedBy'])->where('auto_recorded', true)->whereDate('to_on', '>=', today())->orderBy('from_on')->get() as $r) {
                if (! $r->acknowledgedBy->contains('id', $me->id)) {
                    $items->push(self::item("notice:{$r->id}", 'Leave Notice', $r->employee, "Away {$r->from_on->format('j M y')}".($r->to_on->ne($r->from_on) ? ' – '.$r->to_on->format('j M y') : ''), 'The CEO recorded this leave. Acknowledge that you have seen it.', $r->created_at, route('leave', ['tab' => 'approve']), false, 'Acknowledge'));
                }
            }
        }
        foreach (Claim::with('employee')->whereIn('status', ['Pending Manager', 'Pending HR Check', 'Awaiting Payment'])->orderBy('id')->get() as $c) {
            if ($step = Claims::waitingFor($me, $c)) {
                // the HR check of dental and optical (original receipt) and every pay-out are decided one by one
                $items->push(self::item("claim:{$c->id}", 'Claim', $c->employee, "{$c->code} · {$c->type} · RM{$c->rm()}", $c->description, $c->created_at, route('claims', ['tab' => 'review']), $step !== 'Pay' && ! ($step === 'Check' && $c->isDental()), $step));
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
        $soon = today()->addDays(14);
        foreach (Employee::visibleTo($me)->with('department')->whereIn('status', [EmploymentStatus::Probation->value, EmploymentStatus::Intern->value, EmploymentStatus::PromotionProbation->value])->whereDate('period_end', '<=', $soon->format('Y-m-d'))->get() as $e) {
            if ($me->canDecideLifecycle($e)) {
                $items->push(self::item("probation:{$e->id}", 'Probation', $e, $e->status->value.' ends '.$e->period_end->format('j M y'), $e->period_end->lt(today()) ? 'Overdue: decide now' : 'Decide before it ends', $e->period_end, route('probation'), false, 'Decide'));
            }
        }
        foreach (Interview::with(['candidate', 'interviewers', 'scorecards'])->whereNull('result')->where('starts_at', '<=', now())->get() as $iv) {
            if ($iv->interviewers->contains('id', $me->id) && ! $iv->scorecards->contains('employee_id', $me->id)) {
                $items->push(self::item("interview:{$iv->id}", 'Interview', null, "Scorecard · {$iv->candidate->name}", 'Round '.$iv->round.' · '.$iv->starts_at->format('j M y'), $iv->starts_at, route('candidates.show', $iv->candidate->code), false, 'Score'));
            }
        }
        foreach (PayRun::where('status', 'Pending Approval')->get() as $run) {
            if (Payroll::canApprove($me, $run)) {
                $items->push(self::item("payrun:{$run->id}", 'Pay Run', null, 'Pay run · '.$run->label(), 'Waiting for your approval', $run->submitted_at, route('payroll.show', $run->month), false, 'Review'));
            }
        }

        return $items->values();
    }

    private static function item(string $key, string $kind, ?Employee $who, string $title, string $detail, $at, string $url, bool $bulk, ?string $step): array
    {
        return compact('key', 'kind', 'who', 'title', 'detail', 'at', 'url', 'bulk', 'step');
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
