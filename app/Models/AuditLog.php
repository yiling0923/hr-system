<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * The audit history. Append-only: rows can be inserted, never changed or removed.
 * (On MySQL the app's database user should also have no UPDATE or DELETE permission on this table.)
 */
#[Fillable(['actor_id', 'actor_name', 'actor_role', 'action', 'target', 'employee_id', 'detail', 'old_values', 'new_values', 'outcome', 'error', 'url', 'ip'])]
class AuditLog extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'old_values' => 'array', 'new_values' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('The audit history cannot be edited.'));
        static::deleting(fn () => throw new LogicException('The audit history cannot be deleted.'));
    }

    public function failed(): bool
    {
        return $this->outcome === 'Failed';
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'actor_id')->withoutGlobalScope('people');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    /** Entries a person may see: everything for CEO, GM and HR; everyone else only entries about their own record. */
    public function scopeVisibleTo($q, Employee $viewer)
    {
        return $viewer->seesAll() ? $q : $q->where('employee_id', $viewer->id);
    }
}
