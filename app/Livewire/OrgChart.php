<?php

namespace App\Livewire;

use App\Enums\Level;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeHistory;
use App\Support\Audit;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The org chart. Built live from the staff records, so hires, promotions and leavers show by themselves; HR, GM and CEO can also correct a person's place by hand. */
#[Title('Org Chart')]
class OrgChart extends Component
{
    public bool $edit = false;

    public ?int $moveId = null;

    public string $mDept = '';

    public string $mTeam = '';

    public string $mTeamNew = '';

    /** '' = automatic (the Head, else the GM). */
    public string $mManager = '';

    private function me(): Employee
    {
        return Auth::user()->employee;
    }

    public function toggleEdit(): void
    {
        abort_unless($this->me()->seesAll(), 403);
        $this->edit = ! $this->edit;
        $this->moveId = null;
    }

    /** Heads of Department, the GM and the CEO are moved by promotion, not here. */
    private function movable(Employee $e): bool
    {
        return $this->me()->seesAll() && $this->me()->editMode($e) === 'full' && ! in_array($e->level, [Level::Ceo, Level::Gm], true) && ! Department::where('head_employee_id', $e->id)->exists();
    }

    public function openMove(int $id): void
    {
        $e = Employee::active()->findOrFail($id);
        abort_unless($this->edit && $this->movable($e), 403);
        $this->moveId = $e->id;
        $this->mDept = (string) $e->department_id;
        $this->mTeam = (string) $e->team;
        $this->mTeamNew = '';
        $this->mManager = (string) $e->manager_id;
        $this->resetValidation();
    }

    public function closeMove(): void
    {
        $this->moveId = null;
    }

    public function updatedMDept(): void
    {
        $this->mTeam = '';
        $this->mTeamNew = '';
        $this->mManager = '';
    }

    /** Everyone below a person (so nobody can be made to report to their own team). */
    private function below(Employee $e): array
    {
        $ids = [];
        $queue = [$e->id];
        while ($queue) {
            $next = Employee::whereIn('manager_id', $queue)->pluck('id')->diff($ids)->all();
            $ids = array_merge($ids, $next);
            $queue = $next;
        }

        return $ids;
    }

    /** Who a person can report to in a department: its Head, its Seniors, and the GM (when there is no Head, or by choice). */
    private function managerChoices(Employee $e, int $deptId)
    {
        $banned = array_merge([$e->id], $this->below($e));

        return Employee::active()->orderBy('name')->get()
            ->reject(fn ($x) => in_array($x->id, $banned, true))
            ->filter(fn ($x) => $x->level === Level::Gm || ($x->department_id === $deptId && $x->level->rank() <= Level::Senior1->rank()))->values();
    }

    public function saveMove(): void
    {
        $me = $this->me();
        $e = Employee::active()->with('department', 'manager')->findOrFail((int) $this->moveId);
        abort_unless($this->edit && $this->movable($e), 403);
        $team = $this->mTeam === '__new' ? trim($this->mTeamNew) : trim($this->mTeam);
        $this->validate([
            'mDept' => ['required', Rule::exists('departments', 'id')],
            'mTeam' => ['nullable', 'string', 'max:60'],
            'mTeamNew' => [$this->mTeam === '__new' ? 'required' : 'nullable', 'string', 'max:60'],
        ], ['mDept.required' => 'Choose a department.', 'mTeamNew.required' => 'Type the new team name.'], ['mTeamNew' => 'team name']);

        $dept = Department::with('head')->findOrFail((int) $this->mDept);
        $managers = $this->managerChoices($e, $dept->id);
        if ($this->mManager === '') {
            $manager = Employee::defaultManagerFor($e, $dept);
        } else {
            $manager = $managers->firstWhere('id', (int) $this->mManager);
            if (! $manager) {
                $this->addError('mManager', 'Choose someone from the list.');

                return;
            }
        }

        $changes = [];
        $update = [];
        if ($dept->id !== $e->department_id) {
            $update['department_id'] = $dept->id;
            $changes[] = "department {$e->department->name} to {$dept->name}";
        }
        if (($team ?: null) !== ($e->team ?: null)) {
            $update['team'] = $team ?: null;
            $changes[] = $team ? "team to {$team}" : 'no team';
        }
        if ($manager && $manager->id !== $e->manager_id) {
            $update['manager_id'] = $manager->id;
            $changes[] = 'reports to '.$manager->name;
        }
        if (! $update) {
            $this->moveId = null;
            $this->dispatch('toast', message: 'Nothing changed');

            return;
        }
        $e->update($update);
        $text = 'Org chart: '.implode(', ', $changes);
        Audit::record('Org Chart Edited', $e->name, $text, $e);
        EmployeeHistory::create(['employee_id' => $e->id, 'kind' => 'department', 'text' => ucfirst($text), 'effective_on' => today(), 'actor_id' => $me->id]);
        $this->moveId = null;
        $this->dispatch('toast', message: $e->name.' updated');
    }

    public function render()
    {
        $me = $this->me();
        $people = Employee::active()->with('department')->get();
        $count = fn (Level ...$l) => $people->whereIn('level', $l)->count();

        $depts = Department::where('code', '!=', 'EXEC')->orderBy('name')->get()->map(function (Department $d) use ($people) {
            $members = $people->where('department_id', $d->id);
            $head = $members->first(fn ($e) => $e->level === Level::Head);
            $teams = $members->where('level', '!=', Level::Head->value)->groupBy(fn ($e) => $e->team ?? '')->sortKeys()
                ->map(fn ($g) => $g->sortBy([fn ($a, $b) => $a->level->rank() <=> $b->level->rank(), fn ($a, $b) => $a->name <=> $b->name]));

            return ['dept' => $d, 'count' => $members->count(), 'head' => $head, 'teams' => $teams];
        });

        $mv = $this->moveId ? Employee::active()->with('department')->find($this->moveId) : null;
        $deptChoice = $mv ? (int) ($this->mDept ?: $mv->department_id) : null;

        return view('livewire.org-chart', [
            'me' => $me, 'canEdit' => $me->seesAll(),
            'total' => $people->count(),
            'tiles' => [
                'Leadership' => $count(Level::Ceo, Level::Gm, Level::Head), 'Senior 2' => $count(Level::Senior2), 'Senior 1' => $count(Level::Senior1),
                'Junior 2' => $count(Level::Junior2), 'Junior 1' => $count(Level::Junior1), 'Interns' => $count(Level::Intern),
            ],
            'ceo' => $people->first(fn ($e) => $e->level === Level::Ceo),
            'gms' => $people->filter(fn ($e) => $e->level === Level::Gm)->values(),
            'depts' => $depts,
            'mv' => $mv,
            'allDepts' => $mv ? Department::where('code', '!=', 'EXEC')->orderBy('name')->get() : collect(),
            'teamsHere' => $mv ? Employee::active()->where('department_id', $deptChoice)->whereNotNull('team')->where('team', '!=', '')->distinct()->orderBy('team')->pluck('team') : collect(),
            'managers' => $mv ? $this->managerChoices($mv, $deptChoice) : collect(),
            'defaultManager' => $mv && $deptChoice ? Employee::defaultManagerFor($mv, Department::with('head')->find($deptChoice)) : null,
            'movableIds' => $this->edit ? $people->filter(fn ($e) => $this->movable($e))->pluck('id')->all() : [],
        ]);
    }
}
