<?php

namespace Database\Seeders;

use App\Enums\Level;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeHistory;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Demo company: the 51 people and departments from the mockup (database/seeders/data/employees.json).
 * Every demo user has the password "password". Real data replaces this before go-live.
 */
class DemoCompanySeeder extends Seeder
{
    public function run(): void
    {
        $data = json_decode(file_get_contents(__DIR__.'/data/employees.json'), true);

        $depts = [];
        foreach ([['EXEC', 'Executive'], ...array_map(fn ($d) => [$d['code'], $d['name']], $data['depts'])] as [$code, $name]) {
            $depts[$code] = Department::updateOrCreate(['code' => $code], ['name' => $name]);
        }

        $byCode = [];
        foreach ($data['emps'] as $e) {
            $emp = Employee::updateOrCreate(['code' => $e['code']], [
                'name' => $e['name'],
                'department_id' => $depts[$e['dept']]->id,
                'team' => $e['team'],
                'level' => $e['level'],
                'status' => $e['status'],
                'is_hr' => $e['hr'],
                'work_email' => $e['work_email'],
                'personal_email' => $e['personal_email'],
                'phone' => $e['phone'],
                'id_type' => 'ic',
                'id_number' => $e['ic'],
                'nationality' => $e['nat'],
                'date_of_birth' => $e['dob'],
                'salary_sen' => (int) round($e['salary'] * 100),
                'joined_on' => $e['joined'],
                'probation_months' => $e['prob_months'],
                'period_start' => $e['period_start'],
                'period_end' => $e['period_end'],
                'intern_months' => $e['intern_months'],
            ]);
            $byCode[$e['code']] = $emp;
            if (! $emp->history()->exists()) {
                EmployeeHistory::create(['employee_id' => $emp->id, 'kind' => 'hire', 'text' => "Joined as {$e['level']} in {$depts[$e['dept']]->name}", 'effective_on' => $e['joined']]);
            }
        }

        // second pass: managers and department heads
        foreach ($data['emps'] as $e) {
            if ($e['mgr']) {
                $byCode[$e['code']]->update(['manager_id' => $byCode[$e['mgr']]->id]);
            }
            if ($e['level'] === Level::Head->value) {
                $depts[$e['dept']]->update(['head_employee_id' => $byCode[$e['code']]->id]);
            }
        }

        // one login per person
        $hash = Hash::make('password');
        foreach ($byCode as $emp) {
            $email = $emp->work_email ?: Str::slug($emp->name, '.').'@ln-worldwide.example';
            User::updateOrCreate(['employee_id' => $emp->id], ['email' => $email, 'password' => $hash]);
        }

        Audit::record('Demo Data Loaded', 'All Records', count($byCode).' demo people loaded from the mockup data');
    }
}
