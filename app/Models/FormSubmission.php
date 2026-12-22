<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FormSubmission extends Model
{
    protected $guarded = [];

    /** The private link, known only at the moment it is made (only a hash is stored). */
    public ?string $url = null;

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'expires_at' => 'datetime', 'signed_at' => 'datetime', 'sent_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** The person can still type: the link is live and the form has not been handed in. */
    public function isOpen(): bool
    {
        return in_array($this->status, ['Sent', 'Draft', 'Returned'], true) && $this->expires_at->isFuture();
    }

    public function badge(): string
    {
        return match ($this->status) {
            'Submitted' => 'b-blue', 'Sent' => 'b-blue', 'Accepted' => 'b-green', 'Returned' => 'b-amber', 'Draft' => 'b-amber', 'Cancelled' => 'b-grey', default => 'b-grey',
        };
    }

    public function label(): string
    {
        return match ($this->status) {
            'Sent' => 'Link Sent', 'Draft' => 'Draft Saved', 'Submitted' => 'Submitted — Review', 'Returned' => 'Returned To Employee', default => $this->status,
        };
    }
}
