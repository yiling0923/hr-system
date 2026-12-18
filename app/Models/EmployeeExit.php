<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeeExit extends Model
{
    protected $table = 'exits';

    protected $guarded = [];

    public const TASKS = ['Resignation / decision letter filed', 'Handover completed', 'Laptop & access card returned', 'Accounts disabled', 'Exit interview done', 'Final settlement paid'];

    public const REASONS = ['Resignation', 'Internship ended', 'Probation not passed', 'Termination', 'End of contract', 'Other'];

    protected function casts(): array
    {
        return ['last_working_day' => 'date', 'completed_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ExitTask::class, 'exit_id')->orderBy('sort');
    }
}
