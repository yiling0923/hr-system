<?php

namespace App\Support;

use App\Enums\EmploymentStatus;
use App\Enums\Level;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Creates a system administrator: a login that can change anything in the system, but is not a person in it. */
class SystemAdmin
{
    public static function make(string $name, string $email, string $password): User
    {
        return DB::transaction(function () use ($name, $email, $password) {
            $user = User::where('email', $email)->first();
            $e = $user?->employee;
            if (! $e) {
                $n = Employee::withoutGlobalScope('people')->where('is_system', true)->count() + 1;
                $e = Employee::withoutGlobalScope('people')->create([
                    'code' => 'ADM-'.$n,
                    'name' => $name,
                    'department_id' => Department::where('code', 'EXEC')->value('id') ?? Department::query()->value('id'),
                    'level' => Level::Ceo,
                    'status' => EmploymentStatus::Active,
                    'is_hr' => true,
                    'is_system' => true,
                    'work_email' => $email,
                    'joined_on' => today(),
                ]);
            } else {
                $e->forceFill(['name' => $name, 'is_system' => true, 'is_hr' => true, 'level' => Level::Ceo, 'status' => EmploymentStatus::Active])->save();
            }
            $user ??= new User(['email' => $email]);
            $user->employee_id = $e->id;
            $user->password = $password;
            $user->save();

            return $user;
        });
    }
}
