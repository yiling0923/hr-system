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

    #[Url(except: 'list')]
    public string $bdView = 'list';

    #[Url(as: 'month', except: '')]
    public string $month = '';

    /** The Birthdays tab has its own month, separate from the Calendar tab. */
    #[Url(as: 'bmonth', except: '')]
    public string $bdMonth = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $type = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $dept = '';

    public string $calDay = '';

    /** @var array<int, string> ticked request ids */
    public array $selected = [];

    // request form
    public bool $requestOpen = false;

    /** The request being edited (null = a new request). */
    public ?int $editId = null;

    public string $rType = 'Annual';

    public string $rFrom = '';

    public string $rTo = '';

    public string $rHalf = '';          // '' = full day, AM, PM

    public string $rReason = '';

    public bool $rPanel = false;

    public bool $rBearsName = false;

    public $rMc = null;

    public bool $rEmergency = false;

    public ?int $withdrawId = null;

    public string $withdrawNote = '';

    // reject (single or bulk)
    public ?string $rejecting = null;   // 'one:ID' or 'bulk'

    public string $rejectNote = '';

    // MC not acceptable (HR): 'one:ID' or 'bulk'
    public ?string $mcNoFor = null;

    public string $mcNote = '';

    // confirm modal for bulk approve / verify / cancel
    public ?string $bulkAsk = null;

    // birthday gift
    public ?int $giftFor = null;

    public string $giftOn = '';

    public string $giftNote = '';

    public string $giftReward = '';

    /** @var array<int|string, string> the reward picked in the Rewards column, per person */
    public array $rewardPick = [];

    /** /leave?request=1 opens the request form straight away (the dashboard button and the Ctrl K quick action use it). */
    #[Url(as: 'request', except: '')]
    public string $request = '';

    public function mount(): void
    {
        $this->month = $this->month !== '' ? $this->month : today()->format('Y-m');
        $this->calDay = today()->format('Y-m-d');
        if ($this->request === '1') {
            $this->openRequest();
            $this->request = '';
        }
    }

    private function me(): Employee
    {
        return Auth::user()->employee;
    }

    private function selectedBdMonth(): CarbonImmutable
    {
        try {
            return CarbonImmutable::createFromFormat('Y-m-d', ($this->bdMonth ?: today()->format('Y-m')).'-01')->startOfDay();
        } catch (\Throwable) {
            return today()->toImmutable()->startOfMonth();
        }
    }

    public function shiftBdMonth(int $by): void
    {
        $this->bdMonth = $this->selectedBdMonth()->addMonths($by)->format('Y-m');
    }

    public function thisBdMonth(): void
    {
        $this->bdMonth = today()->format('Y-m');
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
        // Seniors and Juniors only see their own leave; a Head also sees the department; CEO, GM and HR see everyone
        $allowed = ['my', 'calendar', 'approve'] + ($me->seesAll() || $me->isHead() ? [3 => 'everyone'] : []) + ($me->seesAll() ? [4 => 'birthdays'] : []) + ($me->seesAll() || $me->isHead() ? [5 => 'planning'] : []);
        $this->tab = in_array($tab, $allowed, true) ? $tab : 'my';
        $this->selected = [];
    }

    public function askWithdraw(int $id): void
    {
        abort_unless($this->me()->isHr(), 403);
        $this->withdrawId = LeaveRequest::where('type', 'Annual')->findOrFail($id)->id;
        $this->withdrawNote = '';
        $this->resetValidation();
    }

    public function withdraw(): void
    {
        $me = $this->me();
        abort_unless($me->isHr(), 403);
        try {
            Leave::withdrawAnnual(LeaveRequest::findOrFail($this->withdrawId), $me, $this->withdrawNote);
        } catch (ValidationException $e) {
            $this->addError('withdrawNote', collect($e->errors())->flatten()->first());

            return;
        }
        $this->withdrawId = null;
        $this->dispatch('toast', message: 'Annual leave withdrawn: now unpaid');
    }

    public function setBdView(string $v): void
    {
        $this->bdView = $v === 'calendar' ? 'calendar' : 'list';
    }

    /** Birthdays laid out on a month grid: weeks of seven days, each with the people born on it. */
    private function birthdayWeeks(Collection $birthdays): array
    {
        $m = $this->selectedBdMonth();
        $byDay = $birthdays->groupBy(fn ($b) => $b['bday']->format('Y-m-d'));
        $weeks = [];
        for ($d = $m->startOfWeek(); $d->lte($m->endOfMonth()); $d = $d->addWeek()) {
            $week = [];
            for ($i = 0; $i < 7; $i++) {
                $day = $d->addDays($i);
                $week[] = ['date' => $day, 'in' => $day->month === $m->month, 'weekend' => ! WorkCalendar::isWorkWeekday($day), 'people' => $day->month === $m->month ? ($byDay->get($day->format('Y-m-d')) ?? collect()) : collect()];
            }
            $weeks[] = $week;
        }

        return $weeks;
    }

    public function shiftMonth(int $by): void
    {
        $this->month = $this->selectedMonth()->addMonths($by)->format('Y-m');
    }

    public function thisMonth(): void
    {
        $this->month = today()->format('Y-m');
        $this->calDay = today()->format('Y-m-d');
    }

    public function pickDay(string $date): void
    {
        try {
            $this->calDay = CarbonImmutable::createFromFormat('Y-m-d', $date)->format('Y-m-d');
        } catch (\Throwable) {
        }
    }

    public function clearFilters(): void
    {
        $this->reset('type', 'status', 'dept', 'search');
        $this->selected = [];
    }

    /** Header checkbox: tick every selectable row shown, or clear them all. */
    public function toggleAll(array $ids): void
    {
        $ids = array_map('strval', $ids);
        $this->selected = count(array_diff($ids, $this->selected)) === 0 ? [] : $ids;
    }

    public function updated($name): void
    {
        if (in_array($name, ['search', 'type', 'status', 'dept'], true)) {
            $this->selected = [];
        }
    }

    // ---- request leave ----

    public function openEdit(int $id): void
    {
        $r = $this->find($id);
        abort_unless(Leave::canEdit($r, $this->me()), 403);
        $this->resetValidation();
        $this->editId = $r->id;
        $this->rType = $r->type;
        $this->rFrom = $r->from_on->format('Y-m-d');
        $this->rTo = $r->to_on->format('Y-m-d');
        $this->rHalf = (string) $r->half;
        $this->rReason = (string) $r->reason;
        $this->requestOpen = true;
    }

    public function openRequest(): void
    {
        $this->editId = null;
        $this->reset('rType', 'rFrom', 'rTo', 'rHalf', 'rReason', 'rPanel', 'rBearsName', 'rMc', 'rEmergency');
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
        if ($this->editId) {
            $r = $this->find($this->editId);
            abort_unless(Leave::canEdit($r, $me), 403);
            try {
                Leave::update($r, $me, ['type' => $this->rType, 'from' => $this->rFrom, 'to' => $this->rTo, 'half' => $this->rHalf, 'reason' => $this->rReason]);
            } catch (ValidationException $e) {
                foreach ($e->errors() as $field => $msgs) {
                    $this->addError(['type' => 'rType', 'from' => 'rFrom', 'to' => 'rTo', 'half' => 'rHalf', 'reason' => 'rReason', 'status' => 'rFrom'][$field] ?? 'rFrom', $msgs[0]);
                }

                return;
            }
            $this->requestOpen = false;
            $this->editId = null;
            $this->dispatch('toast', message: 'Leave request updated');

            return;
        }
        $this->rBearsName = $this->rPanel;
        if (($this->rType === 'Sick' || ($this->rType === 'Annual' && $this->rEmergency)) && $this->rMc) {
            $this->validate(['rMc' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:10240']], ['rMc.mimes' => 'The MC must be a PDF, JPG or PNG file.', 'rMc.max' => 'The MC must be 10 MB or smaller.'], ['rMc' => 'MC']);
        }
        try {
            $r = Leave::request($me, [
                'type' => $this->rType, 'from' => $this->rFrom, 'to' => $this->rTo, 'half' => $this->rHalf, 'reason' => $this->rReason,
                'mc_panel' => $this->rPanel, 'mc_bears_name' => $this->rBearsName, 'emergency' => $this->rEmergency && $this->rType === 'Annual',
            ], $this->rMc && ($this->rType === 'Sick' || ($this->rType === 'Annual' && $this->rEmergency)) ? $this->rMc : null);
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
        abort_unless($this->me()->canDecideLeave($r), 403);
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
                if ($r->status === 'Pending' && $me->canDecideLeave($r) && $this->run(fn () => Leave::reject($r, $me, $this->rejectNote))) {
                    $done++;
                }
            }
            $this->selected = [];
            $msg = "Rejected {$done}";
        } else {
            $r = $this->find((int) substr((string) $this->rejecting, 4));
            abort_unless($me->canDecideLeave($r), 403);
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

    public function askMcNo(string $which): void
    {
        abort_unless($this->me()->isHr(), 403);
        $this->mcNoFor = $which;
        $this->mcNote = '';
        $this->resetValidation();
    }

    public function saveMcNo(): void
    {
        abort_unless($this->me()->isHr(), 403);
        $this->validate(['mcNote' => ['required', 'string', 'min:3', 'max:150']], [], ['mcNote' => 'reason']);
        $me = $this->me();
        if ($this->mcNoFor === 'bulk') {
            $done = 0;
            foreach ($this->selectedRequests() as $r) {
                if ($r->mc_status === 'Pending check' && $this->run(fn () => Leave::rejectMc($r, $me, $this->mcNote))) {
                    $done++;
                }
            }
            $this->selected = [];
            $msg = "Marked not acceptable {$done}";
        } else {
            $this->run(fn () => Leave::rejectMc($this->find((int) substr((string) $this->mcNoFor, 4)), $me, $this->mcNote));
            $msg = 'MC not acceptable: the sick leave is now unpaid';
        }
        $this->mcNoFor = null;
        $this->dispatch('toast', message: $msg);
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

    /** Which of the ticked rows each bulk action applies to. */
    private function eligible(string $mode, Collection $rows): Collection
    {
        $me = $this->me();

        return $rows->filter(fn (LeaveRequest $r) => match ($mode) {
            'ok', 'no' => $r->status === 'Pending' && $me->canDecideLeave($r),
            'mcok', 'mcno' => $me->isHr() && $r->mc_status === 'Pending check' && ! in_array($r->status, ['Rejected', 'Cancelled'], true),
            'cancel' => $r->employee_id === $me->id && $r->status === 'Pending',
            default => false,
        })->values();
    }

    /** Open the confirm (or reason) modal for a bulk action. */
    public function askBulk(string $mode): void
    {
        $rows = $this->selectedRequests();
        if ($this->eligible($mode, $rows)->isEmpty()) {
            $this->dispatch('toast', message: ['ok' => 'Select pending requests you can approve', 'no' => 'Select pending requests you can approve', 'mcok' => 'Select sick leave with an MC to verify', 'mcno' => 'Select sick leave with an MC to verify', 'cancel' => 'Select your own pending requests'][$mode] ?? 'Nothing to do', error: true);

            return;
        }
        match ($mode) {
            'no' => $this->askReject('bulk'),
            'mcno' => $this->askMcNo('bulk'),
            default => $this->bulkAsk = $mode,
        };
    }

    public function confirmBulk(): void
    {
        $mode = (string) $this->bulkAsk;
        $this->bulkAsk = null;
        $this->bulk($mode);
    }

    public function bulk(string $mode): void
    {
        $me = $this->me();
        $rows = $this->selectedRequests();
        $done = 0;
        $skipped = 0;
        foreach ($rows as $r) {
            $ok = match ($mode) {
                'ok' => $r->status === 'Pending' && $me->canDecideLeave($r) && $this->run(fn () => Leave::approve($r, $me)),
                'mcok' => $me->isHr() && $r->mc_status === 'Pending check' && $this->run(fn () => Leave::verifyMc($r, $me)),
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
        $choices = Leave::rewardChoices();
        $this->giftReward = in_array($this->rewardPick[$employeeId] ?? '', $choices, true) ? $this->rewardPick[$employeeId] : $choices[0];
        $this->giftOn = today()->format('Y-m-d');
    }

    public function saveGift(): void
    {
        abort_unless($this->me()->isHr(), 403);
        $this->validate(['giftNote' => ['nullable', 'string', 'max:120'], 'giftOn' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'giftReward' => ['required', 'string', 'max:40']], [], ['giftNote' => 'note', 'giftOn' => 'date']);
        $e = Employee::findOrFail($this->giftFor);
        if ($this->run(fn () => Leave::giveGift($e, $this->me(), trim($this->giftNote) ?: null, $this->selectedBdMonth()->year, $this->giftOn, $this->giftReward))) {
            $this->dispatch('toast', message: "Reward for {$e->name} marked as given");
        }
        $this->giftFor = null;
    }

    public function undoGift(int $employeeId): void
    {
        abort_unless($this->me()->isHr(), 403);
        Leave::undoGift(Employee::findOrFail($employeeId), $this->me(), $this->selectedBdMonth()->year);
        $this->dispatch('toast', message: 'Reward marked as not given');
    }

    // ---- data for the tabs ----

    private function requestsQuery()
    {
        return LeaveRequest::with(['employee.department.head', 'decider', 'firstApprover'])->orderByDesc('from_on')->orderByDesc('id');
    }

    /** Search, type, status and department filters shared by every list tab. */
    private function filtered(Collection $rows): Collection
    {
        $q = mb_strtolower(trim($this->search));

        return $rows->filter(fn (LeaveRequest $r) => ($this->type === '' || $r->type === $this->type)
            && ($this->status === '' || $r->status === $this->status)
            && ($this->dept === '' || (string) $r->employee->department_id === $this->dept)
            && ($q === '' || str_contains(mb_strtolower($r->employee->name.' '.$r->reason.' '.$r->code), $q)))->values();
    }

    /**
     * @return array{weeks: array, bars: array, people: int, day: array}
     */
    private function calendar(Collection $people, ?Employee $limitedFor = null): array
    {
        $first = $this->selectedMonth();
        $last = $first->endOfMonth();
        $reqs = LeaveRequest::with('employee')->whereIn('status', ['Pending', 'Approved'])->whereIn('employee_id', $people->pluck('id'))
            ->when($this->type && ! $limitedFor, fn ($q) => $q->where('type', $this->type))
            ->when($limitedFor, fn ($q) => $q->where(fn ($w) => $w->where('employee_id', $limitedFor->id)->orWhere('status', 'Approved')))
            ->whereDate('from_on', '<=', $last)->whereDate('to_on', '>=', $first)->get()
            ->when($this->dept !== '', fn ($c) => $c->filter(fn ($r) => (string) $r->employee->department_id === $this->dept))->values();
        $weeks = [];
        $bars = [];
        $d = $first->startOfWeek();
        while ($d->lte($last)) {
            $ws = $d;
            $we = $d->addDays(6);
            $week = [];
            for ($i = 0; $i < 7; $i++) {
                $week[] = ['date' => $d, 'in' => $d->month === $first->month, 'holiday' => WorkCalendar::holidayName($d), 'weekend' => $d->isWeekend(), 'leave' => $reqs->filter(fn ($r) => $r->covers($d))->values()];
                $d = $d->addDay();
            }
            $segs = $reqs->filter(fn ($r) => $r->from_on->lte($we) && $r->to_on->gte($ws))
                ->sortBy(fn ($r) => $r->from_on->format('Y-m-d').$r->employee->name)->map(function ($r) use ($ws, $we) {
                    $s0 = $r->from_on->lt($ws) ? $ws : $r->from_on;
                    $e0 = $r->to_on->gt($we) ? $we : $r->to_on;

                    return ['r' => $r, 'c0' => (int) $ws->diffInDays($s0), 'c1' => (int) $ws->diffInDays($e0), 'left' => $r->from_on->lt($ws), 'right' => $r->to_on->gt($we), 'lane' => 0];
                })->values()->all();
            $lanes = [];
            foreach ($segs as $k => $g) {
                $l = 0;
                while (isset($lanes[$l]) && $lanes[$l] >= $g['c0']) {
                    $l++;
                }
                $lanes[$l] = $g['c1'];
                $segs[$k]['lane'] = $l;
            }
            $hasHol = collect($week)->contains(fn ($c) => $c['holiday']);
            $top = $hasHol ? 58 : 32;
            // show at most 3 people per day; the rest become "+N more" (click the day to see everyone)
            $limit = 3;
            $more = array_fill(0, 7, 0);
            foreach ($segs as $g) {
                if ($g['lane'] >= $limit) {
                    for ($c = $g['c0']; $c <= $g['c1']; $c++) {
                        $more[$c]++;
                    }
                }
            }
            $segs = array_values(array_filter($segs, fn ($g) => $g['lane'] < $limit));
            $shown = min(count($lanes), $limit);
            $bars[] = ['segs' => $segs, 'top' => $top, 'more' => $more, 'limit' => $limit, 'height' => max(76, $top + 2 + $shown * 24 + (array_sum($more) > 0 ? 24 : 0) + 8)];
            $weeks[] = $week;
        }
        $sel = CarbonImmutable::parse($this->calDay);
        $selHol = WorkCalendar::holidayName($sel);
        $dayList = (! WorkCalendar::isWorkWeekday($sel) || $selHol) ? collect() : $reqs->filter(fn ($r) => $r->covers($sel))->sortBy(fn ($r) => $r->employee->name)->values();

        return ['weeks' => $weeks, 'bars' => $bars, 'people' => $reqs->pluck('employee_id')->unique()->count(), 'day' => ['date' => $sel, 'holiday' => $selHol, 'weekend' => $sel->isWeekend(), 'list' => $dayList]];
    }

    /** Rule 8: each person's annual leave picture, so the department leader can plan clearing it. */
    private function planning(Collection $people): Collection
    {
        $year = (int) today()->format('Y');
        $beforeApril = today()->format('md') <= '0331';

        return $people->where('is_system', false)->filter(fn (Employee $e) => ! in_array($e->status->value, ['Intern', 'Probation'], true))->map(function (Employee $e) use ($year, $beforeApril) {
            $ent = Leave::entitlement($e, 'Annual', $year);
            $carry = Leave::carried($e, $year);
            $used = Leave::used($e, 'Annual', $year);
            $left = Leave::left($e, 'Annual', $year);
            $future = (float) LeaveRequest::where('employee_id', $e->id)->where('type', 'Annual')->whereIn('status', ['Pending', 'Approved'])->whereDate('from_on', '>=', today())->sum('days');
            $atRisk = $beforeApril ? max(0.0, $carry - $used) : 0.0;     // carried days that vanish after 31 March
            $unplanned = max(0.0, $left - $future);

            return ['e' => $e, 'ent' => $ent, 'carry' => $carry, 'used' => $used, 'left' => $left, 'planned' => $future, 'unplanned' => $unplanned, 'atRisk' => $atRisk];
        })->sortByDesc(fn ($r) => [$r['atRisk'], $r['unplanned']])->values();
    }

    private function birthdays(): Collection
    {
        $m = $this->selectedBdMonth();
        $year = $m->year;
        $gifts = BirthdayGift::where('year', $year)->get()->keyBy('employee_id');
        $leaves = LeaveRequest::where('type', 'Birthday')->whereIn('status', ['Pending', 'Approved'])->whereYear('from_on', $year)->whereMonth('from_on', $m->month)->get()->groupBy('employee_id');
        $q = mb_strtolower(trim($this->search));
        $thisMonth = $m->format('Y-m') === today()->format('Y-m');

        return Employee::active()->with('department')->whereNotNull('date_of_birth')->whereMonth('date_of_birth', $m->month)->get()
            ->filter(fn (Employee $e) => $q === '' || str_contains(mb_strtolower($e->name.' '.$e->code.' '.$e->department->name), $q))
            ->map(function (Employee $e) use ($m, $year, $gifts, $leaves, $thisMonth) {
                $bday = Leave::birthday($e, $year);
                $over = $m->endOfMonth()->lt(today());
                $mine = $leaves->get($e->id, collect());
                if ($mine->contains('status', 'Pending')) {
                    [$leaveLabel, $leaveBadge, $leaveState] = ['Waiting For Approval', 'b-amber', 'Booked'];
                } elseif ($mine->isNotEmpty()) {
                    $r = $mine->first();
                    $taken = $r->from_on->lte(today());
                    [$leaveLabel, $leaveBadge, $leaveState] = [($taken ? 'Taken ' : 'Booked ').$r->from_on->format('j M').($r->half ? ' (Half Day)' : ''), $taken ? 'b-green' : 'b-blue', $taken ? 'Used' : 'Booked'];
                } else {
                    [$leaveLabel, $leaveBadge, $leaveState] = $over ? ['Not Used — Expired', 'b-grey', 'Expired'] : ['Not Used Yet', 'b-purple', 'Not used'];
                }
                $gift = $gifts->get($e->id);
                $giftState = $gift ? 'Given' : ($over ? 'Overdue' : 'Pending');
                $giftLabel = $gift ? 'Given '.$gift->given_on->format('j M').($gift->reward ? ' · '.$gift->reward : '') : ($over ? 'Overdue' : ($thisMonth ? 'To Give' : 'Upcoming'));

                return ['e' => $e, 'bday' => $bday, 'leave' => $leaveState, 'leaveLabel' => $leaveLabel, 'leaveBadge' => $leaveBadge, 'days' => $mine->sum('days'), 'gift' => $gift, 'giftState' => $giftState, 'giftLabel' => $giftLabel,
                    'giftBadge' => $gift ? 'b-green' : ($over ? 'b-red' : ($thisMonth ? 'b-amber' : 'b-grey'))];
            })->sortBy(fn ($row) => $row['bday']->day)->values();
    }

    public function render()
    {
        $me = $this->me();
        $people = Employee::visibleTo($me)->active()->get();
        $scopeIds = $people->pluck('id');

        $mine = $this->filtered($this->requestsQuery()->where('employee_id', $me->id)->get());
        $toApprove = collect();
        $mcQueue = collect();
        if (in_array($this->tab, ['approve'], true)) {
            $toApprove = $this->filtered($this->requestsQuery()->where('status', 'Pending')->get()->filter(fn ($r) => $me->canDecideLeave($r))->values());
            if ($me->isHr()) {
                $mcQueue = $this->filtered($this->requestsQuery()->where('mc_status', 'Pending check')->whereNotIn('status', ['Rejected', 'Cancelled'])->get()->reject(fn ($r) => $toApprove->contains('id', $r->id))->values());
            }
        }
        $everyone = collect();
        if ($this->tab === 'everyone') {
            $everyone = $this->filtered($this->requestsQuery()->whereIn('employee_id', $scopeIds)->get());
        }

        $approveCount = LeaveRequest::with('employee')->where('status', 'Pending')->get()->filter(fn ($r) => $me->canDecideLeave($r))->count()
            + ($me->isHr() ? LeaveRequest::where('mc_status', 'Pending check')->whereNotIn('status', ['Rejected', 'Cancelled', 'Pending'])->count() : 0);

        $notices = ($me->isGm() || $me->isHr()) && $this->tab === 'approve'
            ? LeaveRequest::with(['employee', 'acknowledgedBy'])->where('auto_recorded', true)->whereDate('to_on', '>=', today())->orderBy('from_on')->get()->reject(fn ($r) => $r->acknowledgedBy->contains('id', $me->id))
            : collect();

        $birthdayLeft = Leave::isBirthdayMonth($me) ? Leave::birthdayLeft($me) : null;
        $limited = ! ($me->seesAll() || $me->isHead());   // staff see which department colleagues are away, as names only
        $cal = $this->tab === 'calendar' ? $this->calendar($limited ? Employee::active()->where('department_id', $me->department_id)->get() : $people, $limited ? $me : null) : null;
        $planning = $this->tab === 'planning' && ($me->seesAll() || $me->isHead()) ? $this->planning($people) : collect();
        $birthdays = $this->tab === 'birthdays' && $me->seesAll() ? $this->birthdays() : collect();

        $everyoneTab = $me->seesAll() || $me->isHead();

        return view('livewire.leave.index', [
            'me' => $me,
            'calLimited' => $limited, 'carriedNow' => today()->format('md') <= '0331' ? Leave::carried($me, (int) today()->format('Y')) : 0.0, 'planning' => $planning,
            'mine' => $mine,
            'toApprove' => $toApprove, 'mcQueue' => $mcQueue, 'everyone' => $everyone, 'notices' => $notices,
            'approveCount' => $approveCount,
            'weeks' => $cal['weeks'] ?? [], 'bars' => $cal['bars'] ?? [], 'calPeople' => $cal['people'] ?? 0, 'calDayInfo' => $cal['day'] ?? null,
            'monthDate' => $this->selectedMonth(),
            'bdMonthDate' => $this->selectedBdMonth(),
            'birthdays' => $birthdays,
            'bdWeeks' => $this->tab === 'birthdays' && $this->bdView === 'calendar' ? $this->birthdayWeeks($birthdays) : [],
            'bdStats' => [
                'total' => $birthdays->count(), 'toGive' => $birthdays->where('gift', null)->count(), 'given' => $birthdays->whereNotNull('gift')->count(),
                'leave' => $birthdays->filter(fn ($b) => in_array($b['leave'], ['Used', 'Booked'], true))->count(),
                'overdue' => $this->selectedBdMonth()->endOfMonth()->lt(today()),
            ],
            'balances' => [
                'Annual' => Leave::left($me, 'Annual'), 'Sick' => Leave::left($me, 'Sick'), 'Other' => Leave::left($me, 'Other'),
                'Unpaid' => Leave::used($me, 'Unpaid'),
            ],
            'ent' => collect(['Annual', 'Sick', 'Other'])->mapWithKeys(fn ($t) => [$t => \App\Support\Leave::entitlement($me, $t)])->all(),
            'birthdayLeft' => $birthdayLeft,
            'birthdayDate' => Leave::birthdayLeaveDate($me),
            'summary' => $this->requestOpen ? $this->summary() : null,
            'types' => $this->editId
                ? (in_array($this->rType, ['Sick', 'Birthday'], true) ? [$this->rType] : ['Annual', 'Unpaid', 'Other'])
                : array_values(array_filter(LeaveRequest::TYPES, fn ($t) => $t !== 'Birthday' || ($birthdayLeft ?? 0) > 0)),
            'editing' => $this->editId ? LeaveRequest::with('employee')->find($this->editId) : null,
            'allTypes' => LeaveRequest::TYPES,
            'canBirthdays' => $me->seesAll(),
            'canEveryone' => $everyoneTab,
            'canApproveTab' => $everyoneTab || $approveCount > 0,
            'selectedCount' => count($this->selected),
            'giftPerson' => $this->giftFor ? Employee::find($this->giftFor) : null,
            'rewardChoices' => Leave::rewardChoices(),
            'departments' => $me->seesAll() ? Department::orderBy('name')->get() : collect(),
            'bulkRows' => $this->bulkAsk ? $this->eligible($this->bulkAsk, $this->selectedRequests()) : collect(),
            'bulkLeft' => $this->bulkAsk ? $this->selectedRequests()->count() - $this->eligible($this->bulkAsk, $this->selectedRequests())->count() : 0,
            'rejectRows' => $this->rejecting === 'bulk' ? $this->eligible('no', $this->selectedRequests()) : collect(),
            'mcRows' => $this->mcNoFor === 'bulk' ? $this->eligible('mcno', $this->selectedRequests()) : collect(),
        ]);
    }
}
