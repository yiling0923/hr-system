<?php

namespace App\Livewire\Attendance;

use App\Models\AttendanceRecord;
use App\Models\Department;
use App\Models\Employee;
use App\Support\Attendance;
use App\Support\Audit;
use App\Support\EarlyCheckout;
use App\Support\WorkCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Attendance: today (me and my scope), a person's month, and the team summary. Only HR corrects times and decides short days. */
class Index extends Component
{
    #[Url(except: 'today')]
    public string $tab = 'today';

    #[Url(as: 'month', except: '')]
    public string $month = '';

    #[Url(except: '')]
    public string $person = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $dept = '';

    #[Url(except: '')]
    public string $status = '';

    public ?string $earlyFrom = null;

    // correction (HR)
    public ?int $correctFor = null;

    public string $correctDate = '';

    public string $cIn = '';

    public string $cOut = '';

    public string $cReason = '';

    // short-day decision (HR)
    public ?int $decideRecord = null;

    public string $dDecision = 'accepted';

    public string $dReason = '';

    public function mount(): void
    {
        $this->month = $this->month !== '' ? $this->month : today()->format('Y-m');
        if ($this->tab === 'team' && ! $this->canTeam()) {
            $this->tab = 'today';
        }
    }

    private function me(): Employee
    {
        return Auth::user()->employee;
    }

    private function canTeam(): bool
    {
        return $this->me()->seesAll() || $this->me()->isHead();
    }

