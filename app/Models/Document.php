<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Document extends Model
{
    public const TYPES = ['Contract', 'Offer Letter', 'NDA', 'ID Copy', 'Certificate', 'Employee Information Form', 'Warning Letter', 'Other'];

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

    /** null = no expiry; 'expired' or 'soon' (within 60 days). */
    public function expiry(): ?string
    {
        if (! $this->expires_on) {
            return null;
        }
        if ($this->expires_on->lt(today())) {
            return 'expired';
        }

        return $this->expires_on->lte(today()->addDays(60)) ? 'soon' : null;
    }
}
