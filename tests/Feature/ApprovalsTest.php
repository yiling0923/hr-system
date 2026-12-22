<?php

namespace Tests\Feature;

use App\Livewire\Approvals\Index;
use App\Livewire\Notifications\Bell;
use App\Models\Claim;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Support\Approvals;
use App\Support\Claims;
use App\Support\WorkCalendar;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Fixed "today": Wednesday 18 March 2026. */
class ApprovalsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-03-18 10:00:00');
        CarbonImmutable::setTestNow('2026-03-18 10:00:00');
        Storage::fake('local');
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

    private function leave(string $who, string $from, string $type = 'Annual'): LeaveRequest
    {
        return LeaveRequest::create(['code' => 'LV-'.str_pad((string) (LeaveRequest::count() + 1), 3, '0', STR_PAD_LEFT), 'employee_id' => $this->emp($who)->id, 'type' => $type, 'from_on' => $from, 'to_on' => $from, 'days' => 1, 'reason' => 'Trip', 'status' => 'Pending']);
    }

    private function claim(string $who): Claim
    {
        return Claims::submit($this->emp($who), ['type' => 'Travel & Transport', 'amount' => '20', 'date' => '2026-03-10', 'description' => 'Taxi'], UploadedFile::fake()->create('r.pdf', 10));
    }

    public function test_each_person_sees_only_what_is_theirs_to_decide(): void
    {
        $this->leave('Rex', '2026-03-24');
        $this->claim('Rex');
        $this->assertCount(2, Approvals::for($this->emp('Gan Siong Yi')));     // Rex's manager
        $this->assertCount(0, Approvals::for($this->emp('Wilson Chia')));      // a colleague
        $this->assertCount(0, Approvals::for($this->emp('Rex')));              // never one's own
        $hrKinds = Approvals::for($this->emp('Ellie'))->pluck('kind')->all();
        $this->assertNotContains('Claim', $hrKinds);                           // HR sees the claim only at the HR-check stage
    }

    public function test_bulk_approve_and_reject_from_the_inbox(): void
    {
        $a = $this->leave('Rex', '2026-03-24');
        $b = $this->leave('Rex', '2026-03-25');
        $c = $this->leave('Rex', '2026-03-26');
        $cl = $this->claim('Rex');
        $this->signInAs('Gan Siong Yi');
        $this->get('/approvals')->assertOk()->assertSee('Approvals');
        Livewire::test(Index::class)->set('selected', ["leave:{$a->id}", "leave:{$b->id}", "claim:{$cl->id}"])->call('bulkApprove');
        $this->assertSame(2, $a->fresh()->stage);                               // leave: the Head is only the first of two approvals
        $this->assertSame('Pending', $b->fresh()->status);
        $this->assertSame('Pending HR Check', $cl->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'Bulk Approval']);

        Livewire::test(Index::class)->set('selected', ["leave:{$c->id}"])->call('askReject', 'bulk')->call('saveReject')->assertHasErrors('reason')
            ->set('reason', 'Team is short that day')->call('saveReject');
        $this->assertSame('Rejected', $c->fresh()->status);

        $this->signInAs('Ellie');                                               // HR gives the second leave approval and checks the claim in bulk
        Livewire::test(Index::class)->set('selected', ["leave:{$a->id}", "leave:{$b->id}"])->call('bulkApprove');
        $this->assertSame('Approved', $a->fresh()->status);
        $this->assertSame('Approved', $b->fresh()->status);
        Livewire::test(Index::class)->set('selected', ["claim:{$cl->id}"])->call('bulkApprove');
        $this->assertSame('Awaiting Payment', $cl->fresh()->status);
        Livewire::test(Index::class)->set('selected', ["claim:{$cl->id}"])->call('bulkApprove');   // paying is never bulk
        $this->assertSame('Awaiting Payment', $cl->fresh()->status);
    }

    public function test_someone_cannot_decide_what_is_not_theirs_by_ticking_it(): void
    {
        $a = $this->leave('Rex', '2026-03-24');
        $this->signInAs('Wilson Chia');
        Livewire::test(Index::class)->set('selected', ["leave:{$a->id}"])->call('bulkApprove');
        $this->assertSame('Pending', $a->fresh()->status);
    }

    public function test_mc_check_in_the_inbox_and_dental_check_is_not_bulk(): void
    {
        $sick = $this->leave('Rex', '2026-03-17', 'Sick');
        $sick->update(['status' => 'Approved', 'mc_status' => 'Pending check', 'mc_panel' => true, 'mc_bears_name' => true]);
        $this->signInAs('Ellie');
        Livewire::test(Index::class)->set('selected', ["mc:{$sick->id}"])->call('bulkApprove');
        $this->assertSame('Verified', $sick->fresh()->mc_status);

        $d = Claims::submit($this->emp('Rex'), ['type' => 'Dental & Optical', 'amount' => '50', 'date' => '2026-03-10', 'description' => 'Check'], UploadedFile::fake()->create('r.pdf', 10));
        Claims::approve($this->emp('Gan Siong Yi'), $d);
        $item = Approvals::for($this->emp('Ellie'))->firstWhere('key', "claim:{$d->id}");
        $this->assertFalse($item['bulk']);
    }

    public function test_the_bell_announces_only_new_actions_without_being_opened(): void
    {
        $this->leave('Rex', '2026-03-24');         // already waiting when the page opens: no pop-up
        $this->signInAs('Gan Siong Yi');
        $page = Livewire::test(Bell::class);
        $page->call('check')->assertNotDispatched('toast');

        $this->claim('Rex');                       // arrives after the page was opened
        $page->call('check')->assertDispatched('toast', fn ($name, $params) => str_contains($params['message'], 'New to action'))->assertDispatched('notify-sound');
        $page->call('check')->assertNotDispatched('toast')->assertNotDispatched('notify-sound');   // announced once only
    }

    public function test_the_bell_opens_with_decisions_about_me_in_one_line_each(): void
    {
        $c = $this->claim('Rex');
        Claims::approve($this->emp('Gan Siong Yi'), $c);
        $this->signInAs('Rex');
        Livewire::test(Bell::class)->call('toggle')->assertSee('Notifications')->assertSee('Claim Approved By Manager')->assertDontSee('Rex: ');
    }

    public function test_hr_is_warned_about_work_permits_and_passports_that_are_about_to_expire(): void
    {
        $rex = $this->emp('Rex');
        \App\Models\EmployeeDetail::create(['employee_id' => $rex->id, 'work_status' => 'Work permit', 'permit_expires_on' => '2026-04-10', 'passport_expires_on' => '2026-03-10']);
        $far = $this->emp('Wilson Chia');
        \App\Models\EmployeeDetail::create(['employee_id' => $far->id, 'work_status' => 'Work permit', 'permit_expires_on' => '2027-03-01']);

        $this->signInAs('Ellie');
        $items = Approvals::for($this->emp('Ellie'))->where('kind', 'Expiry');
        $this->assertCount(2, $items);                                     // Rex's permit (23 days) and passport (expired); Wilson's is a year away
        $this->assertSame('Expired 8d ago', $items->firstWhere('title', 'Passport expires 10 Mar 26')['when'][0]);
        $this->assertSame('b-red', $items->firstWhere('title', 'Work permit expires 10 Apr 26')['when'][1]);

        $this->signInAs('Rex');
        $this->assertCount(0, Approvals::for($this->emp('Rex'))->where('kind', 'Expiry'));   // staff do not get HR's reminders
    }

    public function test_dashboard_and_the_bell(): void
    {
        $this->leave('Rex', '2026-03-24');
        $this->signInAs('Gan Siong Yi');
        $this->get('/')->assertOk()->assertSee('Approvals Inbox');
        Livewire::test(Bell::class)->assertSee('1')->call('toggle')->assertSee('Open All');
        $this->signInAs('Ellie');
        $this->get('/')->assertOk()->assertSee('Headcount');
    }

    public function test_a_claim_in_the_inbox_opens_its_own_details(): void
    {
        $c = $this->claim('Rex');
        Claims::approve($this->emp('Gan Siong Yi'), $c);
        $this->signInAs('Ellie');
        $item = Approvals::for($this->emp('Ellie'))->firstWhere('key', "claim:{$c->id}");
        $this->assertStringContainsString('view='.$c->id, $item['url']);
        $this->get($item['url'])->assertOk()->assertSee($c->code);
        Livewire::withQueryParams(['view' => (string) $c->id])->test(\App\Livewire\Claims\Index::class)->assertSet('viewId', $c->id);
    }
}
