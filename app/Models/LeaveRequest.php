<?php

namespace App\Models;

use App\Support\Leave;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class LeaveRequest extends Model
{
    public const TYPES = ['Annual', 'Sick', 'Unpaid', 'Other', 'Birthday'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'from_on' => 'date:Y-m-d', 'to_on' => 'date:Y-m-d', 'days' => 'float', 'decided_at' => 'datetime', 'auto_recorded' => 'boolean',
            'mc_panel' => 'boolean', 'mc_bears_name' => 'boolean', 'mc_checked_at' => 'datetime', 'first_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'decided_by');
    }

    public function firstApprover(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'first_by');
    }

    /** Who decides the first step for this person: their Head of Department, else the GM (the CEO for the GM). */
    public function firstStepRole(): string
    {
        $e = $this->employee;
        if ($e->isGm()) {
            return 'CEO';
        }

        return \App\Support\Permissions::hasOwnHead($e) ? 'HOD' : 'GM';
    }

    /** The status as shown to people: a pending request says who it is waiting for. */
    public function label(): string
    {
        if ($this->status !== 'Pending') {
            return $this->status;
        }

        return $this->stage <= 1 ? 'Awaiting '.$this->firstStepRole() : 'Awaiting '.($this->employee->isHr() ? 'GM' : 'HR');
    }

    /**
     * Who approves, for the Approvals column: the person's superior (Head of Department, or the GM) and where it stands.
     * One line: [name, state] with state done, wait, no or skip.
     *
     * @return list<array{0: string, 1: string}>
     */
    public function approvalSteps(): array
    {
        $first = $this->firstApprover?->name ?? Leave::firstApproverName($this->employee);
        if ($this->status === 'Rejected') {
            return [[$this->decider?->name ?? $first, 'no']];
        }
        if ($this->status === 'Cancelled') {
            return [['Cancelled', 'skip']];
        }

        return [[$first, ($this->status === 'Approved' || $this->stage > 1) ? 'done' : 'wait']];
    }

    /** The reason as shown on screen, in Title Case (what was typed is kept as it was). */
    public function reasonTitle(): string
    {
        return $this->reason ? mb_convert_case(trim($this->reason), MB_CASE_TITLE, 'UTF-8') : '';
    }

    public function acknowledgedBy(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'leave_acknowledgements')->withPivot('acknowledged_at');
    }

    public function badge(): string
    {
        return match ($this->status) {
            'Approved' => 'b-green', 'Pending' => 'b-amber', 'Rejected' => 'b-red', default => 'b-grey',
        };
    }

    public function covers($date): bool
    {
        $d = \Carbon\CarbonImmutable::parse($date)->startOfDay();

        return $this->from_on->lte($d) && $this->to_on->gte($d);
    }

    /** Pending or approved: it uses up balance and blocks the dates. */
    public function isLive(): bool
    {
        return in_array($this->status, ['Pending', 'Approved'], true);
    }
}
