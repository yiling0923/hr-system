<?php

namespace Tests\Feature;

use App\Livewire\AuditHistory;
use App\Support\Audit;
use Database\Seeders\DemoCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCompanySeeder::class);
    }

    public function test_hr_sees_the_headcount_on_the_dashboard(): void
    {
        $this->signInAs('Ellie');

        $this->get('/')->assertOk()->assertSee('Good ')->assertSee('Ellie')->assertSee('Headcount By Department')->assertSee('51');
    }

    public function test_staff_see_a_welcome_card_and_no_company_numbers(): void
    {
        $this->signInAs('Rex');

        $this->get('/')->assertOk()->assertSee('Rex')->assertSee('Upcoming Public Holidays')->assertDontSee('Headcount By Department');
    }

    public function test_the_sidebar_shows_only_built_pages(): void
    {
        $this->signInAs('Rex');

        $this->get('/')->assertSee('Dashboard')->assertSee('Audit History')->assertDontSee('Payroll');
    }

    public function test_the_audit_page_shows_everything_to_hr_and_only_own_entries_to_staff(): void
    {
        $rex = $this->signInAs('Rex');
        $gary = \App\Models\Employee::where('name', 'Gary')->first();
        Audit::record('Note About Rex', 'LN-011', 'visible to Rex', $rex);
        Audit::record('Note About Gary', 'LN-0xx', 'hidden from Rex', $gary);

        Livewire::test(AuditHistory::class)->assertSee('Note About Rex')->assertDontSee('Note About Gary');

        $this->signInAs('Ellie');
        Livewire::test(AuditHistory::class)->assertSee('Note About Rex')->assertSee('Note About Gary');
    }

    public function test_the_audit_page_can_search_and_filter(): void
    {
        $this->signInAs('Ellie');
        Audit::record('Alpha Action', 'T1', 'findme');
        Audit::record('Beta Action', 'T2', 'other');
        $rows = fn ($c) => $c->viewData('logs')->pluck('action')->all();

        $page = Livewire::test(AuditHistory::class);
        $this->assertContains('Alpha Action', $rows($page));
        $this->assertContains('Beta Action', $rows($page));

        $page->set('search', 'findme');
        $this->assertSame(['Alpha Action'], $rows($page));

        $page->set('search', '')->set('actionFilter', 'Beta Action');
        $this->assertSame(['Beta Action'], $rows($page));

        $page->call('clearFilters');
        $this->assertContains('Alpha Action', $rows($page));
        $this->assertContains('Beta Action', $rows($page));
    }
}
