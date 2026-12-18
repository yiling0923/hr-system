<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Claim extends Model
{
    public const TYPES = ['Travel & Transport', 'Meals & Entertainment', 'Dental & Optical', 'Office & Other'];

    public const DENTAL = 'Dental & Optical';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['receipt_on' => 'date:Y-m-d', 'manager_at' => 'datetime', 'checked_at' => 'datetime', 'paid_at' => 'datetime', 'rejected_at' => 'datetime', 'original_received' => 'boolean'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function managerBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'manager_by');
    }

    public function checkedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'checked_by');
    }

    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'paid_by');
    }

    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'rejected_by');
    }

    /** Status words shown on screen. */
    public function label(): string
    {
        return ['Pending Manager' => 'Awaiting Approval', 'Pending HR Check' => 'Awaiting HR Check', 'Awaiting Payment' => 'Approved — To Pay'][$this->status] ?? $this->status;
    }

    /** The story of this claim, built from what each step recorded, newest first. */
    public function history(): array
    {
        $ev = [[$this->created_at, $this->employee->name, 'Claim submitted']];
        if ($this->manager_at) {
            $ev[] = [$this->manager_at, $this->managerBy?->name ?? '—', 'Approved'];
        }
        if ($this->checked_at) {
            $ev[] = [$this->checked_at, $this->checkedBy?->name ?? '—', 'HR check passed — RM'.$this->rm($this->approved_sen).' approved'.($this->check_note ? ' ('.$this->check_note.')' : '')];
        }
        if ($this->paid_at) {
            $ev[] = [$this->paid_at, $this->paidBy?->name ?? '—', 'Paid · '.$this->payment_ref];
        }
        if ($this->rejected_at) {
            $ev[] = [$this->rejected_at, $this->rejectedBy?->name ?? '—', 'Rejected — '.$this->reject_reason];
        }
        if ($this->status === 'Withdrawn') {
            $ev[] = [$this->updated_at, $this->employee->name, 'Withdrawn by the employee'];
        }

        return array_reverse($ev);
    }

    public function isDental(): bool
    {
        return $this->type === self::DENTAL;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['Pending Manager', 'Pending HR Check', 'Awaiting Payment'], true);
    }

    /** Pending or paid: counts against a yearly limit. */
    public function counts(): bool
    {
        return in_array($this->status, ['Pending Manager', 'Pending HR Check', 'Awaiting Payment', 'Paid'], true);
    }

    public function badge(): string
    {
        return match ($this->status) {
            'Paid' => 'b-green', 'Awaiting Payment' => 'b-blue', 'Pending Manager', 'Pending HR Check' => 'b-amber', 'Rejected' => 'b-red', default => 'b-grey',
        };
    }

    public function rm(?int $sen = null): string
    {
        return number_format(($sen ?? $this->amount_sen) / 100, 2);
    }
}
