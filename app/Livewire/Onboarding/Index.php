<?php

namespace App\Livewire\Onboarding;

use App\Models\EmployeeExit;
use App\Models\ExitTask;
use App\Models\Onboarding;
use App\Models\OnboardingTask;
use App\Support\Audit;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;

/** New joiners and their checklists. Everyone who can see the person sees the list; only HR ticks tasks. */
class Index extends Component
{
    /** A finished checklist stays on this page this many days, then it is hidden (its history stays on the profile and in the audit history). */
    public const SHOW_COMPLETED_DAYS = 7;

    #[Url(except: '')]
    public string $focus = '';

    #[Url(except: 'onboarding')]
    public string $tab = 'onboarding';

    /** Code of the person just hired: shows the step-by-step banner until it is dismissed. */
    #[Url(except: '')]
    public string $new = '';

    /** Cards whose checklist is opened inside the card. */
    public array $openIds = [];

    /** The card whose ⋯ menu is open. */
    public ?int $menuId = null;

    /** @param int|string $id an onboarding id, or 'x12' for an exit checklist */
    public function toggleOpen(int|string $id): void
    {
        $this->openIds = in_array($id, $this->openIds, true) ? array_values(array_diff($this->openIds, [$id])) : [...$this->openIds, $id];
    }

    public function toggleMenu(int $id): void
    {
        $this->menuId = $this->menuId === $id ? null : $id;
    }

    public function closeMenu(): void
    {
        $this->menuId = null;
    }

    public function dismissBanner(): void
    {
        $this->new = '';
    }

    public function mount(): void
    {
        abort_unless(Auth::user()->employee->canRecruit(), 403);
    }

    public function toggle(int $taskId): void
    {
        $me = Auth::user()->employee;
        abort_unless($me->isHr(), 403, 'Only HR can tick onboarding tasks.');
        $task = OnboardingTask::findOrFail($taskId);
        $onb = Onboarding::with('employee')->findOrFail($task->onboarding_id);
        if ($task->key === 'form_signed') {
            $this->dispatch('toast', message: 'This ticks itself when the Employee information form is saved', error: true);

            return;
        }

        if ($task->done_at) {
            $task->update(['done_at' => null, 'done_by' => null]);
            Audit::record('Onboarding Task Undone', $onb->employee->name, $task->title, $onb->employee);
        } else {
            $task->update(['done_at' => now(), 'done_by' => $me->id]);
            Audit::record('Onboarding Task Done', $onb->employee->name, $task->title, $onb->employee);
        }

        if ($onb->refreshStatus()) {
            $this->dispatch('toast', message: "{$onb->employee->name}: onboarding completed");
        }
    }

    /** Step 1 of the new-joiner guide: the blank form has been sent. */
    public function markFormSent(int $onboardingId): void
    {
        $me = Auth::user()->employee;
        abort_unless($me->isHr(), 403);
        $onb = Onboarding::with('employee')->findOrFail($onboardingId);
        $task = $onb->tasks()->where('key', 'form_sent')->first();
        if ($task && ! $task->done_at) {
            $this->toggle($task->id);
        }
    }

    /** Send the new hire their private link to fill in and sign the form online. */
    public function sendFormLink(int $onboardingId): void
    {
        $me = Auth::user()->employee;
        abort_unless($me->canFillInformationForm(), 403);
        $onb = Onboarding::with('employee')->findOrFail($onboardingId);
        try {
            $s = \App\Support\FormLinks::send($me, $onb->employee);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->dispatch('toast', message: $e->errors()['form'][0], error: true);

            return;
        }
        $this->dispatch('toast', message: 'Link sent to '.$onb->employee->personal_email);
    }

    /** Make a fresh private link without e-mailing it, and hand it to the browser to copy. */
    public function copyFormLink(int $employeeId): void
    {
        $me = Auth::user()->employee;
        abort_unless($me->canFillInformationForm(), 403);
        $emp = \App\Models\Employee::findOrFail($employeeId);
        try {
            $s = \App\Support\FormLinks::send($me, $emp, null, false, false);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->dispatch('toast', message: $e->errors()['form'][0], error: true);

            return;
        }
        $this->dispatch('copy-link', url: $s->url);
    }

