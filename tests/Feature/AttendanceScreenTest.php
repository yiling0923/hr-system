<?php

namespace Tests\Feature;

use App\Livewire\Attendance\Index;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Support\WorkCalendar;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** Fixed "today": Wednesday 18 March 2026. */
class AttendanceScreenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-03-18 09:05:00');
        CarbonImmutable::setTestNow('2026-03-18 09:05:00');
        $this->seed(DemoCompanySeeder::class);
        WorkCalendar::forget();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        WorkCalendar::forget();
        parent::tearDown();
    }

    private function emp(string $n): Employee
    {
        return Employee::where('name', $n)->firstOrFail();
    }

    public function test_page_renders_for_everyone_and_staff_see_only_themselves(): void
    {
        $this->signInAs('Rex');
        $this->get('/attendance')->assertOk()->assertSee('My status');
        $c = Livewire::test(Index::class);
        $this->assertCount(1, $c->viewData('rows'));
        $this->assertFalse($c->viewData('canTeam'));
        $this->signInAs('Ellie');
        $this->get('/attendance')->assertOk();
        $this->assertGreaterThan(10, Livewire::test(Index::class)->viewData('rows')->count());
    }

    public function test_check_in_and_out_from_the_card(): void
    {
        $this->signInAs('Rex');
        Livewire::test(Index::class)->call('checkIn')->assertSee('Check Out');
        $rex = $this->emp('Rex');
        $this->assertSame('09:05', AttendanceRecord::where('employee_id', $rex->id)->first()->check_in);
        Carbon::setTestNow('2026-03-18 12:00:00');
        Livewire::test(Index::class)->call('checkOut')->assertSet('earlyFrom', '17:05')->call('checkOut', true)->assertSet('earlyFrom', null);
        $this->assertSame('12:00', AttendanceRecord::where('employee_id', $rex->id)->first()->check_out);
    }

    public function test_only_hr_corrects_and_decides(): void
    {
        $rex = $this->emp('Rex');
        $r = AttendanceRecord::create(['employee_id' => $rex->id, 'work_date' => '2026-03-17', 'check_in' => '09:00', 'check_out' => '13:00', 'late' => false]);
        $this->signInAs('Rex');
        Livewire::test(Index::class)->call('openCorrect', $rex->id, '2026-03-17')->assertForbidden();
        Livewire::test(Index::class)->call('openDecide', $r->id)->assertForbidden();

        $this->signInAs('Ellie');
        Livewire::test(Index::class)->call('openCorrect', $rex->id, '2026-03-17')->set('cOut', '18:00')->set('cReason', '')->call('saveCorrect')->assertHasErrors('cReason')
            ->set('cReason', 'Forgot to check out')->call('saveCorrect')->assertHasNoErrors();
        $this->assertSame('18:00', $r->fresh()->check_out);

        AttendanceRecord::whereKey($r->id)->update(['check_out' => '13:00']);
        Livewire::test(Index::class)->call('openDecide', $r->id)->set('dDecision', 'deducted')->set('dReason', '')->call('saveDecide')->assertHasErrors('dReason')
            ->set('dReason', 'No notice')->call('saveDecide')->assertHasNoErrors();
        $this->assertSame('deducted', $r->fresh()->decision);
        $this->assertTrue(AuditLog::where('action', 'like', '%Short%')->orWhere('action', 'like', '%Correct%')->exists());
    }

    public function test_my_month_and_team_tabs_and_csv(): void
    {
        $this->signInAs('Ellie');
        $c = Livewire::test(Index::class)->call('setTab', 'my')->assertSee('March 2026');
        $this->assertNotNull($c->viewData('monthRows'));
        Livewire::test(Index::class)->call('setTab', 'team')->assertSee('Team Summary')->call('exportCsv')->assertFileDownloaded();
        $this->signInAs('Rex');
        Livewire::test(Index::class)->call('exportCsv')->assertForbidden();
    }
}
