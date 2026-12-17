<?php

namespace App\Livewire\Leave;

use App\Models\BirthdayGift;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Support\Audit;
use App\Support\Leave;
use App\Support\WorkCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/** Leave: my leave, the calendar, requests to approve, everyone's leave (in scope) and birthdays (HR, GM, CEO). */
class Index extends Component
{
    use WithFileUploads;

    #[Url(except: 'my')]
    public string $tab = 'my';

    #[Url(as: 'month', except: '')]
    public string $month = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $type = '';

    #[Url(except: '')]
    public string $status = '';

    /** @var array<int, string> ticked request ids */
    public array $selected = [];

    // request form
    public bool $requestOpen = false;

    public string $rType = 'Annual';

    public string $rFrom = '';

    public string $rTo = '';

    public string $rHalf = '';          // '' = full day, AM, PM

    public string $rReason = '';

    public bool $rPanel = false;

    public bool $rBearsName = false;

    public $rMc = null;

    // reject (single or bulk)
    public ?string $rejecting = null;   // 'one:ID' or 'bulk'

    public string $rejectNote = '';

    // birthday gift
    public ?int $giftFor = null;

    public string $giftNote = '';

    public function mount(): void
    {
        $this->month = $this->month !== '' ? $this->month : today()->format('Y-m');
    }

    private function me(): Employee
    {
        return Auth::user()->employee;
    }

    private function selectedMonth(): CarbonImmutable
    {
        try {
            return CarbonImmutable::createFromFormat('Y-m-d', $this->month.'-01')->startOfDay();
        } catch (\Throwable) {
            return today()->toImmutable()->startOfMonth();
        }
    }

    public function setTab(string $tab): void
    {
        $me = $this->me();
        $allowed = ['my', 'calendar', 'approve', 'everyone'] + ($me->seesAll() ? [4 => 'birthdays'] : []);
        $this->tab = in_array($tab, $allowed, true) ? $tab : 'my';
        $this->selected = [];
    }

    public function shiftMonth(int $by): void
    {
        $this->month = $this->selectedMonth()->addMonths($by)->format('Y-m');
    }

    public function updated($name): void
    {
        if (in_array($name, ['search', 'type', 'status'], true)) {
            $this->selected = [];
        }
    }

    // ---- request leave ----

    public function openRequest(): void
    {
        $this->reset('rType', 'rFrom', 'rTo', 'rHalf', 'rReason', 'rPanel', 'rBearsName', 'rMc');
        $this->rFrom = today()->format('Y-m-d');
        $this->rTo = $this->rFrom;
        $this->resetValidation();
        $this->requestOpen = true;
    }

    public function updatedRType(): void
    {
        if ($this->rType === 'Birthday') {
            $d = Leave::birthdayLeaveDate($this->me());
            $this->rFrom = $this->rTo = $d?->format('Y-m-d') ?? '';
        }
    }

    public function updatedRFrom(): void
    {
        if ($this->rTo < $this->rFrom || $this->rHalf) {
            $this->rTo = $this->rFrom;
        }
    }

    public function updatedRHalf(): void
    {
        if ($this->rHalf) {
            $this->rTo = $this->rFrom;
        }
    }

