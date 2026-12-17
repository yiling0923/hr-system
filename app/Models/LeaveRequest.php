<?php

namespace App\Models;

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
            'mc_panel' => 'boolean', 'mc_bears_name' => 'boolean', 'mc_checked_at' => 'datetime',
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
