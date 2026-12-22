<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A written offer to a candidate: what they would join as, the pay and start date, and until when it stands. */
#[Fillable(['candidate_id', 'kind', 'months', 'level', 'start_on', 'salary_sen', 'team', 'valid_until', 'note', 'status', 'sent_by', 'sent_at', 'responded_at', 'response_note', 'employee_id'])]
class JobOffer extends Model
{
    protected function casts(): array
    {
        return ['start_on' => 'date', 'valid_until' => 'date', 'sent_at' => 'datetime', 'responded_at' => 'datetime'];
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'sent_by')->withoutGlobalScope('people');
    }

    public function isExpired(): bool
    {
        return $this->status === 'Sent' && $this->valid_until->lt(today());
    }

    public function rm(): string
    {
        return number_format($this->salary_sen / 100, 2);
    }

    public function badge(): string
    {
        return match (true) {
            $this->status === 'Accepted' => 'b-green', $this->status === 'Declined' => 'b-red', $this->status === 'Withdrawn' => 'b-grey',
            $this->isExpired() => 'b-red', default => 'b-amber',
        };
    }

    public function label(): string
    {
        return $this->isExpired() ? 'Expired' : ($this->status === 'Sent' ? 'Waiting For Reply' : $this->status);
    }
}