    public function sendRequest(): void
    {
        $me = $this->me();
        $this->resetValidation();
        if ($this->rType === 'Sick' && $this->rMc) {
            $this->validate(['rMc' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:10240']], ['rMc.mimes' => 'The MC must be a PDF, JPG or PNG file.', 'rMc.max' => 'The MC must be 10 MB or smaller.'], ['rMc' => 'MC']);
        }
        try {
            $r = Leave::request($me, [
                'type' => $this->rType, 'from' => $this->rFrom, 'to' => $this->rTo, 'half' => $this->rHalf, 'reason' => $this->rReason,
                'mc_panel' => $this->rPanel, 'mc_bears_name' => $this->rBearsName,
            ], $this->rMc && $this->rType === 'Sick' ? $this->rMc : null);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $msgs) {
                $this->addError(['type' => 'rType', 'from' => 'rFrom', 'to' => 'rTo', 'half' => 'rHalf', 'reason' => 'rReason', 'mc' => 'rMc'][$field] ?? 'rFrom', $msgs[0]);
            }

            return;
        }
        $this->requestOpen = false;
        $this->tab = 'my';
        $this->dispatch('toast', message: $r->auto_recorded ? 'Leave recorded' : 'Leave request sent to your manager');
    }

    /** Live summary in the request form: how many working days, and what is left. */
    public function summary(): array
    {
        $me = $this->me();
        $days = 0.0;
        try {
            if ($this->rFrom !== '') {
                $days = WorkCalendar::countDays($this->rFrom, $this->rType === 'Birthday' ? $this->rFrom : ($this->rTo ?: $this->rFrom), $this->rHalf ?: null);
            }
        } catch (\Throwable) {
        }
        $left = $this->rType === 'Birthday' ? Leave::birthdayLeft($me) : Leave::left($me, $this->rType);

        return ['days' => $days, 'left' => $left];
    }

    // ---- single actions ----

    private function find(int $id): LeaveRequest
    {
        return LeaveRequest::with('employee')->findOrFail($id);
    }

    private function run(callable $fn): bool
    {
        try {
            $fn();

            return true;
        } catch (ValidationException $e) {
            $this->dispatch('toast', message: collect($e->errors())->flatten()->first(), error: true);

            return false;
        }
    }

    public function approve(int $id): void
    {
        $r = $this->find($id);
        abort_unless($this->me()->canApproveLeave($r->employee), 403);
        if ($this->run(fn () => Leave::approve($r, $this->me()))) {
            $this->dispatch('toast', message: 'Leave approved');
        }
    }

    public function askReject(string $which): void
    {
        $this->rejecting = $which;
        $this->rejectNote = '';
        $this->resetValidation();
    }

    public function reject(): void
    {
        $this->validate(['rejectNote' => ['required', 'string', 'min:3', 'max:200']], [], ['rejectNote' => 'reason']);
        $me = $this->me();
        if ($this->rejecting === 'bulk') {
            $done = 0;
            foreach ($this->selectedRequests() as $r) {
                if ($r->status === 'Pending' && $me->canApproveLeave($r->employee) && $this->run(fn () => Leave::reject($r, $me, $this->rejectNote))) {
                    $done++;
                }
            }
            $this->selected = [];
            $msg = "Rejected {$done}";
        } else {
            $r = $this->find((int) substr((string) $this->rejecting, 4));
            abort_unless($me->canApproveLeave($r->employee), 403);
            $this->run(fn () => Leave::reject($r, $me, $this->rejectNote));
            $msg = 'Leave rejected';
        }
        $this->rejecting = null;
        $this->dispatch('toast', message: $msg);
    }

    public function cancel(int $id): void
    {
        $r = $this->find($id);
        abort_unless($r->employee_id === $this->me()->id, 403);
        if ($this->run(fn () => Leave::cancel($r, $this->me()))) {
            $this->dispatch('toast', message: 'Request cancelled');
        }
    }

    public function verifyMc(int $id): void
    {
        abort_unless($this->me()->isHr(), 403);
        if ($this->run(fn () => Leave::verifyMc($this->find($id), $this->me()))) {
            $this->dispatch('toast', message: 'MC verified');
        }
    }

    public function rejectMc(int $id): void
    {
        abort_unless($this->me()->isHr(), 403);
        if ($this->run(fn () => Leave::rejectMc($this->find($id), $this->me()))) {
            $this->dispatch('toast', message: 'MC not acceptable: the sick leave is now unpaid');
        }
    }

    public function acknowledge(int $id): void
    {
        $me = $this->me();
        abort_unless($me->isGm() || $me->isHr(), 403);
        $r = $this->find($id);
        abort_unless($r->auto_recorded, 403);
        $r->acknowledgedBy()->syncWithoutDetaching([$me->id => ['acknowledged_at' => now()]]);
        Audit::record('Leave Notice Acknowledged', $r->code, $r->employee->name.' on leave '.$r->from_on->format('j M y'), $r->employee);
    }

    // ---- bulk ----

    /** @return Collection<int, LeaveRequest> only requests this person can see */
    private function selectedRequests(): Collection
    {
        if (! $this->selected) {
            return collect();
        }
        $ids = Employee::visibleTo($this->me())->pluck('id');

        return LeaveRequest::with('employee')->whereIn('id', $this->selected)->whereIn('employee_id', $ids)->get();
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    public function bulk(string $mode): void
    {
        $me = $this->me();
        $rows = $this->selectedRequests();
        $done = 0;
        $skipped = 0;
        foreach ($rows as $r) {
            $ok = match ($mode) {
                'ok' => $r->status === 'Pending' && $me->canApproveLeave($r->employee) && $this->run(fn () => Leave::approve($r, $me)),
                'mcok' => $me->isHr() && $r->mc_status === 'Pending check' && $this->run(fn () => Leave::verifyMc($r, $me)),
                'mcno' => $me->isHr() && $r->mc_status === 'Pending check' && $this->run(fn () => Leave::rejectMc($r, $me)),
                'cancel' => $r->employee_id === $me->id && $r->status === 'Pending' && $this->run(fn () => Leave::cancel($r, $me)),
                default => false,
            };
            $ok ? $done++ : $skipped++;
        }
        $this->selected = [];
        $this->dispatch('toast', message: "{$done} done".($skipped ? " · skipped {$skipped} (not eligible)" : ''));
    }

    // ---- birthday gift ----

    public function openGift(int $employeeId): void
    {
        abort_unless($this->me()->isHr(), 403);
        $this->giftFor = $employeeId;
        $this->giftNote = '';
    }

    public function saveGift(): void
    {
        abort_unless($this->me()->isHr(), 403);
        $this->validate(['giftNote' => ['nullable', 'string', 'max:120']], [], ['giftNote' => 'note']);
        $e = Employee::findOrFail($this->giftFor);
        if ($this->run(fn () => Leave::giveGift($e, $this->me(), trim($this->giftNote) ?: null))) {
            $this->dispatch('toast', message: "Gift for {$e->name} marked as given");
        }
        $this->giftFor = null;
    }

    public function undoGift(int $employeeId): void
    {
        abort_unless($this->me()->isHr(), 403);
        Leave::undoGift(Employee::findOrFail($employeeId), $this->me());
        $this->dispatch('toast', message: 'Gift marked as not given');
    }

    // ---- data for the tabs ----

    private function requestsQuery()
    {
        return LeaveRequest::with(['employee.department', 'decider'])->orderByDesc('from_on')->orderByDesc('id');
    }

    private function calendar(Collection $people): array
    {
        $first = $this->selectedMonth();
        $last = $first->endOfMonth();
        $reqs = LeaveRequest::with('employee')->whereIn('status', ['Pending', 'Approved'])->whereIn('employee_id', $people->pluck('id'))
            ->whereDate('from_on', '<=', $last)->whereDate('to_on', '>=', $first)->get();
        $weeks = [];
        $d = $first->startOfWeek();
        while ($d->lte($last)) {
            $week = [];
            for ($i = 0; $i < 7; $i++) {
                $week[] = ['date' => $d, 'in' => $d->month === $first->month, 'holiday' => WorkCalendar::holidayName($d), 'weekend' => $d->isWeekend(), 'leave' => $reqs->filter(fn ($r) => $r->covers($d))->values()];
                $d = $d->addDay();
            }
            $weeks[] = $week;
        }

        return $weeks;
    }

    private function birthdays(): Collection
    {
        $m = $this->selectedMonth();
        $year = $m->year;
        $gifts = BirthdayGift::where('year', $year)->get()->keyBy('employee_id');
        $leaves = LeaveRequest::where('type', 'Birthday')->whereIn('status', ['Pending', 'Approved'])->whereYear('from_on', $year)->get()->groupBy('employee_id');

        return Employee::active()->with('department')->whereNotNull('date_of_birth')->whereMonth('date_of_birth', $m->month)->get()
            ->map(function (Employee $e) use ($m, $year, $gifts, $leaves) {
                $bday = Leave::birthday($e, $year);
                $over = $m->endOfMonth()->lt(today());
                $mine = $leaves->get($e->id, collect());
                $leaveState = $mine->isNotEmpty() ? ($mine->every(fn ($r) => $r->to_on->lt(today())) ? 'Used' : 'Booked') : ($over ? 'Expired' : 'Not used');
                $gift = $gifts->get($e->id);

                return ['e' => $e, 'bday' => $bday, 'leave' => $leaveState, 'days' => $mine->sum('days'), 'gift' => $gift, 'giftState' => $gift ? 'Given' : ($over ? 'Overdue' : 'Pending')];
            })->sortBy(fn ($row) => $row['bday']->day)->values();
    }

    public function render()
    {
        $me = $this->me();
        $people = Employee::visibleTo($me)->active()->get();
        $scopeIds = $people->pluck('id');

        $mine = $this->requestsQuery()->where('employee_id', $me->id)->get();
        $toApprove = collect();
        $mcQueue = collect();
        if (in_array($this->tab, ['approve'], true)) {
            $toApprove = $this->requestsQuery()->where('status', 'Pending')->get()->filter(fn ($r) => $me->canApproveLeave($r->employee))->values();
            if ($me->isHr()) {
                $mcQueue = $this->requestsQuery()->where('mc_status', 'Pending check')->whereNotIn('status', ['Rejected', 'Cancelled'])->get()->reject(fn ($r) => $toApprove->contains('id', $r->id))->values();
            }
        }
        $everyone = collect();
        if ($this->tab === 'everyone') {
            $everyone = $this->requestsQuery()->whereIn('employee_id', $scopeIds)
                ->when($this->type, fn ($q) => $q->where('type', $this->type))->when($this->status, fn ($q) => $q->where('status', $this->status))->get()
                ->when(trim($this->search) !== '', fn ($c) => $c->filter(fn ($r) => str_contains(mb_strtolower($r->employee->name.' '.$r->reason.' '.$r->code), mb_strtolower(trim($this->search)))))->values();
        }

        $approveCount = LeaveRequest::with('employee')->where('status', 'Pending')->get()->filter(fn ($r) => $me->canApproveLeave($r->employee))->count()
            + ($me->isHr() ? LeaveRequest::where('mc_status', 'Pending check')->whereNotIn('status', ['Rejected', 'Cancelled', 'Pending'])->count() : 0);

        $notices = ($me->isGm() || $me->isHr()) && $this->tab === 'approve'
            ? LeaveRequest::with(['employee', 'acknowledgedBy'])->where('auto_recorded', true)->whereDate('to_on', '>=', today())->orderBy('from_on')->get()->reject(fn ($r) => $r->acknowledgedBy->contains('id', $me->id))
            : collect();

        $birthdayLeft = Leave::isBirthdayMonth($me) ? Leave::birthdayLeft($me) : null;

        return view('livewire.leave.index', [
            'me' => $me,
            'mine' => $mine,
            'toApprove' => $toApprove, 'mcQueue' => $mcQueue, 'everyone' => $everyone, 'notices' => $notices,
            'approveCount' => $approveCount,
            'weeks' => $this->tab === 'calendar' ? $this->calendar($people) : [],
            'monthDate' => $this->selectedMonth(),
            'birthdays' => $this->tab === 'birthdays' && $me->seesAll() ? $this->birthdays() : collect(),
            'balances' => [
                'Annual' => Leave::left($me, 'Annual'), 'Sick' => Leave::left($me, 'Sick'), 'Other' => Leave::left($me, 'Other'),
                'Unpaid' => Leave::used($me, 'Unpaid'),
            ],
            'ent' => config('hr.leave.entitlement'),
            'birthdayLeft' => $birthdayLeft,
            'birthdayDate' => Leave::birthdayLeaveDate($me),
            'summary' => $this->requestOpen ? $this->summary() : null,
            'types' => array_values(array_filter(LeaveRequest::TYPES, fn ($t) => $t !== 'Birthday' || ($birthdayLeft ?? 0) > 0)),
            'allTypes' => LeaveRequest::TYPES,
            'canBirthdays' => $me->seesAll(),
            'canEveryone' => $me->seesAll() || $me->isHead(),
            'selectedCount' => count($this->selected),
            'giftPerson' => $this->giftFor ? Employee::find($this->giftFor) : null,
            'departments' => Department::count(),
        ]);
    }
}
