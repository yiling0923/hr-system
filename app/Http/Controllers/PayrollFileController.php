<?php

namespace App\Http\Controllers;

use App\Models\PayLine;
use App\Models\PayRun;
use App\Support\Audit;
use App\Support\Payroll;
use App\Support\Payslip;
use Illuminate\Support\Facades\Auth;

class PayrollFileController extends Controller
{
    public function payslip(PayLine $line)
    {
        $me = Auth::user()->employee;
        abort_unless(Payroll::canSeePayslip($me, $line), 403);
        if (request()->boolean('dl') || $line->employee_id !== $me->id) {
            Audit::record(request()->boolean('dl') ? 'Payslip Downloaded' : 'Payslip Viewed', $line->run->label().' ('.$line->run->code().')', $line->employee->name.($line->run->isPaid() ? '' : ' (not released)'), $line->employee);
        }

        return response(Payslip::pdf($line), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => (request()->boolean('dl') ? 'attachment' : 'inline').'; filename="payslip-'.$line->employee->code.'-'.$line->run->month.'.pdf"']);
    }

    public function bank(PayRun $run)
    {
        abort_unless(Auth::user()->employee->isHr() && in_array($run->status, ['Approved', 'Paid'], true), 403);
        $f = Payslip::bankFile($run);
        Audit::record('Bank File Exported', $run->label(), $f['left_out'] ? 'Left out (no bank details or nothing to pay): '.implode(', ', $f['left_out']) : 'Everyone included');

        return response($f['csv'], 200, ['Content-Type' => 'text/csv', 'Content-Disposition' => 'attachment; filename="bank-'.$run->code().'.csv"', 'X-Left-Out' => implode(', ', $f['left_out'])]);
    }

    public function statutory(PayRun $run)
    {
        abort_unless(Auth::user()->employee->isHr() && in_array($run->status, ['Approved', 'Paid'], true), 403);
        Audit::record('Statutory Summary Exported', $run->label(), $run->lines()->count().' people');

        return response(Payslip::statutoryFile($run), 200, ['Content-Type' => 'text/csv', 'Content-Disposition' => 'attachment; filename="statutory-'.$run->code().'.csv"']);
    }
}
