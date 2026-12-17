<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Employee;
use Illuminate\Support\Facades\Auth;

class Audit
{
    /**
     * Write one line to the audit history.
     *
     * @param  string  $action  Short name, e.g. "Signed in"
     * @param  string|null  $target  What it was done to, e.g. "LN-011" or "All Records"
     * @param  Employee|null  $about  The person the entry is about (they can see it too)
     */
    public static function record(string $action, ?string $target = null, ?string $detail = null, ?Employee $about = null, ?array $old = null, ?array $new = null, ?Employee $actor = null, bool $asSystem = false): AuditLog
    {
        $actor ??= $asSystem ? null : Auth::user()?->employee;

        return AuditLog::create([
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'System',
            'actor_role' => $actor ? $actor->roleLabel() : 'System',
            'action' => $action,
            'target' => $target,
            'employee_id' => $about?->id,
            'detail' => $detail,
            'old_values' => $old,
            'new_values' => $new,
        ]);
    }
}
