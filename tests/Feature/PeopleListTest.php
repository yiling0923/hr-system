<?php

namespace Tests\Feature;

use App\Livewire\People\Index;
use App\Models\AuditLog;
use App\Models\Employee;
use Database\Seeders\DemoCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PeopleListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCompanySeeder::class);
    }

    private function names($component): array
    {
        return $component->viewData('rows')->pluck('name')->all();
    }

    private function emp(string $name): Employee
    {
        return Employee::where('name', $name)->firstOrFail();
    }

    public function test_hr_sees_everyone(): void
    {
        $this->signInAs('Ellie');

        $this->assertCount(51, $this->names(Livewire::test(Index::class)));
    }

    public function test_a_head_sees_only_their_own_department(): void
    {
        $head = $this->signInAs('Gan Siong Yi');
        $rows = Livewire::test(Index::class)->viewData('rows');

        $this->assertCount(13, $rows);
        $this->assertTrue($rows->every(fn ($e) => $e->department_id === $head->department_id));
    }

    public function test_staff_are_sent_to_their_own_profile_instead_of_the_list(): void
    {
        $this->signInAs('Rex');

        $this->get('/people')->assertRedirect(route('people.show', ['employee' => 'LN-011']));
    }

    public function test_search_finds_by_name_and_by_exact_ic_for_hr_only(): void
    {
        $this->signInAs('Ellie');
        $this->assertSame(['Rex'], $this->names(Livewire::test(Index::class)->set('search', 'rex')));
        $this->assertSame(['Rex'], $this->names(Livewire::test(Index::class)->set('search', '930328-02-3325')));
        $this->assertSame(['Rex'], $this->names(Livewire::test(Index::class)->set('search', '930328023325')));

        $this->signInAs('Gan Siong Yi');
        $this->assertSame([], $this->names(Livewire::test(Index::class)->set('search', '930328-02-3325')), 'a Head cannot find people by IC number');
    }

    public function test_filters_narrow_the_list(): void
    {
        $this->signInAs('Ellie');

        $heads = Livewire::test(Index::class)->set('level', 'Head of Dept')->viewData('rows');
        $this->assertTrue($heads->every(fn ($e) => $e->level->value === 'Head of Dept'));
        $this->assertGreaterThan(0, $heads->count());

        $this->assertSame(['Syndy', 'Oswald'], array_values(array_intersect(['Syndy', 'Oswald'], $this->names(Livewire::test(Index::class)->set('status', 'Intern')))));
    }

    public function test_exited_people_stay_in_the_list_and_can_be_filtered(): void
    {
        $this->signInAs('Ellie');
        $rex = $this->emp('Rex');
        $rex->update(['status' => 'Exited']);

        $this->assertContains('Rex', $this->names(Livewire::test(Index::class)));
        $this->assertSame(['Rex'], $this->names(Livewire::test(Index::class)->set('status', 'Exited')));
    }

    public function test_csv_export_gives_hr_the_sensitive_columns_but_a_head_does_not(): void
    {
        $this->signInAs('Ellie');
        $csv = Livewire::test(Index::class)->set('search', 'Rex')->call('exportCsv')->effects['download'] ?? null;
        $this->assertNotNull($csv);
        $text = base64_decode($csv['content']);
        $this->assertStringContainsString('Monthly Salary (RM)', $text);
        $this->assertStringContainsString('930328-02-3325', $text);
        $this->assertTrue(AuditLog::where('action', 'People Exported')->exists());

        $this->signInAs('Gan Siong Yi');
        $text = base64_decode(Livewire::test(Index::class)->set('search', 'Rex')->call('exportCsv')->effects['download']['content']);
        $this->assertStringNotContainsString('Salary', $text);
        $this->assertStringNotContainsString('930328', $text);
    }

    public function test_csv_export_leaves_the_ceos_pay_out_for_the_gm(): void
    {
        $this->signInAs('Leon Ong');
        $text = base64_decode(Livewire::test(Index::class)->set('search', 'Ah Fa')->call('exportCsv')->effects['download']['content']);

        $this->assertStringContainsString('Ah Fa', $text);
        $this->assertStringNotContainsString('301.00', $text);
        $this->assertStringNotContainsString('30100', $text);
        $this->assertStringNotContainsString('790407', $text);
    }

    public function test_csv_cells_that_start_with_a_formula_character_are_made_safe(): void
    {
        $this->signInAs('Ellie');
        $this->emp('Rex')->update(['team' => '=HYPERLINK("http://x")']);

        $text = base64_decode(Livewire::test(Index::class)->set('search', 'Rex')->call('exportCsv')->effects['download']['content']);
        $this->assertStringContainsString("'=HYPERLINK", $text);
    }

    public function test_bulk_edit_changes_team_and_writes_audit_and_history_for_each_person(): void
    {
        $this->signInAs('Ellie');
        $rex = $this->emp('Rex');
        $chris = $this->emp('Chris');

        Livewire::test(Index::class)->set('selected', [(string) $rex->id, (string) $chris->id])->call('openBulk')
            ->set('bTeam', 'Alpha')->set('bReason', 'Reorganisation')->call('applyBulk')->assertHasNoErrors();

        $this->assertSame('Alpha', $rex->fresh()->team);
        $this->assertSame('Alpha', $chris->fresh()->team);
        $this->assertSame(2, AuditLog::where('action', 'Bulk Edit')->count());
        $this->assertStringContainsString('Reorganisation', AuditLog::where('action', 'Bulk Edit')->first()->detail);
        $this->assertTrue($rex->history()->where('kind', 'bulk edit')->exists());
    }

    public function test_bulk_edit_needs_a_reason_and_a_change(): void
    {
        $this->signInAs('Ellie');
        $rex = $this->emp('Rex');
        $page = Livewire::test(Index::class)->set('selected', [(string) $rex->id])->call('openBulk');

        $page->set('bTeam', 'Alpha')->call('applyBulk')->assertHasErrors('bReason');
        $this->assertNotSame('Alpha', $rex->fresh()->team);

        $page->set('bTeam', '')->set('bReason', 'Because')->call('applyBulk')->assertHasErrors('bReason');
    }

    public function test_moving_department_puts_the_person_under_that_departments_head(): void
    {
        $this->signInAs('Ellie');
        $rex = $this->emp('Rex');
        $fe = \App\Models\Department::where('code', 'FE')->first();

        Livewire::test(Index::class)->set('selected', [(string) $rex->id])->call('openBulk')
            ->set('bDept', (string) $fe->id)->set('bReason', 'Transfer')->call('applyBulk');

        $rex->refresh();
        $this->assertSame($fe->id, $rex->department_id);
        $this->assertSame($fe->head_employee_id, $rex->manager_id);
    }

    public function test_bulk_salary_change_uses_whole_sen_and_is_hidden_from_the_gm_for_the_ceo(): void
    {
        $this->signInAs('Ellie');
        $rex = $this->emp('Rex');
        $before = $rex->salary_sen;

        Livewire::test(Index::class)->set('selected', [(string) $rex->id])->call('openBulk')
            ->set('bSalaryMode', 'pct')->set('bSalaryValue', '10')->set('bReason', 'Annual review')->call('applyBulk')->assertHasNoErrors();
        $this->assertSame((int) round($before * 1.10), $rex->fresh()->salary_sen);
        $this->assertTrue($rex->history()->where('kind', 'salary')->exists());

        // the GM cannot touch the CEO's record in bulk
        $ceo = $this->emp('Ah Fa');
        $this->signInAs('Leon Ong');
        Livewire::test(Index::class)->set('selected', [(string) $ceo->id])->call('openBulk')
            ->set('bSalaryMode', 'set')->set('bSalaryValue', '1')->set('bReason', 'Try')->call('applyBulk');
        $this->assertSame(3010000, $ceo->fresh()->salary_sen);
    }

    public function test_a_head_cannot_use_the_bulk_editor(): void
    {
        $this->signInAs('Gan Siong Yi');
        $rex = $this->emp('Rex');

        Livewire::test(Index::class)->set('selected', [(string) $rex->id])->call('openBulk')->assertForbidden();
    }

    public function test_bulk_edit_cannot_create_a_reporting_loop(): void
    {
        $this->signInAs('Ellie');
        $head = $this->emp('Gan Siong Yi');
        $rex = $this->emp('Rex'); // Rex reports to Gan Siong Yi

        Livewire::test(Index::class)->set('selected', [(string) $head->id])->call('openBulk')
            ->set('bMgr', (string) $rex->id)->set('bReason', 'Loop')->call('applyBulk');

        $this->assertNotSame($rex->id, $head->fresh()->manager_id);
    }

    public function test_only_rows_the_person_can_see_can_be_selected_for_export(): void
    {
        $this->signInAs('Gan Siong Yi');
        $outsider = $this->emp('Syndy'); // Front End

        $text = base64_decode(Livewire::test(Index::class)->set('selected', [(string) $outsider->id])->call('exportCsv')->effects['download']['content']);
        $this->assertStringNotContainsString('Syndy', $text);
    }
}
