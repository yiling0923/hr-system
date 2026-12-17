<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\Claim;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\PayLine;
use App\Models\PayRun;
use App\Support\Approvals;
use App\Support\Attendance;
use App\Support\Leave;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        \App\Support\Lifecycle::processExits();
        $me = Auth::user()->employee->load('department', 'manager');
        $hour = (int) now()->format('G');
        $today = today();

        $stats = null;
        if ($me->seesAll()) {
            $people = Employee::active()->get();
            $onLeave = LeaveRequest::where('status', 'Approved')->whereDate('from_on', '<=', $today)->whereDate('to_on', '>=', $today)->count();
            $in = AttendanceRecord::whereDate('work_date', $today)->whereNotNull('check_in')->count();
            $stats = [
                'people' => $people->count(),
                'departments' => Department::where('code', '!=', 'EXEC')->count(),
                'byDepartment' => Department::withCount(['employees' => fn ($q) => $q->active()])->orderByDesc('employees_count')->get(),
                'onLeave' => $onLeave, 'checkedIn' => $in,
                'openClaims' => Claim::whereIn('status', ['Pending Manager', 'Pending HR Check', 'Awaiting Payment'])->count(),
                'probation' => $people->filter(fn ($e) => in_array($e->status->value, ['Probation', 'Intern', 'Promotion probation'], true))->count(),
                'birthdays' => $people->filter(fn ($e) => $e->date_of_birth && $e->date_of_birth->month === $today->month)->sortBy(fn ($e) => $e->date_of_birth->day)->values(),
                'run' => PayRun::orderByDesc('month')->first(),
            ];
        }
        $waiting = Approvals::for($me);
        $mine = [
            'status' => Attendance::status($me, $today, AttendanceRecord::where('employee_id', $me->id)->whereDate('work_date', $today)->first()),
            'annual' => Leave::left($me, 'Annual'), 'sick' => Leave::left($me, 'Sick'),
            'claims' => Claim::where('employee_id', $me->id)->whereIn('status', ['Pending Manager', 'Pending HR Check', 'Awaiting Payment'])->count(),
            'payslip' => PayLine::with('run')->where('employee_id', $me->id)->whereHas('run', fn ($r) => $r->where('status', 'Paid'))->get()->sortByDesc(fn ($l) => $l->run->month)->first(),
        ];

        return view('dashboard', [
            'me' => $me,
            'greeting' => 'Good '.($hour < 12 ? 'Morning' : ($hour < 18 ? 'Afternoon' : 'Evening')).', '.explode(' ', $me->name)[0],
            'stats' => $stats, 'waiting' => $waiting, 'mine' => $mine,
        ]);
    }
}
