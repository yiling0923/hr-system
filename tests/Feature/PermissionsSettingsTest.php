<?php

namespace Tests\Feature;

use App\Livewire\Admin\Permissions as PermissionsPage;
use App\Livewire\Admin\Settings as SettingsPage;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Support\Permissions;
use App\Support\WorkCalendar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PermissionsSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DemoCompanySeeder::class);
    }

    private function emp(string $n): Employee
    {
        return Employee::where('name', $n)->firstOrFail();
    }

    public function test_who_can_open_the_two_pages(): void
    {
        foreach (['Ah Fa', 'Leon Ong', 'Ellie', 'Gan Siong Yi'] as $n) {
            $this->signInAs($n);
            $this->get('/permissions')->assertOk();
            $this->get('/settings')->assertOk();
        }
        $this->signInAs('Rex');
        $this->get('/permissions')->assertForbidden();
        $this->get('/settings')->assertForbidden();
    }

    public function test_switching_a_role_off_removes_the_right_and_the_defaults_match_the_rules(): void
    {
        \Carbon\Carbon::setTestNow('2026-03-16 09:00:00');
        $rex = $this->emp('Rex');
        $r = \App\Support\Leave::request($rex, ['type' => 'Annual', 'from' => '2026-03-17', 'reason' => 'Trip']);
        \App\Support\Leave::approve($r, $this->emp('Gan Siong Yi'));
        $r = $r->fresh();
        $this->assertTrue($this->emp('Ellie')->canDecideLeave($r));
        $this->assertFalse($this->emp('Rex')->canManageHolidays());

        $this->signInAs('Ah Fa');
        $page = Livewire::test(PermissionsPage::class);
        $this->assertContains('hr', $page->get('rules.leave_approve2'));
        $page->set('rules.leave_approve2', array_values(array_diff($page->get('rules.leave_approve2'), ['hr'])))->call('save');

        $this->assertFalse($this->emp('Ellie')->canDecideLeave($r));
        $this->assertDatabaseHas('audit_logs', ['action' => 'Permissions Changed']);

        Livewire::test(PermissionsPage::class)->call('resetDefaults');
        $this->assertTrue($this->emp('Ellie')->canDecideLeave($r));
        \Carbon\Carbon::setTestNow();
    }

    public function test_nobody_can_approve_their_own_leave_even_if_allowed(): void
    {
        $hr = $this->emp('Ellie');
        $this->assertFalse($hr->canApproveLeave($hr));
    }

    public function test_company_settings_are_saved_and_used(): void
    {
        $this->signInAs('Ellie');
        Livewire::test(SettingsPage::class)
            ->set('companyName', 'Acme Sdn Bhd')->set('productName', 'Acme HR')->set('initials', 'ac')->set('workDays', ['1', '2', '3', '4', '5', '6'])
            ->set('earliest', '07:30')->set('latest', '09:30')->set('hours', '8.5')->call('save')->assertHasNoErrors();

        $this->assertSame('Acme Sdn Bhd', \App\Support\Company::name());
        $this->assertSame('AC', \App\Support\Company::initials());
        $this->assertTrue(WorkCalendar::isWorkWeekday('2026-12-19')); // a Saturday
        $this->assertFalse(WorkCalendar::isWorkWeekday('2026-12-20')); // Sunday
        $this->assertDatabaseHas('audit_logs', ['action' => 'Settings Changed']);

        auth()->logout();
        $this->get('/login')->assertSee('Acme HR')->assertSee('Acme Sdn Bhd');
        $this->get('/login'); // the middleware applies hours
        $this->assertSame('07:30', config('hr.attendance.earliest'));
        $this->assertSame(510, (int) config('hr.attendance.required_minutes'));
    }

    public function test_settings_are_checked(): void
    {
        $this->signInAs('Ellie');
        Livewire::test(SettingsPage::class)->set('workDays', [])->call('save')->assertHasErrors('workDays');
        Livewire::test(SettingsPage::class)->set('earliest', '10:00')->set('latest', '09:00')->call('save')->assertHasErrors('latest');
        Livewire::test(SettingsPage::class)->set('timezone', 'Mars/Base')->call('save')->assertHasErrors('timezone');
    }

    public function test_the_staff_column_and_switching_page_access(): void
    {
        $this->assertArrayHasKey('staff', Permissions::ROLES);
        $this->signInAs('Ah Fa');
        $page = Livewire::test(PermissionsPage::class);
        $page->set('rules.admin_open', ['head', 'gm', 'ceo', 'hr', 'staff'])->call('save');
        $this->assertTrue($this->emp('Rex')->canOpenAdmin());
        $page->set('rules.admin_open', ['ceo'])->call('save');
        $this->assertFalse($this->emp('Leon Ong')->canOpenAdmin());
        $this->assertFalse($this->emp('Rex')->canOpenAdmin());
    }
}
