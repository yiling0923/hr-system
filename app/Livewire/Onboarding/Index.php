<?php

namespace App\Livewire\Onboarding;

use App\Models\Onboarding;
use App\Models\OnboardingTask;
use App\Support\Audit;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;

/** New joiners and their checklists. Everyone who can see the person sees the list; only HR ticks tasks. */
class Index extends Component
{
    #[Url(except: '')]
    public string $focus = '';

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

        if ($task->done_at) {
            $task->update(['done_at' => null, 'done_by' => null]);
            Audit::record('Onboarding Task Undone', $onb->employee->name, $task->title, $onb->employee);
        } else {
            $task->update(['done_at' => now(), 'done_by' => $me->id]);
            Audit::record('Onboarding Task Done', $onb->employee->name, $task->title, $onb->employee);
        }

        $left = $onb->tasks()->whereNull('done_at')->count();
        if ($left === 0 && $onb->status !== 'Completed') {
            $onb->update(['status' => 'Completed', 'completed_at' => now()]);
            Audit::record('Onboarding Completed', $onb->employee->name, 'All tasks done', $onb->employee);
            $this->dispatch('toast', message: "{$onb->employee->name}: onboarding completed");
        } elseif ($left > 0 && $onb->status === 'Completed') {
            $onb->update(['status' => 'Open', 'completed_at' => null]);
        }
    }

    public function render()
    {
        $me = Auth::user()->employee;
        $all = Onboarding::with(['employee.department', 'tasks'])
            ->whereHas('employee', fn ($q) => $me->seesAll() ? $q : $q->where('department_id', $me->department_id))
            ->get()->sortBy(fn ($o) => [$o->status === 'Open' ? 0 : 1, $o->employee->code === $this->focus ? 0 : 1, -$o->employee->joined_on?->timestamp]);

        return view('livewire.onboarding.index', [
            'me' => $me,
            'open' => $all->where('status', 'Open')->values(),
            'done' => $all->where('status', 'Completed')->values(),
            'canTick' => $me->isHr(),
        ]);
    }
}
