<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['employee_id', 'status', 'completed_at'])]
class Onboarding extends Model
{
    /** The checklist every new joiner gets, in order. key => title */
    public const TASKS = [
        'contract' => 'Contract signed',
        'documents' => 'ID & documents collected',
        'form_sent' => 'Employee information form sent',
        'form_signed' => 'Employee information form signed',
        'laptop' => 'Laptop & accounts set up',
        'orientation' => 'Orientation & policies briefing',
        'buddy' => 'Introduced to team / buddy assigned',
    ];

    protected function casts(): array
    {
        return ['completed_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(OnboardingTask::class)->orderBy('sort');
    }
}
