<?php

namespace App\Livewire;

use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeHistory;
use App\Models\JobOpening;
use App\Support\Audit;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Departments and the teams inside them. HR, GM and CEO manage; a team is the name written on each person, so renaming one renames it for everyone in it. */
class Departments extends Component
{
    #[Url(except: '')]
    public string $selected = '';

    #[Url(except: '')]
    public string $teamFilter = '';

    public bool $deptForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public bool $teamForm = false;

    public string $oldTeam = '';

    public string $teamName = '';

    public bool $peopleForm = false;

    public string $pSearch = '';

    /** @var array<int,int|string> */
    public array $pPeople = [];

    public string $pTeam = '';

    public int $pStep = 1;

    public string $pDept = '';

    public bool $newTeamForm = false;

    public int $nStep = 1;

    public string $nSearch = '';

    /** @var array<int,int|string> */
    public array $newTeamPeople = [];

    private function me(): Employee
    {
        return Auth::user()->employee;
    }

    private function guard(): void
    {
        abort_unless($this->me()->seesAll(), 403);
    }

    public function mount(): void
    {
        if (Department::where('code', $this->selected)->doesntExist()) {
            $this->selected = Department::where('code', 'BE')->value('code') ?? (string) Department::orderBy('name')->value('code');
        }
    }

    private function current(): Department
    {
        return Department::where('code', $this->selected)->firstOrFail();
    }

    public function select(string $code): void
    {
        $this->selected = $code;
        $this->teamFilter = '';
    }

    /** A short unique code made from the name (the first letters of the words, or the first three letters). */
    private function makeCode(string $name): string
    {
        $words = preg_split('/[^A-Za-z0-9]+/', $name, -1, PREG_SPLIT_NO_EMPTY);
        $base = count($words) > 1 ? implode('', array_map(fn ($w) => $w[0], $words)) : substr($words[0] ?? 'DEP', 0, 3);
        $base = strtoupper(substr($base, 0, 8)) ?: 'DEP';
        $code = $base;
        for ($i = 2; Department::where('code', $code)->exists(); $i++) {
            $code = $base.$i;
        }

        return $code;
    }

    public function createDept(): void
    {
        $this->guard();
        $this->reset('editingId', 'name');
        $this->resetValidation();
        $this->deptForm = true;
    }

    public function editDept(int $id): void
    {
        $this->guard();
        $d = Department::findOrFail($id);
        $this->editingId = $d->id;
        $this->name = $d->name;
        $this->resetValidation();
        $this->deptForm = true;
    }

