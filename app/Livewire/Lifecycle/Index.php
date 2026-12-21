<?php

namespace App\Livewire\Lifecycle;

use App\Enums\EmploymentStatus as S;
use App\Enums\Level;
use App\Models\Employee;
use App\Support\Audit;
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

    #[Url(except: '')]
    public string $dept = '';

    #[Url(except: '')]
    public string $lvl = '';

    /** @var array<int, string> */
    public array $selected = [];

    public ?string $modal = null;          // confirm | extend | notpassed | convert | endintern | howto | bulk-confirm | bulk-extend | bulk-convert

    public ?int $targetId = null;

    public string $months = '1';

    public string $reason = '';

    public string $lastDay = '';

    public string $salary = '';

    public string $level = 'Junior 1';

    public function mount(): void
    {
        abort_unless(Auth::user()->employee->canRecruit(), 403);
    }

    private function me(): Employee
    {
        return Auth::user()->employee;
    }

    /** The selected people this person may decide about. */
    private function picked(): \Illuminate\Support\Collection
    {
        $me = $this->me();

        return Employee::whereIn('id', array_map('intval', $this->selected))->whereIn('status', [S::Intern->value, S::Probation->value, S::PromotionProbation->value])->get()
            ->filter(fn ($e) => $me->canDecideLifecycle($e))->values();
    }

    public function openBulk(string $kind): void
    {
        $this->resetValidation();
        $isIntern = fn ($e) => $e->status === S::Intern;
        $el = $this->picked()->filter(fn ($e) => $kind === 'convert' ? $isIntern($e) : ! $isIntern($e));
        if ($el->isEmpty()) {
            $this->dispatch('toast', message: $kind === 'convert' ? 'Select interns first' : 'Select people on probation first', error: true);

            return;
        }
        $this->months = $kind === 'convert' ? '3' : '1';
        $this->reason = '';
        $this->level = 'Junior 1';
        $this->targetId = null;
        $this->modal = 'bulk-'.$kind;
    }

    public function bulkRun(): void
    {
        $me = $this->me();
        $kind = substr((string) $this->modal, 5);
        $all = $this->picked();
        $el = $all->filter(fn ($e) => $kind === 'convert' ? $e->status === S::Intern : $e->status !== S::Intern);
        if ($kind === 'extend') {
            $this->validate(['months' => ['required', 'in:1,2,3'], 'reason' => ['required', 'string', 'min:3', 'max:200']], [], ['reason' => 'reason']);
        } elseif ($kind === 'convert') {
            $this->validate(['months' => ['required', 'in:1,2,3,6'], 'level' => ['required', 'in:Junior 1,Junior 2,Senior 1']]);
        }
        $done = 0;
        foreach ($el as $e) {
            try {
                match ($kind) {
                    'confirm' => Lifecycle::confirm($e, $me),
                    'extend' => Lifecycle::extend($e, (int) $this->months, trim($this->reason), $me),
                    'convert' => Lifecycle::convertIntern($e, Level::from($this->level), $me, (int) $this->months),
                };
                $done++;
            } catch (ValidationException) {
            }
        }
        $skipped = $all->count() - $done;
        $this->selected = [];
        $this->close();
        $this->dispatch('toast', message: ['confirm' => 'Confirmed', 'extend' => 'Extended', 'convert' => 'Converted'][$kind].' '.$done.($skipped ? " · skipped {$skipped} (not eligible)" : ''), error: ! $done);
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    public function exportCsv()
    {
        $me = $this->me();
        $es = Employee::with('department')->whereIn('id', array_map('intval', $this->selected))->get()->filter(fn ($e) => $me->canDecideLifecycle($e) || $me->seesAll());
        if ($es->isEmpty()) {
            $this->dispatch('toast', message: 'Nothing selected', error: true);

            return null;
        }
        Audit::record('Exported', 'people.csv', $es->count().' rows exported');

        return response()->streamDownload(function () use ($es) {
            $o = fopen('php://output', 'w');
            fputcsv($o, ['ID', 'Name', 'Department', 'Level', 'Status', 'Period start', 'Period end', 'Extensions']);
            foreach ($es as $e) {
                fputcsv($o, [$e->code, $e->name, $e->department->name, $e->level->value, $e->status->value, $e->period_start?->format('Y-m-d'), $e->period_end?->format('Y-m-d'), $e->extensions()->count()]);
            }
            fclose($o);
        }, 'probation.csv', ['Content-Type' => 'text/csv']);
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
        $this->months = $modal === 'convert' ? '3' : '1';
        $this->reason = '';
        $this->lastDay = today()->addDays(14)->format('Y-m-d');
        $this->level = 'Junior 1';
        $me = $this->me();
        $t = $id ? Employee::find($id) : null;
        $this->salary = $t && $me->seesAll() && $me->canSeeSensitive($t) ? number_format($t->salary_sen / 100, 2, '.', '') : '';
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
        $this->run(fn ($e, $me) => Lifecycle::confirm($e, $me, $this->salary), 'Confirmed');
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
        $this->validate(['level' => ['required', 'in:Junior 1,Junior 2,Senior 1'], 'months' => ['required', 'in:1,2,3,6']]);
        $this->run(fn ($e, $me) => Lifecycle::convertIntern($e, Level::from($this->level), $me, (int) $this->months, $this->salary), 'Converted to probation');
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
        })->when($this->dept && $me->seesAll(), fn ($r) => $r->where('department_id', (int) $this->dept))
            ->when($this->lvl, fn ($r) => $r->filter(fn ($e) => $e->level->value === $this->lvl))
            ->filter(fn ($e) => trim($this->search) === '' || str_contains(mb_strtolower($e->name.' '.$e->code.' '.$e->department->name), mb_strtolower(trim($this->search))))->values();

        return view('livewire.lifecycle.index', [
            'me' => $me, 'rows' => $rows,
            'departments' => $me->seesAll() ? \App\Models\Department::where('code', '!=', 'EXEC')->orderBy('name')->get() : collect(),
            'levels' => ['Head of Dept', 'Senior 2', 'Senior 1', 'Junior 2', 'Junior 1', 'Intern'],
            'selectable' => $rows->filter(fn ($e) => $me->canDecideLifecycle($e))->pluck('id')->map(fn ($i) => (string) $i)->all(),
            'picked' => in_array($this->modal, ['bulk-confirm', 'bulk-extend', 'bulk-convert'], true) ? $this->picked() : collect(),
            'counts' => ['all' => $all->count(), 'int' => $all->where('status', S::Intern)->count(), 'pro' => $all->where('status', S::Probation)->count(), 'prm' => $all->where('status', S::PromotionProbation)->count()],
            'target' => $this->targetId ? Employee::find($this->targetId) : null,
        ]);
    }
}
