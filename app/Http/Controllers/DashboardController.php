<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\Candidate;
use App\Models\Claim;
use App\Models\Interview;
use App\Models\JobOpening;
use App\Models\PublicHoliday;
use App\Enums\Level;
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

        $mgr = $me->seesAll() || $me->isHead();
        $waiting = Approvals::for($me);
        $att = Attendance::status($me, $today, AttendanceRecord::where('employee_id', $me->id)->whereDate('work_date', $today)->first());
        $mine = [
            'status' => $att,
            'record' => AttendanceRecord::where('employee_id', $me->id)->whereDate('work_date', $today)->first(),
            'annual' => Leave::left($me, 'Annual'), 'sick' => Leave::left($me, 'Sick'), 'other' => Leave::left($me, 'Other'),
            'period' => $me->period_end && in_array($me->status->value, ['Intern', 'Probation', 'Promotion probation'], true),
            'holidays' => PublicHoliday::whereDate('date', '>=', $today)->orderBy('date')->limit(4)->get(),
        ];

        $stats = null;
        if ($mgr) {
            $scope = Employee::visibleTo($me)->where('status', '!=', 'Exited');
            $people = (clone $scope)->with('department')->get();
            $jobs = JobOpening::whereIn('status', [JobOpening::OPEN, JobOpening::PENDING])->when(! $me->seesAll(), fn ($q) => $q->where('department_id', $me->department_id))->get();
            $ending = $people->filter(fn ($e) => in_array($e->status->value, ['Intern', 'Probation', 'Promotion probation'], true) && $e->period_end && $me->canDecideLifecycle($e) && (int) $today->diffInDays($e->period_end, false) <= 45)->sortBy('period_end')->values();
            $away = LeaveRequest::with('employee')->where('status', 'Approved')->whereDate('from_on', '<=', $today)->whereDate('to_on', '>=', $today)->whereIn('employee_id', $people->pluck('id'))->get();
            $cands = Candidate::with(['opening', 'interviews'])->get()->filter(fn ($c) => $me->canViewCandidate($c));
            $mon = $today->copy()->startOfWeek();
            $week = collect(range(0, 4))->map(function ($i) use ($mon, $people) {
                $d = $mon->copy()->addDays($i);
                $names = LeaveRequest::with('employee')->whereIn('status', ['Approved', 'Pending'])->whereDate('from_on', '<=', $d)->whereDate('to_on', '>=', $d)->whereIn('employee_id', $people->pluck('id'))->get()
                    ->map(fn ($r) => explode(' ', $r->employee->name)[0].($r->status === 'Pending' ? '*' : ''))->unique()->values();

                return ['d' => $d, 'names' => $names, 'hol' => PublicHoliday::whereDate('date', $d)->first()];
            });
            $stats = [
                'people' => $people->count(),
                'interns' => $people->filter(fn ($e) => $e->status->value === 'Intern')->count(),
                'probation' => $people->filter(fn ($e) => in_array($e->status->value, ['Probation', 'Promotion probation'], true))->count(),
                'roles' => $jobs->count(), 'rolesPending' => $jobs->where('status', JobOpening::PENDING)->count(),
                'ending' => $ending, 'endingSoon' => $ending->filter(fn ($e) => (int) $today->diffInDays($e->period_end, false) <= 14)->count(),
                'away' => $away,
                'bars' => $me->seesAll()
                    ? Department::withCount(['employees' => fn ($q) => $q->active()])->orderByDesc('employees_count')->get()->map(fn ($d) => [$d->name, $d->employees_count])->all()
                    : collect(Level::cases())->map(fn ($l) => [$l->value, $people->where('level', $l)->count()])->filter(fn ($r) => $r[1] > 0)->values()->all(),
                'funnel' => [['Applied', $cands->count()], ['Interviewed', $cands->filter(fn ($c) => $c->interviews->isNotEmpty())->count()], ['Offer', $cands->filter(fn ($c) => in_array($c->stage->value, ['Hire decision', 'Hired'], true))->count()], ['Hired', $cands->filter(fn ($c) => $c->stage->value === 'Hired')->count()]],
                'nextIv' => Interview::with('candidate')->whereNull('result')->where('starts_at', '>=', now())->orderBy('starts_at')->get()->filter(fn ($iv) => $me->canViewCandidate($iv->candidate))->take(2),
                'week' => $week,
            ];
        }

        return view('dashboard', [
            'me' => $me,
            'greeting' => 'Good '.($hour < 12 ? 'Morning' : ($hour < 18 ? 'Afternoon' : 'Evening')).', '.explode(' ', $me->name)[0],
            'stats' => $stats, 'waiting' => $waiting, 'mine' => $mine, 'mgr' => $mgr,
        ]);
    }
}