    public function saveDept(): void
    {
        $this->guard();
        $this->name = trim($this->name);
        $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:60', Rule::unique('departments', 'name')->ignore($this->editingId)],
        ], ['name.unique' => 'There is already a department with this name.'], ['name' => 'department name']);

        if ($this->editingId) {
            $d = Department::findOrFail($this->editingId);
            $d->update(['name' => $this->name]);
            Audit::record('Department Edited', $d->name, $d->code);
        } else {
            $d = Department::create(['name' => $this->name, 'code' => $this->makeCode($this->name)]);
            $this->selected = $d->code;
            Audit::record('Department Added', $d->name, $d->code);
        }
        $this->deptForm = false;
        $this->dispatch('toast', message: 'Department saved');
    }

    public function removeDept(int $id): void
    {
        $this->guard();
        $d = Department::withCount('employees')->findOrFail($id);
        if ($d->code === 'EXEC' || $d->employees_count > 0) {
            $this->dispatch('toast', message: 'Only an empty department can be removed. Move its people first.', error: true);

            return;
        }
        $d->delete();
        Audit::record('Department Removed', $d->name, $d->code);
        $this->mount();
        $this->dispatch('toast', message: 'Department removed');
    }

    public function addPeople(): void
    {
        $this->guard();
        $this->current();
        $this->reset('pSearch', 'pPeople', 'pTeam', 'pDept');
        $this->pStep = 1;
        $this->resetValidation();
        $this->peopleForm = true;
    }

    public function pNext(): void
    {
        $this->guard();
        $this->validate(['pPeople' => ['required', 'array', 'min:1']], ['pPeople.required' => 'Pick at least one person.', 'pPeople.min' => 'Pick at least one person.']);
        $this->pStep = 2;
    }

    public function pBack(): void
    {
        $this->pStep = 1;
    }

    public function savePeople(): void
    {
        $me = $this->me();
        $this->guard();
        $dept = $this->current();
        $this->pTeam = trim($this->pTeam);
        $this->validate(['pPeople' => ['required', 'array', 'min:1'], 'pTeam' => ['nullable', 'string', 'max:60']], ['pPeople.required' => 'Pick at least one person.', 'pPeople.min' => 'Pick at least one person.'], ['pTeam' => 'team name']);

        $done = 0;
        $skipped = 0;
        foreach (Employee::active()->with('department')->whereIn('id', $this->pPeople)->where('department_id', '!=', $dept->id)->get() as $e) {
            // a Head of Department stays where they are (change that by promotion); the GM cannot move the CEO
            if ($me->editMode($e) !== 'full' || Department::where('head_employee_id', $e->id)->exists()) {
                $skipped++;

                continue;
            }
            $from = $e->department->name;
            $update = ['department_id' => $dept->id, 'team' => $this->pTeam !== '' ? $this->pTeam : null];
            $m = Employee::defaultManagerFor($e, $dept);
            if ($m && $m->id !== $e->manager_id) {
                $update['manager_id'] = $m->id;
            }
            $e->update($update);
            $text = "Moved from {$from} to {$dept->name}".($this->pTeam !== '' ? ", team {$this->pTeam}" : '');
            Audit::record('Department Changed', $e->name, $text, $e);
            EmployeeHistory::create(['employee_id' => $e->id, 'kind' => 'department', 'text' => $text, 'effective_on' => today(), 'actor_id' => $me->id]);
            $done++;
        }
        $this->peopleForm = false;
        $this->dispatch('toast', message: $done.' moved to '.$dept->name.($skipped ? ", {$skipped} skipped (Heads of Department move by promotion)" : ''), error: $done === 0);
    }

    public function createTeam(): void
    {
        $this->guard();
        $this->current();
        $this->reset('teamName', 'newTeamPeople', 'nSearch');
        $this->nStep = 1;
        $this->resetValidation();
        $this->newTeamForm = true;
    }

    public function nNext(): void
    {
        $this->guard();
        $this->validate(['newTeamPeople' => ['required', 'array', 'min:1']], ['newTeamPeople.required' => 'Pick at least one person for the team.', 'newTeamPeople.min' => 'Pick at least one person for the team.']);
        $this->nStep = 2;
    }

    public function nBack(): void
    {
        $this->nStep = 1;
    }

    public function saveNewTeam(): void
    {
        $this->guard();
        $dept = $this->current();
        $this->teamName = trim($this->teamName);
        $this->validate(['teamName' => ['required', 'string', 'min:2', 'max:60'], 'newTeamPeople' => ['required', 'array', 'min:1']], ['newTeamPeople.required' => 'Pick at least one person for the team.', 'newTeamPeople.min' => 'Pick at least one person for the team.'], ['teamName' => 'team name']);
        $n = Employee::where('department_id', $dept->id)->whereIn('id', $this->newTeamPeople)->update(['team' => $this->teamName]);
        Audit::record('Team Added', "{$dept->name}: {$this->teamName}", "{$n} people");
        $this->newTeamForm = false;
        $this->dispatch('toast', message: 'Team saved');
    }

    public function editTeam(string $team): void
    {
        $this->guard();
        $this->oldTeam = $team;
        $this->teamName = $team;
        $this->resetValidation();
        $this->teamForm = true;
    }

    public function saveTeam(): void
    {
        $this->guard();
        $dept = $this->current();
        $this->teamName = trim($this->teamName);
        $this->validate(['teamName' => ['required', 'string', 'min:2', 'max:60']], [], ['teamName' => 'team name']);

        $n = Employee::where('department_id', $dept->id)->where('team', $this->oldTeam)->update(['team' => $this->teamName]);
        Audit::record('Team Renamed', "{$dept->name}: {$this->oldTeam}", "Now {$this->teamName}, {$n} people");
        $this->teamForm = false;
        $this->dispatch('toast', message: 'Team renamed');
    }

    public function clearTeam(string $team): void
    {
        $this->guard();
        $dept = $this->current();
        $n = Employee::where('department_id', $dept->id)->where('team', $team)->update(['team' => null]);
        Audit::record('Team Removed', "{$dept->name}: {$team}", "{$n} people now have no team");
        $this->dispatch('toast', message: 'Team removed');
    }

    public function render()
    {
        $this->guard();
        $depts = Department::with('head')->withCount('employees')->orderByRaw("code = 'EXEC' desc")->orderBy('name')->get();
        $teams = Employee::whereNotNull('team')->where('team', '!=', '')->selectRaw('department_id, team, count(*) as c')->groupBy('department_id', 'team')->get()->groupBy('department_id');
        $sel = $depts->firstWhere('code', $this->selected) ?? $depts->first();
        $people = $sel ? Employee::active()->with('manager')->where('department_id', $sel->id)
            ->when($this->teamFilter === '__none', fn ($q) => $q->where(fn ($w) => $w->whereNull('team')->orWhere('team', '')))
            ->when($this->teamFilter !== '' && $this->teamFilter !== '__none', fn ($q) => $q->where('team', $this->teamFilter))
            ->orderBy('name')->get() : collect();
        $open = $sel ? JobOpening::where('department_id', $sel->id)->where('status', 'Open')->count() : 0;
        $others = ($sel && $this->peopleForm) ? Employee::active()->with('department')->where('department_id', '!=', $sel->id)
            ->when($this->pDept !== '', fn ($q) => $q->where('department_id', (int) $this->pDept))
            ->when(trim($this->pSearch) !== '', fn ($q) => $q->where('name', 'like', '%'.trim($this->pSearch).'%'))->orderBy('name')->limit(80)->get() : collect();
        $picked = ($sel && $this->peopleForm && $this->pStep === 2) ? Employee::with('department')->whereIn('id', $this->pPeople)->orderBy('name')->get() : collect();
        $members = ($sel && $this->newTeamForm) ? Employee::where('department_id', $sel->id)
            ->when(trim($this->nSearch) !== '', fn ($q) => $q->where('name', 'like', '%'.trim($this->nSearch).'%'))->orderBy('name')->get() : collect();
        $nPicked = ($sel && $this->newTeamForm && $this->nStep === 2) ? Employee::whereIn('id', $this->newTeamPeople)->orderBy('name')->get() : collect();

        return view('livewire.departments', ['depts' => $depts, 'teams' => $teams, 'sel' => $sel, 'open' => $open, 'members' => $members, 'others' => $others, 'picked' => $picked, 'nPicked' => $nPicked, 'people' => $people]);
    }
}
