<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['candidate_id', 'kind', 'intern_months', 'start_on', 'salary_sen', 'team', 'decided_by', 'employee_id'])]
class HireDecision extends Model
{
    protected function casts(): array
    {
        return ['start_on' => 'date'];
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'decided_by');
    }
}
