<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\EmployeeDetail;
use App\Models\PayRun;
use App\Support\Payroll;
use Illuminate\Database\Seeder;

/** Demo pay runs: the two months before this one are paid, so payslips can be opened. This month is left for HR to prepare. */
class DemoPayrollSeeder extends Seeder
{
    public function run(): void
    {
        $hr = Employee::where('is_hr', true)->first();
        if (! $hr || PayRun::exists()) {
            return;
        }
        // bank and statutory numbers for everyone except two people, so the "Details missing" flag can be seen
        $skip = Employee::orderByDesc('id')->limit(2)->pluck('id')->all();
        foreach (Employee::all() as $e) {
            if (in_array($e->id, $skip, true)) {
                continue;
            }
            EmployeeDetail::updateOrCreate(['employee_id' => $e->id], [
                'bank' => ['Maybank', 'CIMB Bank', 'Public Bank', 'RHB Bank'][$e->id % 4], 'bank_account' => (string) (1000000000 + $e->id * 7919),
                'epf_no' => (string) (20000000 + $e->id * 13), 'tax_no' => 'SG'.(10000000000 + $e->id * 17),
            ]);
        }
        $approver = Employee::where('level', 'GM')->first() ?? Employee::where('level', 'CEO')->first();
        foreach ([today()->subMonths(2), today()->subMonth()] as $m) {
            $run = Payroll::prepare($hr, $m->format('Y-m'));
            $run->update(['status' => 'Paid', 'submitted_at' => $m->endOfMonth()->subDays(5), 'approved_by' => $approver?->id, 'approved_at' => $m->endOfMonth()->subDays(3),
                'paid_by' => $hr->id, 'paid_at' => $m->endOfMonth()->subDay()]);
        }
    }
}
