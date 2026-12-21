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
}
