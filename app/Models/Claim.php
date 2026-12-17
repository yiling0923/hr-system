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
