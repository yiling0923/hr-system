<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Document extends Model
{
    public const TYPES = ['Contract', 'Offer Letter', 'NDA', 'ID Copy', 'Certificate', 'Employee Information Form', 'Warning Letter', 'Work Permit', 'Other'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['expires_on' => 'date:Y-m-d'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'uploaded_by');
    }

    public function daysLeft(): ?int
    {
        return $this->expires_on ? (int) today()->diffInDays($this->expires_on, false) : null;
    }

    public function fileId(): string
    {
        return 'DOC-'.str_pad((string) $this->id, 3, '0', STR_PAD_LEFT);
    }

    /** null = no expiry or far away; 'expired' or 'soon' (within 30 days). */
    public function expiry(): ?string
    {
        if (! $this->expires_on) {
            return null;
        }
        if ($this->expires_on->lt(today())) {
            return 'expired';
        }

        return $this->expires_on->lte(today()->addDays(30)) ? 'soon' : null;
    }
}
