<?php

namespace App\Livewire\People;

use App\Enums\EmploymentStatus;
use App\Enums\Level;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeHistory;
use App\Rules\Money;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The People list: search, filters, sort arrows (browser side), bulk edit and CSV export. */
class Index extends Component
{
    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'dept', except: '')]
    public string $department = '';

    #[Url(except: '')]
    public string $level = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $team = '';

    #[Url(except: '')]
    public string $manager = '';

    /** @var array<int, string> ticked row ids */
    public array $selected = [];

    // bulk edit form
    public bool $bulkOpen = false;

    public string $bDept = '';

    public string $bMgr = '';

    public string $bTeam = '';

    public bool $bClearTeam = false;

    public string $bSalaryMode = '';

    public string $bSalaryValue = '';

    public string $bReason = '';

    public function mount()
    {
        $me = Auth::user()->employee;
        if (! ($me->seesAll() || $me->isHead())) {
            return $this->redirectRoute('people.show', ['employee' => $me->code]);
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'department', 'level', 'status', 'team', 'manager');
        $this->selected = [];
    }

    public function updated($name): void
    {
        // a changed search or filter starts a fresh selection, so nobody bulk-edits rows they can no longer see
        if (in_array($name, ['search', 'department', 'level', 'status', 'team', 'manager'], true)) {
            $this->selected = [];
        }
    }

    private function me(): Employee
    {
        return Auth::user()->employee;
    }

    /** The rows currently shown (visible to this person, then searched and filtered). */
    private function query(): Builder
    {
        $me = $this->me();
        $q = Employee::visibleTo($me)->with(['department', 'manager'])->orderBy('code');

        $q->when($this->department, fn ($q) => $q->where('department_id', $this->department))
            ->when($this->level, fn ($q) => $q->where('level', $this->level))
            ->when($this->status, fn ($q) => $q->where('status', $this->status))
            ->when($this->team, fn ($q) => $q->where('team', $this->team))
            ->when($this->manager, fn ($q) => $q->where('manager_id', $this->manager));

        if (trim($this->search) !== '') {
            $term = trim($this->search);
            // spaces and hyphens are ignored, so "ln001" finds LN-001
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], str_replace([' ', '-'], '', mb_strtolower($term))).'%';
            $n = fn ($c) => "lower(replace(replace(coalesce($c,''), ' ', ''), '-', ''))";
            $q->where(function ($w) use ($like, $term, $me, $n) {
                $w->whereRaw($n('name').' like ?', [$like])->orWhereRaw($n('code').' like ?', [$like])->orWhereRaw($n('work_email').' like ?', [$like])
                    ->orWhereRaw($n('team').' like ?', [$like])->orWhereHas('department', fn ($d) => $d->whereRaw($n('name').' like ?', [$like]));
                if ($me->seesAll()) {
                    $w->orWhereRaw($n('personal_email').' like ?', [$like]);
                    // IC and passport numbers are encrypted, so they are found by their exact number
                    $w->orWhere('id_number_hash', hash_hmac('sha256', Employee::normaliseId($term), config('app.key')));
                }
            });
        }

        return $q;
    }

    public function selectAll(): void
    {
        $this->selected = $this->query()->pluck('id')->map(fn ($i) => (string) $i)->all();
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    /** CSV of the ticked rows, or of everything currently shown when none are ticked. */
    public function exportCsv(): StreamedResponse
    {
        $me = $this->me();
        $rows = $this->selectedRows() ?? $this->query()->get();
        $sensitive = $me->seesAll();

        Audit::record('People Exported', 'People', $rows->count().' '.($rows->count() === 1 ? 'person' : 'people').' exported to CSV');

        return response()->streamDownload(function () use ($rows, $me, $sensitive) {
            $out = fopen('php://output', 'w');
            $head = ['ID', 'Name', 'Department', 'Team', 'Level', 'Status', 'Manager', 'Joined', 'Work E-mail'];
            if ($sensitive) {
                array_push($head, 'Personal E-mail', 'ID Type', 'IC / Passport Number', 'Monthly Salary (RM)');
            }
            fputcsv($out, $head);
            foreach ($rows as $e) {
                $line = [$e->code, $e->name, $e->department->name, $e->team, $e->level->value, $e->status->value, $e->manager?->name, $e->joined_on?->format('Y-m-d'), $e->work_email];
                if ($sensitive) {
                    $see = $me->canSeeSensitive($e);
                    array_push($line, $e->personal_email, $e->id_type === 'passport' ? 'Passport' : 'IC', $see ? $e->id_number : '', $see ? number_format($e->salary_sen / 100, 2, '.', '') : '');
                }
                // a leading = + - @ in a cell can run as a formula in a spreadsheet, so those cells are made safe
                fputcsv($out, array_map(fn ($c) => is_string($c) && preg_match('/^[=+\-@]/', $c) ? "'".$c : $c, $line));
            }
            fclose($out);
        }, 'people-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    /** @return \Illuminate\Support\Collection<int, Employee>|null */
    private function selectedRows()
    {
        if (! $this->selected) {
            return null;
        }

        // only rows this person can see AND that are currently shown
        return $this->query()->whereIn('id', $this->selected)->get();
    }

    // ---- bulk extend probation (HR, GM, CEO, and a Head for their own department) ----

    public bool $extOpen = false;

    public string $extMonths = '1';

    public string $extReason = '';

    private function extendable()
    {
        $me = $this->me();

        return ($this->selectedRows() ?? collect())->filter(fn ($e) => in_array($e->status, [EmploymentStatus::Probation, EmploymentStatus::PromotionProbation], true) && $me->canDecideLifecycle($e));
    }

    public function openExtend(): void
    {
        if (! $this->selected) {
            return;
        }
        if ($this->extendable()->isEmpty()) {
            $this->dispatch('toast', message: 'Select people on probation first', error: true);

            return;
        }
        $this->reset('extMonths', 'extReason');
        $this->resetValidation();
        $this->extOpen = true;
    }

    public function closeExtend(): void
    {
        $this->extOpen = false;
    }

    public function applyExtend(): void
    {
        $this->validate(['extMonths' => ['required', 'in:1,2,3'], 'extReason' => ['required', 'string', 'min:3', 'max:200']], [], ['extMonths' => 'length', 'extReason' => 'reason']);
        $me = $this->me();
        $all = $this->selectedRows() ?? collect();
        $ok = $this->extendable();
        $done = 0;
        foreach ($ok as $e) {
            try {
                \App\Support\Lifecycle::extend($e, (int) $this->extMonths, trim($this->extReason), $me);
                $done++;
            } catch (\Illuminate\Validation\ValidationException) {
            }
        }
        $skipped = $all->count() - $done;
        $this->extOpen = false;
        $this->selected = [];
        $this->dispatch('toast', message: "Extended {$done}".($skipped ? " · skipped {$skipped} (not eligible)" : ''), error: ! $done);
    }

    // ---- bulk edit (CEO, GM and HR) ----

    public function openBulk(): void
    {
        abort_unless($this->me()->seesAll(), 403);
        if ($this->selected) {
            $this->reset('bDept', 'bMgr', 'bTeam', 'bClearTeam', 'bSalaryMode', 'bSalaryValue', 'bReason');
            $this->resetValidation();
            $this->bulkOpen = true;
        }
    }

    public function closeBulk(): void
    {
        $this->bulkOpen = false;
    }

    public function applyBulk(): void
    {
        $me = $this->me();
        abort_unless($me->seesAll(), 403);

        $this->validate([
            'bReason' => ['required', 'string', 'min:3', 'max:500'],
            'bDept' => ['nullable', 'exists:departments,id'],
            'bMgr' => ['nullable', fn ($a, $v, $fail) => ($v === '' || $v === 'auto' || Employee::whereKey($v)->exists()) ?: $fail('Choose a person from the list.')],
            'bTeam' => ['nullable', 'string', 'max:60'],
            'bSalaryMode' => ['nullable', 'in:set,pct,amt'],
            'bSalaryValue' => [$this->bSalaryMode ? 'required' : 'nullable', new Money],
        ], [], ['bReason' => 'reason', 'bSalaryValue' => 'salary value']);

        if (! ($this->bDept || $this->bMgr || trim($this->bTeam) !== '' || $this->bClearTeam || $this->bSalaryMode)) {
            $this->addError('bReason', 'Choose at least one change.');

            return;
        }

        $rows = $this->selectedRows() ?? collect();
        $bulkId = 'BE-'.now()->format('ymd-His');
        $done = 0;
        $skipped = 0;

        DB::transaction(function () use ($rows, $me, $bulkId, &$done, &$skipped) {
            foreach ($rows as $e) {
                // the GM cannot bulk-edit the CEO's record; HR and CEO can edit everyone
                if ($me->editMode($e) !== 'full') {
                    $skipped++;

                    continue;
                }
                $changes = [];
                $salaryLine = null;
                $update = [];

                if ($this->bDept && (int) $this->bDept !== $e->department_id) {
                    $new = Department::find($this->bDept);
                    $changes[] = "department {$e->department->name} → {$new->name}";
                    $update['department_id'] = $new->id;
                    if (trim($this->bTeam) === '' && ! $this->bClearTeam && $e->team) {
                        $changes[] = "team {$e->team} → —";
                        $update['team'] = null;
                    }
                    if (! $this->bMgr) {
                        $m = Employee::defaultManagerFor($e, $new);
                        if ($m && $m->id !== $e->manager_id) {
                            $changes[] = 'reports to '.($e->manager?->name ?? '—').' → '.$m->name;
                            $update['manager_id'] = $m->id;
                        }
                    }
                }
                if ($this->bMgr) {
                    $dept = Department::find($update['department_id'] ?? $e->department_id);
                    $m = $this->bMgr === 'auto' ? Employee::defaultManagerFor($e, $dept) : Employee::find($this->bMgr);
                    if ($m && $m->id !== $e->id && $m->id !== $e->manager_id && ! $this->reportsUpTo($m, $e)) {
                        $changes[] = 'reports to '.($e->manager?->name ?? '—').' → '.$m->name;
                        $update['manager_id'] = $m->id;
                    }
                }
                if ($this->bClearTeam && $e->team) {
                    $changes[] = "team {$e->team} → —";
                    $update['team'] = null;
                } elseif (trim($this->bTeam) !== '' && trim($this->bTeam) !== $e->team) {
                    $changes[] = 'team '.($e->team ?: '—').' → '.trim($this->bTeam);
                    $update['team'] = trim($this->bTeam);
                }
                if ($this->bSalaryMode && $me->canSeeSensitive($e)) {
                    $v = (float) $this->bSalaryValue;
                    $old = $e->salary_sen;
                    $new = (int) round(match ($this->bSalaryMode) {
                        'set' => $v * 100,
                        'pct' => $old * (1 + $v / 100),
                        'amt' => $old + $v * 100,
                    });
                    if ($new !== $old) {
                        $salaryLine = 'Salary RM '.number_format($old / 100, 2).' → RM '.number_format($new / 100, 2);
                        $changes[] = 'salary changed';
                        $update['salary_sen'] = $new;
                    }
                }
                if (! $update) {
                    $skipped++;

                    continue;
                }

                $e->update($update);
                $note = 'Reason: '.trim($this->bReason);
                Audit::record('Bulk Edit', $e->name, "{$bulkId}: ".implode('; ', $changes).". {$note}", $e);
                EmployeeHistory::create(['employee_id' => $e->id, 'kind' => 'bulk edit', 'text' => 'Bulk edit: '.implode('; ', $changes), 'effective_on' => today(), 'actor_id' => $me->id]);
                if ($salaryLine) {
                    EmployeeHistory::create(['employee_id' => $e->id, 'kind' => 'salary', 'text' => $salaryLine, 'effective_on' => today(), 'actor_id' => $me->id]);
                }
                $done++;
            }
        });

        $this->bulkOpen = false;
        $this->selected = [];
        $this->dispatch('toast', message: "{$bulkId}: updated {$done} ".($done === 1 ? 'person' : 'people').($skipped ? " · {$skipped} unchanged" : ''));
    }

    /** True when $person (directly or further up) already reports to $boss: making $person the boss's manager would make a loop. */
    private function reportsUpTo(Employee $person, Employee $boss): bool
    {
        $cur = $person;
        for ($i = 0; $i < 20 && $cur; $i++) {
            if ($cur->id === $boss->id) {
                return true;
            }
            $cur = $cur->manager;
        }

        return false;
    }

    public function render()
    {
        $me = $this->me();
        $rows = $this->query()->get();
        $visible = Employee::visibleTo($me);

        return view('livewire.people.index', [
            'me' => $me,
            'rows' => $rows,
            'total' => (clone $visible)->count(),
            'departments' => $me->seesAll() ? Department::orderBy('name')->get() : collect(),
            'levels' => Level::cases(),
            'statuses' => EmploymentStatus::cases(),
            'teams' => (clone $visible)->whereNotNull('team')->distinct()->orderBy('team')->pluck('team'),
            'managers' => Employee::whereIn('id', (clone $visible)->whereNotNull('manager_id')->distinct()->pluck('manager_id'))->orderBy('name')->get(['id', 'name']),
            'bulkManagers' => $this->bulkOpen ? Employee::active()->orderBy('name')->get()->filter(fn ($e) => $e->level->rank() <= Level::Senior1->rank()) : collect(),
            'selectedRows' => $this->bulkOpen ? ($this->selectedRows() ?? collect()) : collect(),
            'filtered' => $this->search !== '' || $this->department !== '' || $this->level !== '' || $this->status !== '' || $this->team !== '' || $this->manager !== '',
            'canBulk' => $me->seesAll(),
            'extendRows' => $this->extOpen ? $this->extendable() : collect(),
            'dups' => Employee::query()->get(['id', 'name'])->groupBy(fn ($e) => str_replace([' ', '-'], '', mb_strtolower($e->name)))->filter(fn ($g) => $g->count() > 1)->flatten()->pluck('id')->all(),
        ]);
    }
}