    public function toggleExit(int $taskId): void
    {
        $me = Auth::user()->employee;
        abort_unless($me->isHr(), 403, 'Only HR can tick exit tasks.');
        $task = ExitTask::findOrFail($taskId);
        $exit = EmployeeExit::with('employee')->findOrFail($task->exit_id);
        abort_unless($exit->status === 'Open', 403);

        if ($task->done_at) {
            $task->update(['done_at' => null, 'done_by' => null]);
            Audit::record('Exit Task Undone', $exit->employee->name, $task->title, $exit->employee);
        } else {
            $task->update(['done_at' => now(), 'done_by' => $me->id]);
            Audit::record('Exit Task Done', $exit->employee->name, $task->title, $exit->employee);
        }
    }

    /** Rule 14: what happens to the annual leave left when someone resigns: use it up against the notice (contra) or pay it back. */
    public function setLeaveDecision(int $exitId, string $choice): void
    {
        $me = Auth::user()->employee;
        abort_unless($me->isHr(), 403, 'Only HR can record this decision.');
        abort_unless(in_array($choice, ['', 'Contra', 'Pay back'], true), 422);
        $exit = EmployeeExit::with('employee')->findOrFail($exitId);
        abort_unless($exit->status === 'Open', 403);
        $exit->update(['leave_decision' => $choice ?: null, 'leave_decided_by' => $choice ? $me->id : null]);
        Audit::record('Exit Leave Decision', $exit->employee->name, $choice ? 'Annual leave left: '.$choice : 'Decision cleared', $exit->employee);
        $this->dispatch('toast', message: $choice ? 'Saved: '.$choice : 'Decision cleared');
    }

    /** Close the exit checklist once every task is ticked. */
    public function finishExit(int $exitId): void
    {
        $me = Auth::user()->employee;
        abort_unless($me->isHr(), 403, 'Only HR can complete an exit.');
        $exit = EmployeeExit::with('employee')->findOrFail($exitId);
        abort_unless($exit->status === 'Open', 403);
        if ($exit->tasks()->whereNull('done_at')->exists()) {
            $this->dispatch('toast', message: 'Finish all tasks first', error: true);

            return;
        }
        $exit->update(['status' => 'Completed', 'completed_at' => now()]);
        Audit::record('Exit Completed', $exit->employee->name, 'All exit tasks done', $exit->employee);
        $this->dispatch('toast', message: $exit->employee->name.': exit checklist completed');
    }

    public function render()
    {
        $me = Auth::user()->employee;
        $all = Onboarding::with(['employee.department', 'tasks'])
            ->whereHas('employee', fn ($q) => $me->seesAll() ? $q : $q->where('department_id', $me->department_id))
            ->get()->sortBy(fn ($o) => [$o->status === 'Open' ? 0 : 1, $o->employee->code === $this->focus ? 0 : 1, -$o->employee->joined_on?->timestamp]);

        return view('livewire.onboarding.index', [
            'me' => $me,
            'openIds' => $this->openIds, 'menuId' => $this->menuId,
            'banner' => $this->new ? $all->first(fn ($o) => $o->employee->code === $this->new) : null,
            'open' => $all->where('status', 'Open')->values(),
            'done' => $all->where('status', 'Completed')->filter(fn ($o) => $o->completed_at && $o->completed_at->gte(now()->subDays(self::SHOW_COMPLETED_DAYS)))->values(),
            'canTick' => $me->isHr(),
            'exitsOpen' => EmployeeExit::with(['employee.department', 'tasks'])->where('status', 'Open')
                ->whereHas('employee', fn ($q) => $me->seesAll() ? $q : $q->where('department_id', $me->department_id))->orderBy('last_working_day')->get(),
            'exitsDone' => EmployeeExit::with(['employee.department', 'tasks'])->where('status', 'Completed')->where('completed_at', '>=', now()->subDays(self::SHOW_COMPLETED_DAYS))
                ->whereHas('employee', fn ($q) => $me->seesAll() ? $q : $q->where('department_id', $me->department_id))->orderByDesc('completed_at')->limit(30)->get(),
        ]);
    }
}
