<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'title', 'department_id', 'level', 'headcount', 'manager_id', 'status', 'requested_by', 'decided_by', 'decided_at', 'decision_note'])]
class JobOpening extends Model
{
    public const PENDING = 'Pending approval';

    public const OPEN = 'Open';

    public const FILLED = 'Filled';

    public const CLOSED = 'Closed';

    public const REJECTED = 'Rejected';

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'manager_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'requested_by');
    }

    public function candidates(): HasMany
    {
        return $this->hasMany(Candidate::class);
    }

    public function hiredCount(): int
    {
        return $this->candidates()->where('stage', 'Hired')->count();
    }

    public function badge(): string
    {
        return match ($this->status) {
            self::OPEN => 'b-green', self::PENDING => 'b-amber', self::REJECTED => 'b-red', self::FILLED => 'b-blue', self::CLOSED => 'b-purple', default => 'b-grey',
        };
    }

    public function label(): string
    {
        return $this->title.' · '.$this->department->name;
    }
}
