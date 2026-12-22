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
    public static function record(string $action, ?string $target = null, ?string $detail = null, ?Employee $about = null, ?array $old = null, ?array $new = null, ?Employee $actor = null, bool $asSystem = false, string $outcome = 'Success', ?string $error = null): AuditLog
    {
        $web = ! app()->runningInConsole() || app()->runningUnitTests();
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
            'outcome' => $outcome,
            'error' => $error !== null ? mb_substr($error, 0, 2000) : null,
            'url' => $web ? mb_substr(request()->method().' '.request()->path(), 0, 250) : null,
            'ip' => $web ? request()->ip() : null,
        ]);
    }

    /** Write a line for something that went wrong or was refused (shown as Failed). Never throws: the audit must not break the page. */
    public static function failure(string $action, ?string $target, string $error, ?string $detail = null, ?Employee $about = null, ?Employee $actor = null): ?AuditLog
    {
        try {
            return self::record($action, $target, $detail, $about, actor: $actor, outcome: 'Failed', error: $error);
        } catch (\Throwable) {
            return null;
        }
    }
}
