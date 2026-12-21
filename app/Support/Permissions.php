<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\Setting;

/**
 * Who may do the main things. Each rule lists the roles that may do it; the Permissions page edits the lists.
 * Fixed protections stay in code and cannot be switched off: nobody decides about themselves, the GM never sees the CEO's pay,
 * a system administrator can always do everything (so nobody can lock the system).
 */
class Permissions
{
    public const ROLES = ['manager' => 'Direct Manager', 'head' => 'Head Of Dept', 'gm' => 'GM', 'ceo' => 'CEO', 'hr' => 'HR', 'staff' => 'Staff'];

    /** key => [label, help, roles that make sense, default roles] */
    public const RULES = [
        'leave.approve1' => ['Approve Leave: First Step', 'The Head of the person\'s department approves first. If the department has no Head, the GM does (the CEO for the GM\'s own leave).', ['head', 'gm', 'ceo'], ['head', 'gm']],
        'leave.approve2' => ['Approve Leave: Second Step', 'HR approves last, after the first approval. (The GM or CEO for HR\'s own leave.) Nobody approves both steps.', ['hr', 'gm', 'ceo'], ['hr']],
        'claim.approve' => ['Approve Claims (First Step)', 'First approval of a claim. HR checks and pays it afterwards.', ['manager', 'head', 'gm', 'ceo'], ['manager', 'head', 'gm', 'ceo']],
        'opening.raise' => ['Request A Job Opening', 'Ask for a new opening. A Head can only ask for their own department.', ['head', 'gm', 'ceo', 'hr', 'staff'], ['head', 'hr']],
        'opening.decide' => ['Approve A Job Opening', 'Say yes or no to an opening that was requested.', ['gm', 'ceo', 'hr'], ['gm', 'ceo']],
        'lifecycle.decide' => ['Probation, Confirm And Exit Decisions', 'Confirm, extend or end probation and internships, and start an exit. A Head can only decide for their own department.', ['head', 'gm', 'ceo', 'hr'], ['head', 'gm', 'ceo', 'hr']],
        'promote' => ['Promote Someone', 'Promote or demote a person.', ['gm', 'ceo', 'hr'], ['gm', 'ceo', 'hr']],
        'payroll.approve' => ['Approve A Pay Run', 'Approve or send back a pay run that HR submitted.', ['gm', 'ceo', 'hr'], ['gm', 'ceo']],
        'holidays.manage' => ['Manage Public Holidays', 'Add, edit or remove public holidays.', ['gm', 'ceo', 'hr', 'staff'], ['gm', 'ceo', 'hr']],
        'admin.open' => ['Open Permissions And Settings', 'See and change this page and the Settings page. System administrators can always open them.', ['head', 'gm', 'ceo', 'hr', 'staff'], ['head', 'gm', 'ceo', 'hr']],
    ];

    /** Rules that are fixed in code, shown on the page so everyone knows. */
    public const LOCKED = [
        'Nobody can approve, reject or decide about themselves.',
        'The GM can never see the CEO\'s salary or ID number.',
        'Staff only see their own pay, leave and claims.',
        'A Head of Department only sees their own department.',
        'A system administrator can always do everything, so the system can never be locked.',
        'Every change on this page is recorded in the audit history.',
    ];

    private static ?array $cache = null;

    public static function forget(): void
    {
        self::$cache = null;
    }

    /** @return array<string, list<string>> */
    public static function current(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $saved = [];
        try {
            $saved = json_decode((string) Setting::whereKey('permissions')->value('value'), true) ?: [];
        } catch (\Throwable) {
        }
        $out = [];
        foreach (self::RULES as $key => [, , $roles, $default]) {
            $set = array_key_exists($key, $saved) && is_array($saved[$key]) ? $saved[$key] : $default;
            $out[$key] = array_values(array_intersect($roles, $set));
        }

        return self::$cache = $out;
    }

    /** Does the person's department have a Head who is somebody else? */
    public static function hasOwnHead(?Employee $person): bool
    {
        $head = $person?->department?->head_employee_id;

        return $head !== null && $head !== $person->id;
    }

    public static function defaults(): array
    {
        return array_map(fn ($r) => $r[3], self::RULES);
    }

    public static function save(array $rules): void
    {
        $clean = [];
        foreach (self::RULES as $key => [, , $roles]) {
            $clean[$key] = array_values(array_intersect($roles, $rules[$key] ?? []));
        }
        Setting::put('permissions', json_encode($clean));
        self::forget();
    }

    /**
     * May $me do $rule? $target is the person it is about (their manager and department count),
     * $departmentId is used for things that belong to a department (an opening).
     */
    public static function allows(string $rule, Employee $me, ?Employee $target = null, ?int $departmentId = null): bool
    {
        if ($me->isSystem()) {
            return true;
        }
        $roles = self::current()[$rule] ?? [];
        $deptId = $target?->department_id ?? $departmentId;
        foreach ($roles as $role) {
            $ok = match ($role) {
                'manager' => $target !== null && $target->manager_id === $me->id,
                'head' => $me->isHead() && ($deptId === null || $deptId === $me->department_id),
                // first step of leave: the GM only steps in when the department has no Head of its own
                'gm' => $me->isGm() && ($rule !== 'leave.approve1' || ! self::hasOwnHead($target)),
                'ceo' => $me->isCeo(),
                'hr' => $me->isHr(),
                // everyone who is not a Head, the GM, the CEO or HR
                'staff' => ! $me->isHead() && ! $me->isGm() && ! $me->isCeo() && ! $me->isHr(),
                default => false,
            };
            if ($ok) {
                return true;
            }
        }

        return false;
    }
}
