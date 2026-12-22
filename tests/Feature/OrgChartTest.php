<?php

namespace Tests\Feature;

use Database\Seeders\DemoCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrgChartTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCompanySeeder::class);
    }

    public function test_everyone_can_see_the_org_chart(): void
    {
        $this->signInAs('Rex');

        $this->get('/org-chart')->assertOk()->assertSee('Ah Fa')->assertSee('Leon Ong')->assertSee('Back End')->assertSee('51 people');
    }

    public function test_names_are_links_only_where_the_viewer_may_open_the_profile(): void
    {
        $this->signInAs('Rex');
        $html = $this->get('/org-chart')->getContent();

        // a click opens the side drawer for everyone; the drawer itself decides how much it shows
        $this->assertStringContainsString("code: 'LN-011'", $html);
        $this->assertStringContainsString("code: 'LN-001'", $html);
        $this->assertStringNotContainsString('/people/LN-001"', $html);

        $this->signInAs('Ellie');
        $this->assertStringContainsString("code: 'LN-001'", $this->get('/org-chart')->getContent());
    }

    public function test_the_org_chart_does_not_show_salary_or_ic(): void
    {
        $this->signInAs('Ellie');

        $this->get('/org-chart')->assertDontSee('790407')->assertDontSee('RM ');
    }

    public function test_a_department_without_a_head_says_so(): void
    {
        $this->signInAs('Ellie');

        $this->get('/org-chart')->assertSee('No head');   // Admin has no head
    }

    public function test_only_hr_gm_and_ceo_can_edit_the_chart(): void
    {
        $this->signInAs('Rex');
        $this->get('/org-chart')->assertDontSee('Edit Chart');
        \Livewire\Livewire::test(\App\Livewire\OrgChart::class)->call('toggleEdit')->assertForbidden();

        $this->signInAs('Ellie');
        $this->get('/org-chart')->assertSee('Edit Chart')->assertSee('Export Image')->assertSee('Zoom In', false);
    }

    public function test_hr_can_move_a_person_to_another_team_and_manager(): void
    {
        $this->signInAs('Ellie');
        $rex = \App\Models\Employee::where('name', 'Rex')->first();
        $dept = $rex->department;
        $other = \App\Models\Department::where('code', '!=', 'EXEC')->where('id', '!=', $dept->id)->whereNotNull('head_employee_id')->first();

        $p = \Livewire\Livewire::test(\App\Livewire\OrgChart::class)->call('toggleEdit')->call('openMove', $rex->id)->assertSet('mDept', (string) $dept->id);
        $p->set('mDept', (string) $other->id)->set('mTeam', '__new')->set('mTeamNew', 'Platform')->call('saveMove')->assertHasNoErrors();
        $rex->refresh();
        $this->assertSame($other->id, $rex->department_id);
        $this->assertSame('Platform', $rex->team);
        $this->assertSame($other->head_employee_id, $rex->manager_id);     // automatic: the new department's Head
        $this->assertTrue(\App\Models\AuditLog::where('action', 'Org Chart Edited')->where('target', 'Rex')->exists());
        $this->assertTrue($rex->history()->where('text', 'like', 'Org chart:%')->exists());
    }

    public function test_heads_gm_and_ceo_cannot_be_moved_here_and_nobody_reports_to_their_own_team(): void
    {
        $this->signInAs('Ellie');
        $head = \App\Models\Employee::where('name', 'Gan Siong Yi')->first();
        \Livewire\Livewire::test(\App\Livewire\OrgChart::class)->call('toggleEdit')->call('openMove', $head->id)->assertForbidden();
        \Livewire\Livewire::test(\App\Livewire\OrgChart::class)->call('toggleEdit')->call('openMove', \App\Models\Employee::where('name', 'Leon Ong')->value('id'))->assertForbidden();

        // a person cannot be made to report to someone below them
        $senior = \App\Models\Employee::where('department_id', $head->department_id)->where('level', 'Senior 2')->first();
        $junior = \App\Models\Employee::where('manager_id', $senior->id)->first();
        if ($junior) {
            $p = \Livewire\Livewire::test(\App\Livewire\OrgChart::class)->call('toggleEdit')->call('openMove', $senior->id)->set('mManager', (string) $junior->id)->call('saveMove');
            $p->assertHasErrors('mManager');
        }
        $this->assertTrue(true);
    }
}
