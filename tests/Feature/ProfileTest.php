<?php

namespace Tests\Feature;

use App\Livewire\People\Show;
use App\Models\Employee;
use App\Models\EmployeeHistory;
use App\Support\Audit;
use Database\Seeders\DemoCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCompanySeeder::class);
    }

    public function test_staff_can_open_only_their_own_profile(): void
    {
        $this->signInAs('Rex');

        $this->get('/people/LN-011')->assertOk()->assertSee('Rex');
        $this->get('/people/LN-001')->assertForbidden();
        $this->get('/people/LN-012')->assertForbidden();
    }

    public function test_a_head_can_open_people_in_their_department_only(): void
    {
        $this->signInAs('Gan Siong Yi');

        $this->get('/people/LN-011')->assertOk();   // Rex, Back End
        $this->get('/people/LN-033')->assertForbidden(); // Front End
    }

    public function test_hr_gm_and_ceo_can_open_anyone(): void
    {
        foreach (['Ellie', 'Leon Ong', 'Ah Fa'] as $name) {
            $this->signInAs($name);
            $this->get('/people/LN-011')->assertOk();
        }
    }

    public function test_salary_and_id_are_shown_to_hr_and_the_person_but_not_to_a_head(): void
    {
        $this->signInAs('Ellie');
        $this->get('/people/LN-011')->assertSee('930328-02-3325')->assertSee('RM ');

        $this->signInAs('Rex');
        $this->get('/people/LN-011')->assertSee('930328-02-3325');

        $this->signInAs('Gan Siong Yi');
        $this->get('/people/LN-011')->assertDontSee('930328-02-3325')->assertSee('restricted to HR');
    }

    public function test_the_gm_does_not_see_the_ceos_pay_details(): void
    {
        $this->signInAs('Leon Ong');
        $this->get('/people/LN-001')->assertOk()->assertDontSee('790407-12-5290')->assertDontSee('30,100.00')->assertSee('restricted to HR');

        $this->signInAs('Ellie');
        $this->get('/people/LN-001')->assertSee('790407-12-5290');
    }

    public function test_only_hr_ceo_and_the_gm_get_an_edit_button(): void
    {
        $this->signInAs('Ellie');
        Livewire::test(Show::class, ['employee' => Employee::where('code', 'LN-011')->first()])->call('toggleMenu')->assertSee('Edit Details');

        $this->signInAs('Gan Siong Yi');
        Livewire::test(Show::class, ['employee' => Employee::where('code', 'LN-011')->first()])->call('toggleMenu')->assertSee('Edit Details'); // limited edit for a Head

        $this->signInAs('Rex');
        $this->get('/people/LN-011')->assertDontSee('Edit Details');
    }

    public function test_the_audit_tab_is_for_hr_gm_ceo_and_the_person_only(): void
    {
        $rex = Employee::where('name', 'Rex')->first();
        $this->signInAs('Ellie');
        Audit::record('Something Happened', 'Rex', 'visible detail', $rex);

        Livewire::test(Show::class, ['employee' => $rex])->call('setTab', 'au')->assertSee('Something Happened');

        $this->signInAs('Gan Siong Yi');
        Livewire::test(Show::class, ['employee' => $rex])->call('setTab', 'au')->assertDontSee('Something Happened');

        $this->signInAs('Rex');
        Livewire::test(Show::class, ['employee' => $rex])->call('setTab', 'au')->assertSee('Something Happened');
    }

    public function test_salary_history_lines_are_hidden_from_people_who_cannot_see_pay(): void
    {
        $rex = Employee::where('name', 'Rex')->first();
        EmployeeHistory::create(['employee_id' => $rex->id, 'kind' => 'salary', 'text' => 'Salary RM 1.00 → RM 2.00', 'effective_on' => today()]);

        $this->signInAs('Ellie');
        Livewire::test(\App\Livewire\People\Drawer::class)->call('peek', $rex->code, 'act')->assertSee('RM 1.00');

        $this->signInAs('Gan Siong Yi');
        Livewire::test(\App\Livewire\People\Drawer::class)->call('peek', $rex->code, 'act')->assertDontSee('RM 1.00')->assertSee('Salary changed');
    }

    public function test_the_history_starts_with_the_hire(): void
    {
        $this->signInAs('Rex');

        Livewire::test(\App\Livewire\People\Drawer::class)->call('peek', Employee::where('name', 'Rex')->first()->code, 'act')->assertSee('Joined as Senior 2');
    }

    public function test_staff_never_see_a_colleagues_personal_email_but_see_their_own(): void
    {
        $rex = \App\Models\Employee::where('name', 'Rex')->first();
        $rex->update(['personal_email' => 'rex.private@example.com']);
        $this->signInAs('Wilson Chia');
        $this->get(route('people.show', $rex))->assertForbidden();                       // a colleague cannot open the profile at all
        $this->signInAs('Gan Siong Yi');                                           // not even the Head of the department
        $this->get(route('people.show', $rex))->assertDontSee('rex.private@example.com');
        \Livewire\Livewire::test(\App\Livewire\People\Index::class)->set('search', 'rex.private')->assertDontSee('Rex');
        $this->signInAs('Rex');
        $this->get(route('people.show', $rex))->assertSee('rex.private@example.com');
        $this->signInAs('Ellie');
        $this->get(route('people.show', $rex))->assertSee('rex.private@example.com');
    }
}