    private function monthDate(): CarbonImmutable
    {
        try {
            return CarbonImmutable::createFromFormat('Y-m-d', $this->month.'-01')->startOfDay();
        } catch (\Throwable) {
            return today()->toImmutable()->startOfMonth();
        }
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['today', 'my'], true) || ($tab === 'team' && $this->canTeam()) ? $tab : 'today';
    }

    public function shiftMonth(int $by): void
    {
        $this->month = $this->monthDate()->addMonths($by)->format('Y-m');
    }

    // ---- my own check in / out ----

    public function checkIn(): void
    {
        try {
            $r = Attendance::checkIn($this->me());
        } catch (ValidationException $e) {
            $this->dispatch('toast', message: $e->errors()['attendance'][0], error: true);

            return;
        }
        $this->dispatch('toast', message: 'Checked in at '.$r->check_in.($r->late ? ' (late)' : ''));
        $this->dispatch('attendance-changed');
    }

    public function checkOut(bool $confirmed = false): void
    {
        try {
            $r = Attendance::checkOut($this->me(), $confirmed);
        } catch (EarlyCheckout $e) {
            $this->earlyFrom = $e->from;

            return;
        } catch (ValidationException $e) {
            $this->dispatch('toast', message: $e->errors()['attendance'][0], error: true);

            return;
        }
        $this->earlyFrom = null;
        $this->dispatch('toast', message: 'Checked out at '.$r->check_out);
        $this->dispatch('attendance-changed');
    }

    // ---- HR: correct a time ----

    public function openCorrect(int $employeeId, string $date): void
    {
        abort_unless($this->me()->isHr(), 403);
        $e = Employee::findOrFail($employeeId);
        $r = AttendanceRecord::where('employee_id', $e->id)->whereDate('work_date', $date)->first();
        $this->correctFor = $e->id;
        $this->correctDate = $date;
        $this->cIn = $r?->check_in ?? '';
        $this->cOut = $r?->check_out ?? '';
        $this->cReason = '';
        $this->resetValidation();
    }

    public function saveCorrect(): void
    {
        abort_unless($this->me()->isHr(), 403);
        $this->resetValidation();
        try {
            Attendance::correct(Employee::findOrFail($this->correctFor), $this->correctDate, $this->cIn ?: null, $this->cOut ?: null, $this->cReason, $this->me());
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $msgs) {
                $this->addError(['in' => 'cIn', 'out' => 'cOut', 'reason' => 'cReason'][$field] ?? 'cReason', $msgs[0]);
            }

            return;
        }
        $this->correctFor = null;
        $this->dispatch('toast', message: 'Attendance corrected');
    }

    // ---- HR: decide a short day ----

    public function openDecide(int $recordId): void
    {
        abort_unless($this->me()->isHr(), 403);
        $r = AttendanceRecord::findOrFail($recordId);
        $this->decideRecord = $r->id;
        $this->dDecision = in_array($r->decision, ['accepted', 'deducted'], true) ? $r->decision : 'accepted';
        $this->dReason = (string) $r->decision_reason;
        $this->resetValidation();
    }

    public function saveDecide(): void
    {
        abort_unless($this->me()->isHr(), 403);
        $this->resetValidation();
        try {
            Attendance::decide(AttendanceRecord::with('employee')->findOrFail($this->decideRecord), $this->dDecision, $this->dReason, $this->me());
        } catch (ValidationException $e) {
            $this->addError('dReason', collect($e->errors())->flatten()->first());

            return;
        }
        $this->decideRecord = null;
        $this->dispatch('toast', message: 'Short day decided');
    }

    public function closeModals(): void
    {
        $this->correctFor = null;
        $this->decideRecord = null;
        $this->earlyFrom = null;
        $this->resetValidation();
    }

    // ---- CSV ----

    public function exportCsv(): StreamedResponse
    {
        abort_unless($this->canTeam(), 403);
        $m = $this->monthDate();
        $people = Employee::visibleTo($this->me())->active()->with('department')->orderBy('code')->get();
        Audit::record('Attendance Exported', 'Team', $people->count().' people, '.$m->format('F Y'));

        return response()->streamDownload(function () use ($people, $m) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Month', 'ID', 'Name', 'Department', 'Working Days', 'Present', 'Late', 'Absent', 'Leave Days', 'Short Days', 'Hours Worked', 'Deducted (Minutes)']);
            foreach ($people as $e) {
                $t = Attendance::month($e, $m)['totals'];
                fputcsv($out, [$m->format('Y-m'), $e->code, $e->name, $e->department->name, $t['working'], $t['present'], $t['late'], $t['absent'], $t['leave'], $t['short'], round($t['minutes'] / 60, 2), $t['deducted']]);
            }
            fclose($out);
        }, 'attendance-'.$m->format('Y-m').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function render()
    {
        $me = $this->me();
        $today = today();
        $myRec = AttendanceRecord::where('employee_id', $me->id)->whereDate('work_date', $today)->first();
        $myStatus = Attendance::status($me, $today, $myRec);
        $required = Attendance::requiredMinutes($me, $today);

        $card = [
            'status' => $myStatus, 'rec' => $myRec, 'required' => $required,
            'leaveFrom' => $myRec?->check_in ? Attendance::leaveAt($myRec->check_in, $required) : null,
            'workedNow' => $myRec?->check_in ? max(0, ($myRec->check_out ? Attendance::minutes($myRec->check_out) : Attendance::minutes(now()->format('H:i'))) - max(Attendance::minutes($myRec->check_in), Attendance::earliest())) : null,
            'canIn' => Attendance::mayCheckIn($me),
            'canOut' => $myRec && $myRec->check_in && ! $myRec->check_out,
        ];

        $people = Employee::visibleTo($me)->active()->with('department')->orderBy('code')->get();
        $rows = collect();
        $tiles = ['Present' => 0, 'Late' => 0, 'Not Checked In' => 0, 'On Leave' => 0, 'Short Days To Decide' => 0];
        if ($this->tab === 'today') {
            $records = AttendanceRecord::whereDate('work_date', $today)->whereIn('employee_id', $people->pluck('id'))->get()->keyBy('employee_id');
            $rows = $people->map(function (Employee $e) use ($records, $today) {
                $r = $records->get($e->id);
                $st = Attendance::status($e, $today, $r);

                return ['e' => $e, 'r' => $r, 'status' => $st, 'worked' => Attendance::worked($r), 'short' => $r ? Attendance::short($e, $r) : 0];
            });
            foreach ($rows as $row) {
                $key = ['Present' => 'Present', 'Half-day leave' => 'Present', 'Late' => 'Late', 'Not checked in' => 'Not Checked In', 'On leave' => 'On Leave'][$row['status']] ?? null;
                if ($key) {
                    $tiles[$key]++;
                }
            }
            $tiles['Short Days To Decide'] = $me->isHr() ? AttendanceRecord::whereNotNull('check_out')->where('decision', 'open')->whereIn('employee_id', $people->pluck('id'))->get()->filter(fn ($r) => Attendance::short($r->employee, $r) > 0)->count() : null;
            $rows = $rows->filter(fn ($row) => ($this->dept === '' || (string) $row['e']->department_id === $this->dept) && ($this->status === '' || $row['status'] === $this->status)
                && (trim($this->search) === '' || str_contains(mb_strtolower($row['e']->name.' '.$row['e']->code), mb_strtolower(trim($this->search)))))->values();
        }

        $subject = $me;
        $monthRows = null;
        if ($this->tab === 'my') {
            if ($this->person !== '' && ($p = Employee::where('code', $this->person)->first()) && $me->canView($p)) {
                $subject = $p;
            }
            $monthRows = Attendance::month($subject, $this->monthDate());
        }
        $summary = collect();
        if ($this->tab === 'team' && $this->canTeam()) {
            $summary = $people->map(fn (Employee $e) => ['e' => $e, 't' => Attendance::month($e, $this->monthDate())['totals']]);
        }

        return view('livewire.attendance.index', [
            'me' => $me, 'card' => $card, 'rows' => $rows, 'tiles' => $tiles, 'monthDate' => $this->monthDate(), 'subject' => $subject, 'monthRows' => $monthRows, 'summary' => $summary,
            'people' => $people, 'canTeam' => $this->canTeam(), 'isHr' => $me->isHr(), 'scoped' => $people->count() > 1,
            'departments' => $me->seesAll() ? Department::orderBy('name')->get() : collect(),
            'correctPerson' => $this->correctFor ? Employee::find($this->correctFor) : null,
            'decideRec' => $this->decideRecord ? AttendanceRecord::with('employee')->find($this->decideRecord) : null,
            'statuses' => ['Present', 'Late', 'Not checked in', 'On leave', 'Half-day leave', 'Absent'],
        ]);
    }
}
