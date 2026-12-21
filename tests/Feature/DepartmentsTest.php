<?php

namespace Tests\Feature;

use App\Livewire\Departments;
use App\Models\Department;
use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DepartmentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DemoCompanySeeder::class);
    }

    public function test_hr_can_add_rename_and_remove_an_empty_department(): void
    {
        $this->signInAs('Ellie');
        Livewire::test(Departments::class)->call('createDept')->set('name', 'Legal')->set('code', 'leg')->call('saveDept')->assertHasNoErrors();
        $d = Department::where('code', 'LEG')->firstOrFail();
        Livewire::test(Departments::class)->call('editDept', $d->id)->set('name', 'Legal Affairs')->call('saveDept')->assertHasNoErrors();
        $this->assertSame('Legal Affairs', $d->fresh()->name);
        Livewire::test(Departments::class)->call('removeDept', $d->id);
        $this->assertNull(Department::find($d->id));
    }

    public function test_a_department_with_people_cannot_be_removed(): void
    {
        $this->signInAs('Ellie');
        $d = Employee::first()->department;
        Livewire::test(Departments::class)->call('removeDept', $d->id);
        $this->assertNotNull(Department::find($d->id));
    }

    public function test_renaming_a_team_renames_it_for_everyone_in_it(): void
    {
        $this->signInAs('Ellie');
        $e = Employee::whereNotNull('team')->where('team', '!=', '')->firstOrFail();
        $old = $e->team;
        Livewire::test(Departments::class)->set('selected', $e->department->code)->call('editTeam', $old)->set('teamName', 'Renamed Team')->call('saveTeam')->assertHasNoErrors();
        $this->assertSame('Renamed Team', $e->fresh()->team);
        $this->assertSame(0, Employee::where('department_id', $e->department_id)->where('team', $old)->count());
    }

    public function test_staff_cannot_open_it(): void
    {
        $this->signInAs('Rex');
        $this->get('/departments')->assertForbidden();
    }

    public function test_add_team_puts_the_chosen_people_in_it(): void
    {
        $this->signInAs('Ellie');
        $d = Employee::first()->department;
        $ids = Employee::where('department_id', $d->id)->limit(2)->pluck('id')->all();
        Livewire::test(Departments::class)->set('selected', $d->code)->call('createTeam')->set('teamName', 'Brand New')->set('newTeamPeople', $ids)->call('saveNewTeam')->assertHasNoErrors();
        $this->assertSame(count($ids), Employee::where('department_id', $d->id)->where('team', 'Brand New')->count());
        Livewire::test(Departments::class)->set('selected', $d->code)->call('createTeam')->call('nNext')->assertHasErrors('newTeamPeople');
    }

    public function test_add_people_moves_staff_into_an_empty_department(): void
    {
        $this->signInAs('Ellie');
        Livewire::test(Departments::class)->call('createDept')->set('name', 'Project')->set('code', 'PRO')->call('saveDept');
        $e = Employee::where('name', 'Rex')->firstOrFail();
        Livewire::test(Departments::class)->set('selected', 'PRO')->call('addPeople')->set('pPeople', [$e->id])->set('pTeam', 'Alpha')->call('savePeople')->assertHasNoErrors();
        $e->refresh();
        $this->assertSame('PRO', $e->department->code);
        $this->assertSame('Alpha', $e->team);
        Livewire::test(Departments::class)->set('selected', 'PRO')->call('addPeople')->call('pNext')->assertHasErrors('pPeople')->set('pPeople', [$e->id])->call('pNext')->assertSet('pStep', 2);
    }

    public function test_the_page_lists_the_people_of_the_department_and_filters_by_team(): void
    {
        $this->signInAs('Ellie');
        $e = Employee::whereNotNull('team')->where('team', '!=', '')->firstOrFail();
        $c = Livewire::test(Departments::class)->set('selected', $e->department->code);
        $c->assertSee($e->name);
        $c->set('teamFilter', $e->team)->assertSee($e->name);
        $other = Employee::where('department_id', $e->department_id)->where(fn ($q) => $q->whereNull('team')->orWhere('team', '!=', $e->team))->first();
        if ($other) {
            $c->assertDontSee($other->name);
        }
    }

    public function test_the_bell_can_be_opened_more_than_once(): void
    {
        $this->signInAs('Ellie');
        $c = Livewire::test(\App\Livewire\Notifications\Bell::class);
        $c->call('toggle')->call('toggle')->call('toggle')->assertSet('open', true);
        $this->assertNotNull(auth()->user()->fresh()->notifications_seen_at);
        Livewire::test(\App\Livewire\Notifications\Bell::class)->call('toggle')->assertHasNoErrors();
    }
}
