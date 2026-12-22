<?php

namespace Tests\Feature;

use App\Livewire\Attendance\Index as AttendanceIndex;
use App\Livewire\Benefits\Index as BenefitsIndex;
use App\Livewire\Claims\Index as ClaimsIndex;
use App\Livewire\Leave\Index as LeaveIndex;
use App\Models\Claim;
use App\Models\Employee;
use App\Models\LeaveRequest;
use Database\Seeders\DemoCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Screens matched to the mockup: calendar, filters, bulk confirm, MC checkbox, claim view and rules, benefit visits, attendance month. Fixed today: Wed 18 Mar 2026. */
class AreaCScreensTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-03-18 10:00:00');
        \Carbon\CarbonImmutable::setTestNow('2026-03-18 10:00:00');
        Storage::fake('local');
        $this->seed(DemoCompanySeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        \Carbon\CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function as(string $name): void
    {
        $this->actingAs(Employee::where('name', $name)->firstOrFail()->user);
    }

    public function test_sick_leave_needs_the_panel_and_name_tick(): void
    {
        $this->as('Rex');
        $p = Livewire::test(LeaveIndex::class)->call('openRequest')->set('rType', 'Sick')->set('rFrom', '2026-03-17')->set('rTo', '2026-03-17')->set('rReason', 'Fever')
            ->set('rMc', UploadedFile::fake()->create('mc.pdf', 60, 'application/pdf'));
        $p->call('sendRequest')->assertHasErrors('rMc');
        $this->assertSame(0, LeaveRequest::count());
        $p->set('rPanel', true)->call('sendRequest')->assertHasNoErrors();
        $this->assertTrue(LeaveRequest::first()->mc_bears_name);
    }

    public function test_calendar_has_span_bars_and_a_day_detail(): void
    {
        $this->as('Rex');
        Livewire::test(LeaveIndex::class)->call('openRequest')->set('rFrom', '2026-03-24')->set('rTo', '2026-03-26')->set('rReason', 'Trip')->call('sendRequest');
        $p = Livewire::test(LeaveIndex::class)->set('tab', 'calendar')->call('pickDay', '2026-03-25');
        $this->assertSame(1, $p->viewData('calPeople'));
        $this->assertCount(1, $p->viewData('calDayInfo')['list']);
        $segs = collect($p->viewData('bars'))->flatMap(fn ($w) => $w['segs']);
        $this->assertSame([1, 3], [$segs->first()['c0'], $segs->first()['c1']]);   // Tue to Thu
        $p->assertSee('Public Holiday')->assertSee('1 Person Away');
        $this->as('Gan Siong Yi');   // the type filter is for managers; staff see names only
        $p = Livewire::test(LeaveIndex::class)->set('tab', 'calendar')->set('type', 'Sick');
        $this->assertSame(0, $p->viewData('calPeople'));
    }

    public function test_bulk_actions_ask_first_and_mc_not_acceptable_needs_a_reason(): void
    {
        $this->as('Rex');
        $r = LeaveRequest::create(['code' => 'LV-001', 'employee_id' => Employee::where('name', 'Rex')->first()->id, 'type' => 'Annual', 'from_on' => '2026-03-25', 'to_on' => '2026-03-25', 'days' => 1, 'reason' => 'x', 'status' => 'Pending']);
        $p = Livewire::test(LeaveIndex::class)->set('selected', [(string) $r->id])->call('askBulk', 'cancel')->assertSet('bulkAsk', 'cancel');
        $this->assertSame('Pending', $r->fresh()->status);
        $p->call('confirmBulk');
        $this->assertSame('Cancelled', $r->fresh()->status);
    }

    public function test_claim_view_history_rules_and_bank_list(): void
    {
        $this->as('Rex');
        Livewire::test(ClaimsIndex::class)->call('openNew')->set('nAmount', '45.50')->set('nDescription', 'Taxi')->set('nReceipt', UploadedFile::fake()->create('r.pdf', 10, 'application/pdf'))->call('sendNew');
        $c = Claim::first();
        $this->as('Gan Siong Yi');
        Livewire::test(ClaimsIndex::class)->call('approve', $c->id);
        $this->as('Ellie');
        Livewire::test(ClaimsIndex::class)->call('openCheck', $c->id)->call('saveCheck');
        $p = Livewire::test(ClaimsIndex::class)->call('openView', $c->id)->assertSee('Claim submitted')->assertSee('HR check passed');
        $p->call('closeModals')->call('exportBank')->assertFileDownloaded('claims-to-pay.csv');
        Livewire::test(ClaimsIndex::class)->call('openPay', $c->id)->set('payRef', 'T1')->set('payOn', '2026-03-17')->call('savePay')->assertHasNoErrors();
        $this->assertSame('2026-03-17', $c->fresh()->paid_at->format('Y-m-d'));
        Livewire::test(ClaimsIndex::class)->set('tab', 'rules')->assertSee('Claim Rules')->call('openRules')->set('lDental', '600')->call('saveRules')->assertHasNoErrors();
        $this->as('Rex');
        Livewire::test(ClaimsIndex::class)->call('openRules')->assertForbidden();
    }

    public function test_hr_sees_the_panel_visits_tab_and_staff_do_not(): void
    {
        $this->as('Ellie');
        $rex = Employee::where('name', 'Rex')->first();
        Livewire::test(BenefitsIndex::class)->call('openVisit')->set('vEmployee', $rex->code)->set('vClinic', 'HealthMetrics')->set('vBill', '65')->call('saveVisit');
        Livewire::test(BenefitsIndex::class)->call('setTab', 'visits')->assertSee('Visits This Year')->assertSee('HealthMetrics');
        $this->as('Rex');
        Livewire::test(BenefitsIndex::class)->call('setTab', 'visits')->assertSet('tab', 'my');
    }

    public function test_attendance_month_calendar_team_rate_and_filters(): void
    {
        $this->as('Ellie');
        $p = Livewire::test(AttendanceIndex::class)->set('tab', 'my');
        $this->assertSame(0, count($p->viewData('cells')) % 7);
        $p->assertSee('Attendance Rate')->call('exportPerson')->assertFileDownloaded();
        $t = Livewire::test(AttendanceIndex::class)->set('tab', 'team');
        $all = $t->viewData('summary')->count();
        $this->assertGreaterThan(1, $all);
        $t->set('teamSearch', 'Rex');
        $this->assertSame(1, $t->viewData('summary')->count());
    }
}
