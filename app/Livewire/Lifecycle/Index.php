<?php

namespace App\Livewire\Lifecycle;

use App\Enums\EmploymentStatus as S;
use App\Enums\Level;
use App\Models\Employee;
use App\Support\Lifecycle;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Probation and internship decisions: confirm, extend, not passed, convert, end. */
class Index extends Component
{
    #[Url(except: 'all')]
    public string $tab = 'all';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public ?string $modal = null;          // confirm | extend | notpassed | convert | endintern | howto

    public ?int $targetId = null;

    public string $months = '1';

    public string $reason = '';

    public string $lastDay = '';

    public string $level = 'Junior 1';

    public function mount(): void
    {
        abort_unless(Auth::user()->employee->canRecruit(), 403);
    }

    private function me(): Employee
    {
        return Auth::user()->employee;
    }

    private function target(): Employee
    {
        $e = Employee::findOrFail($this->targetId);
        abort_unless($this->me()->canDecideLifecycle($e), 403);

        return $e;
    }

    public function open(string $modal, ?int $id = null): void
    {
        $this->resetValidation();
        $this->targetId = $id;
        if ($id) {
            $this->target();
        }
        $this->months = '1';
        $this->reason = '';
        $this->lastDay = today()->addDays(14)->format('Y-m-d');
        $this->level = 'Junior 1';
        $this->modal = $modal;
    }

    public function close(): void
    {
        $this->modal = null;
        $this->resetValidation();
    }

    private function run(callable $fn, string $toast): void
    {
        try {
            $fn($this->target(), $this->me());
        } catch (ValidationException $e) {
            $this->addError('reason', collect($e->errors())->flatten()->first());

            return;
        }
        $this->close();
        $this->dispatch('toast', message: $toast);
    }

    public function confirmIt(): void
    {
        $this->run(fn ($e, $me) => Lifecycle::confirm($e, $me), 'Confirmed');
    }

    public function extendIt(): void
    {
        $this->validate(['months' => ['required', 'in:1,2,3'], 'reason' => ['required', 'string', 'min:3', 'max:200']], [], ['months' => 'length', 'reason' => 'reason']);
        $this->run(fn ($e, $me) => Lifecycle::extend($e, (int) $this->months, trim($this->reason), $me), 'Probation extended');
    }

    public function notPassedIt(): void
    {
        $this->validate(['lastDay' => ['required', 'date_format:Y-m-d', 'after_or_equal:today']], [], ['lastDay' => 'last working day']);
        $this->run(fn ($e, $me) => Lifecycle::notPassed($e, $this->lastDay, $me), 'Decision recorded');
    }

    public function convertIt(): void
    {
        $this->validate(['level' => ['required', 'in:Junior 1,Junior 2']]);
        $this->run(fn ($e, $me) => Lifecycle::convertIntern($e, Level::from($this->level), $me), 'Converted to probation');
    }

    public function endInternIt(): void
    {
        $this->validate(['lastDay' => ['required', 'date_format:Y-m-d', 'after_or_equal:today']], [], ['lastDay' => 'last working day']);
        $this->run(fn ($e, $me) => Lifecycle::endInternship($e, $this->lastDay, $me), 'Exit started');
    }

    public function render()
    {
        $me = $this->me();
        $all = Employee::visibleTo($me)->whereIn('status', [S::Intern->value, S::Probation->value, S::PromotionProbation->value])
            ->with(['department'])->withCount('extensions')->orderBy('period_end')->get()
            ->filter(fn ($e) => ! $e->is($me));
        $rows = $all->filter(fn ($e) => match ($this->tab) {
            'int' => $e->status === S::Intern, 'pro' => $e->status === S::Probation, 'prm' => $e->status === S::PromotionProbation, default => true,
        })->filter(fn ($e) => trim($this->search) === '' || str_contains(mb_strtolower($e->name.' '.$e->code.' '.$e->department->name), mb_strtolower(trim($this->search))))->values();

        return view('livewire.lifecycle.index', [
            'me' => $me, 'rows' => $rows,
            'counts' => ['all' => $all->count(), 'int' => $all->where('status', S::Intern)->count(), 'pro' => $all->where('status', S::Probation)->count(), 'prm' => $all->where('status', S::PromotionProbation)->count()],
            'target' => $this->targetId ? Employee::find($this->targetId) : null,
        ]);
    }
}
