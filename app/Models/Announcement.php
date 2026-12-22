<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A short notice from HR (office closed, new policy) for everyone, or for one department, with a read tick per person. */
#[Fillable(['title', 'body', 'department_id', 'important', 'show_until', 'created_by', 'removed_at', 'file_path', 'file_name'])]
class Announcement extends Model
{
    protected function casts(): array
    {
        return ['important' => 'boolean', 'show_until' => 'date', 'removed_at' => 'datetime'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by')->withoutGlobalScope('people');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function reads(): HasMany
    {
        return $this->hasMany(AnnouncementRead::class);
    }

    /** Not removed (a removed notice stays in the database, but nobody sees it). */
    public function scopeLive(Builder $q): Builder
    {
        return $q->whereNull('removed_at');
    }

    /** Still being shown: no end date, or the end date has not passed. */
    public function scopeCurrent(Builder $q): Builder
    {
        return $q->live()->where(fn ($w) => $w->whereNull('show_until')->orWhereDate('show_until', '>=', today()));
    }

    /** Notices meant for this person: everyone, or their department. */
    public function scopeFor(Builder $q, Employee $e): Builder
    {
        return $q->where(fn ($w) => $w->whereNull('department_id')->orWhere('department_id', $e->department_id));
    }

    public function isCurrent(): bool
    {
        return $this->removed_at === null && ($this->show_until === null || $this->show_until->gte(today()));
    }

    /** The people this notice is for (active staff, not the system admins). */
    public function audience(): Builder
    {
        return Employee::active()->where('is_system', false)->when($this->department_id, fn ($q) => $q->where('department_id', $this->department_id));
    }
}
