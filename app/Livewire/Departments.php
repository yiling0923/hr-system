<?php

namespace App\Livewire;

use App\Models\Department;
use App\Models\Employee;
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

    public bool $deptForm = false;

    public ?int $editingId = null;

    public string $code = '';

    public string $name = '';

    public bool $teamForm = false;

    public string $oldTeam = '';

    public string $teamName = '';

    public bool $newTeamForm = false;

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
    }

    public function createDept(): void
    {
        $this->guard();
        $this->reset('editingId', 'code', 'name');
        $this->resetValidation();
        $this->deptForm = true;
    }

    public function editDept(int $id): void
    {
        $this->guard();
        $d = Department::findOrFail($id);
        $this->editingId = $d->id;
        $this->code = $d->code;
        $this->name = $d->name;
        $this->resetValidation();
        $this->deptForm = true;
    }

    public function saveDept(): void
    {
        $this->guard();
        $this->name = trim($this->name);
        $this->code = strtoupper(trim($this->code));
        $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:60', Rule::unique('departments', 'name')->ignore($this->editingId)],
            'code' => ['required', 'alpha_num', 'min:2', 'max:10', Rule::unique('departments', 'code')->ignore($this->editingId)],
        ], ['name.unique' => 'There is already a department with this name.', 'code.unique' => 'This short code is already used.'], ['name' => 'department name', 'code' => 'short code']);

        if ($this->editingId) {
            $d = Department::findOrFail($this->editingId);
            $d->update(['name' => $this->name, 'code' => $d->code === 'EXEC' ? 'EXEC' : $this->code]);
            Audit::record('Department Edited', $d->name, $d->code);
        } else {
            $d = Department::create(['name' => $this->name, 'code' => $this->code]);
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

    public function createTeam(): void
    {
        $this->guard();
        $this->current();
        $this->reset('teamName', 'newTeamPeople');
        $this->resetValidation();
        $this->newTeamForm = true;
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
        $open = $sel ? JobOpening::where('department_id', $sel->id)->where('status', 'Open')->count() : 0;
        $members = ($sel && $this->newTeamForm) ? Employee::where('department_id', $sel->id)->orderBy('name')->get(['id', 'name', 'team']) : collect();

        return view('livewire.departments', ['depts' => $depts, 'teams' => $teams, 'sel' => $sel, 'open' => $open, 'members' => $members]);
    }
}
