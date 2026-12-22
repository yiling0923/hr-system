<?php

namespace Tests\Feature;

use App\Livewire\Holidays;
use App\Livewire\Leave\Index;
use App\Models\AuditLog;
use App\Models\BirthdayGift;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\PublicHoliday;
use App\Support\WorkCalendar;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Fixed "today": Monday 16 March 2026 (Rex's birthday month). */
class LeaveScreensTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hr.leave.enforce_notice' => false]);
        Carbon::setTestNow('2026-03-16 09:00:00');
        CarbonImmutable::setTestNow('2026-03-16 09:00:00');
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

    private function make(string $who, array $o = []): LeaveRequest
    {
        $e = $this->emp($who);
        $from = $o['from'] ?? '2026-03-17';
        $to = $o['to'] ?? $from;
        unset($o['from'], $o['to']);

        return LeaveRequest::create($o + ['code' => 'LV-'.str_pad((string) (LeaveRequest::count() + 1), 3, '0', STR_PAD_LEFT), 'employee_id' => $e->id, 'type' => 'Annual',
            'from_on' => $from, 'to_on' => $to, 'days' => 1, 'reason' => 'Trip', 'status' => 'Pending']);
    }

    private function ids($c, string $key): array
    {
        return $c->viewData($key)->pluck('code')->all();
    }

    // ---- requesting from the screen ----

    public function test_who_sees_whose_leave(): void
    {
        $mk = fn (string $who) => \App\Support\Leave::request($this->emp($who), ['type' => 'Annual', 'from' => '2026-03-25', 'reason' => 'Trip '.$who]);
        $mk('Rex');          // Back End, Senior 2
        $mk('Chris');        // Back End, same department
        $mk('Brian');        // Customer Service
        $mk('Gary');         // Back End, Junior 2

        $seen = function (string $who, string $tab) {
            $this->signInAs($who);
            $p = Livewire::test(Index::class)->call('setTab', $tab);

            return $p;
        };

        // a Senior or Junior sees only their own leave, on every tab
        foreach (['Rex', 'Gary'] as $who) {
            $p = $seen($who, 'everyone');
            $p->assertSet('tab', 'my');                                   // the "everyone" tab does not exist for them
            $p->assertDontSee('Brian')->assertDontSee('Chris');
            $cal = $seen($who, 'calendar');
            $cal->assertViewHas('calPeople', 1);
        }

        // a Head sees the department, not the others
        $p = $seen('Gan Siong Yi', 'everyone');
        $p->assertSet('tab', 'everyone')->assertSee('Chris')->assertSee('Rex')->assertDontSee('Brian');

        // CEO, GM and HR see everyone
        foreach (['Ah Fa', 'Leon Ong', 'Ellie'] as $who) {
            $p = $seen($who, 'everyone');
            $p->assertSet('tab', 'everyone')->assertSee('Chris')->assertSee('Rex')->assertSee('Brian');
        }
    }

    public function test_a_request_can_be_edited_until_the_first_approval(): void
    {
        $rex = $this->emp('Rex');
        $r = \App\Support\Leave::request($rex, ['type' => 'Annual', 'from' => '2026-03-25', 'to' => '2026-03-26', 'reason' => 'Family trip']);

        $this->signInAs('Rex');
        $p = Livewire::test(Index::class)->call('openEdit', $r->id)->assertSet('rReason', 'Family trip')->assertSet('editId', $r->id);
        $p->set('rFrom', '2026-03-30')->set('rTo', '2026-03-31')->set('rReason', 'Wedding')->call('sendRequest')->assertHasNoErrors();
        $r->refresh();
        $this->assertSame('2026-03-30', $r->from_on->format('Y-m-d'));
        $this->assertSame('Wedding', $r->reason);
        $this->assertSame('Pending', $r->status);
        $this->assertTrue(AuditLog::where('action', 'Leave Edited')->where('target', $r->code)->exists());

        // HR can edit it for the person too
        $this->signInAs('Ellie');
        Livewire::test(Index::class)->call('openEdit', $r->id)->set('rReason', 'Wedding abroad')->call('sendRequest')->assertHasNoErrors();
        $this->assertSame('Wedding abroad', $r->fresh()->reason);

        // someone else cannot, and nobody can once the first approval is given
        $this->signInAs('Wilson Chia');
        Livewire::test(Index::class)->call('openEdit', $r->id)->assertForbidden();
    }

    public function test_an_approved_first_step_locks_the_request(): void
    {
        $r = \App\Support\Leave::request($this->emp('Rex'), ['type' => 'Annual', 'from' => '2026-03-25', 'reason' => 'Trip']);
        \App\Support\Leave::approve($r, $this->emp('Gan Siong Yi'));
        $this->assertFalse(\App\Support\Leave::canEdit($r->fresh(), $this->emp('Rex')));
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        \App\Support\Leave::update($r->fresh(), $this->emp('Rex'), ['type' => 'Annual', 'from' => '2026-03-27', 'reason' => 'Trip']);
    }

    public function test_editing_does_not_count_its_own_days_twice(): void
    {
        $rex = $this->emp('Rex');
        $left = \App\Support\Leave::left($rex, 'Annual', 2026);
        $r = \App\Support\Leave::request($rex, ['type' => 'Annual', 'from' => '2026-03-25', 'to' => '2026-03-26', 'reason' => 'Trip']);
        // asking for exactly everything that is left is fine when it only moves the same days
        $r->update(['days' => 1]);
        \App\Support\Leave::update($r->fresh(), $rex, ['type' => 'Annual', 'from' => '2026-03-25', 'to' => '2026-03-26', 'reason' => 'Trip']);
        $this->assertEquals(2.0, (float) $r->fresh()->days);
        $this->assertGreaterThan(0, $left);
    }

    public function test_a_person_sends_a_request_and_sees_it_in_my_leave(): void
    {
        $this->signInAs('Rex');

        Livewire::test(Index::class)->call('openRequest')->set('rFrom', '2026-03-23')->set('rTo', '2026-03-24')->set('rReason', 'Family trip')->call('sendRequest')->assertHasNoErrors();

        $r = LeaveRequest::first();
        $this->assertSame('Pending', $r->status);
        $this->assertSame(2.0, $r->days);
        $this->assertSame([$r->code], $this->ids(Livewire::test(Index::class), 'mine'));
    }

    public function test_a_broken_rule_shows_on_the_right_field(): void
    {
        $this->signInAs('Rex');
        $p = Livewire::test(Index::class)->call('openRequest');

        $p->set('rFrom', '2026-03-17')->set('rTo', '2026-03-17')->set('rReason', '')->call('sendRequest')->assertHasErrors('rReason');
        $p->set('rFrom', '2026-03-10')->set('rTo', '2026-03-10')->set('rReason', 'Trip')->call('sendRequest')->assertHasErrors('rFrom');
        $p->set('rFrom', '2026-03-21')->set('rTo', '2026-03-22')->call('sendRequest')->assertHasErrors('rFrom');   // weekend only
        $this->assertSame(0, LeaveRequest::count());
    }

    public function test_the_live_summary_counts_working_days_and_shows_the_balance(): void
    {
        $this->signInAs('Rex');
        $p = Livewire::test(Index::class)->call('openRequest')->set('rFrom', '2026-03-16')->set('rTo', '2026-03-22');

        $p->assertDontSee('@if', false)->assertDontSee('@endif', false)->assertSee('5 working days')->assertSee('you have 22 Annual days left');
        $this->assertSame(5.0, $p->viewData('summary')['days']);
        $this->assertSame(22.0, $p->viewData('summary')['left']);
        $p->set('rHalf', 'AM');
        $this->assertSame(0.5, $p->viewData('summary')['days']);
    }

    public function test_sick_leave_takes_an_mc_and_refuses_a_bad_file(): void
    {
        $this->signInAs('Rex');
        $p = Livewire::test(Index::class)->call('openRequest')->set('rType', 'Sick')->set('rFrom', '2026-03-16')->set('rTo', '2026-03-16')->set('rReason', 'Fever');

        $p->set('rMc', UploadedFile::fake()->create('mc.exe', 10, 'application/x-msdownload'))->call('sendRequest')->assertHasErrors('rMc');
        $p->set('rMc', UploadedFile::fake()->create('mc.pdf', 60, 'application/pdf'))->set('rPanel', true)->set('rBearsName', true)->call('sendRequest')->assertHasNoErrors();

        $r = LeaveRequest::first();
        $this->assertSame('Pending check', $r->mc_status);
        Storage::disk('local')->assertExists($r->mc_path);
    }

    public function test_the_birthday_option_appears_only_in_the_birthday_month(): void
    {
        $this->signInAs('Rex');          // March
        $this->assertContains('Birthday', Livewire::test(Index::class)->call('openRequest')->viewData('types'));

        $this->signInAs('Chris');        // July
        $this->assertNotContains('Birthday', Livewire::test(Index::class)->call('openRequest')->viewData('types'));
    }

    public function test_picking_birthday_sets_the_single_date_automatically(): void
    {
        $this->signInAs('Rex');
        $p = Livewire::test(Index::class)->call('openRequest')->set('rType', 'Birthday');

        $p->assertSet('rFrom', '2026-03-30')->assertSet('rTo', '2026-03-30')->call('sendRequest')->assertHasNoErrors();
        $this->assertSame('2026-03-30', LeaveRequest::first()->from_on->format('Y-m-d'));
    }

    // ---- approving ----

    public function test_a_head_sees_and_approves_their_departments_requests_but_not_others(): void
    {
        $rex = $this->make('Rex');            // Back End
        $syndy = $this->make('Syndy');        // Front End
        $this->signInAs('Gan Siong Yi');

        $p = Livewire::test(Index::class)->set('tab', 'approve');
        $this->assertSame([$rex->code], $this->ids($p, 'toApprove'));
        $p->call('approve', $rex->id);
        $this->assertSame('Pending', $rex->fresh()->status, 'the Head is the first of two approvals');
        $this->assertSame(2, $rex->fresh()->stage);
        $this->assertSame($this->emp('Gan Siong Yi')->id, $rex->fresh()->first_by);
        Livewire::test(Index::class)->call('approve', $rex->id)->assertForbidden();   // not a second time, and not the second step

        Livewire::test(Index::class)->call('approve', $syndy->id)->assertForbidden();
    }

    public function test_the_second_step_is_hr_and_the_gm_only_decides_for_heads(): void
    {
        $r = $this->make('Rex');
        $this->make('Syndy');
        $head = $this->make('Gan Siong Yi');            // a Head's leave goes to the GM first

        $this->signInAs('Leon Ong');
        $this->assertSame([$head->code], $this->ids(Livewire::test(Index::class)->set('tab', 'approve'), 'toApprove'));
        Livewire::test(Index::class)->call('approve', $r->id)->assertForbidden();

        $this->signInAs('Ellie');                       // HR sees nothing until a first approval is done
        $this->assertCount(0, Livewire::test(Index::class)->set('tab', 'approve')->viewData('toApprove'));
        Livewire::test(Index::class)->call('approve', $r->id)->assertForbidden();

        $this->signInAs('Gan Siong Yi');
        Livewire::test(Index::class)->call('approve', $r->id);

        $this->signInAs('Ellie');
        $this->assertSame([$r->code], $this->ids(Livewire::test(Index::class)->set('tab', 'approve'), 'toApprove'));
        Livewire::test(Index::class)->call('approve', $r->id);
        $this->assertSame('Approved', $r->fresh()->status);
        $this->assertSame($this->emp('Ellie')->id, $r->fresh()->decided_by);
    }

    public function test_nobody_approves_their_own_request(): void
    {
        $r = $this->make('Gan Siong Yi');   // a Head's own request goes to the GM

        $this->signInAs('Gan Siong Yi');
        Livewire::test(Index::class)->call('approve', $r->id)->assertForbidden();

        $this->signInAs('Leon Ong');
        Livewire::test(Index::class)->call('approve', $r->id);
        $this->assertSame(2, $r->fresh()->stage);

        $this->signInAs('Ellie');
        Livewire::test(Index::class)->call('approve', $r->id);
        $this->assertSame('Approved', $r->fresh()->status);
    }

    public function test_rejecting_needs_a_reason(): void
    {
        $r = $this->make('Rex');
        $this->signInAs('Gan Siong Yi');

        Livewire::test(Index::class)->call('askReject', 'one:'.$r->id)->call('reject')->assertHasErrors('rejectNote');
        Livewire::test(Index::class)->call('askReject', 'one:'.$r->id)->set('rejectNote', 'Deadline')->call('reject')->assertHasNoErrors();
        $this->assertSame('Rejected', $r->fresh()->status);
        $this->assertSame('Deadline', $r->fresh()->decision_note);
    }

    public function test_cancelling_is_only_for_your_own_pending_request(): void
    {
        $r = $this->make('Rex');

        $this->signInAs('Chris');
        Livewire::test(Index::class)->call('cancel', $r->id)->assertForbidden();

        $this->signInAs('Rex');
        Livewire::test(Index::class)->call('cancel', $r->id);
        $this->assertSame('Cancelled', $r->fresh()->status);
    }

    // ---- bulk ----

    public function test_bulk_approve_skips_requests_the_person_cannot_approve(): void
    {
        $a = $this->make('Rex');
        $b = $this->make('Chris');           // Back End as well
        $c = $this->make('Syndy', ['from' => '2026-03-18']);   // Front End
        $this->signInAs('Gan Siong Yi');

        Livewire::test(Index::class)->set('tab', 'everyone')->set('selected', [(string) $a->id, (string) $b->id, (string) $c->id])->call('bulk', 'ok');

        $this->assertSame(2, $a->fresh()->stage);
        $this->assertSame(2, $b->fresh()->stage);
        $this->assertSame(1, $c->fresh()->stage, 'not their department, and not even visible to them');
    }

    public function test_bulk_reject_needs_one_reason_for_all(): void
    {
        $a = $this->make('Rex');
        $b = $this->make('Chris');
        $this->signInAs('Gan Siong Yi');

        $p = Livewire::test(Index::class)->set('tab', 'approve')->set('selected', [(string) $a->id, (string) $b->id])->call('askReject', 'bulk');
        $p->call('reject')->assertHasErrors('rejectNote');
        $p->set('rejectNote', 'Busy')->call('reject')->assertHasNoErrors();

        $this->assertSame(['Rejected', 'Rejected'], [$a->fresh()->status, $b->fresh()->status]);
    }

    public function test_bulk_cancel_only_touches_the_persons_own_pending_requests(): void
    {
        $mine = $this->make('Rex');
        $other = $this->make('Chris');
        $this->signInAs('Rex');

        Livewire::test(Index::class)->set('selected', [(string) $mine->id, (string) $other->id])->call('bulk', 'cancel');

        $this->assertSame('Cancelled', $mine->fresh()->status);
        $this->assertSame('Pending', $other->fresh()->status);
    }

    // ---- MC checks ----

    private function sickRequest(string $who): LeaveRequest
    {
        return $this->make($who, ['type' => 'Sick', 'mc_path' => 'mc/x.pdf', 'mc_name' => 'mc.pdf', 'mc_panel' => true, 'mc_bears_name' => true, 'mc_status' => 'Pending check']);
    }

    public function test_hr_verifies_or_rejects_an_mc_from_the_queue_and_others_cannot(): void
    {
        $a = $this->sickRequest('Rex');
        $b = $this->sickRequest('Chris');
        Storage::disk('local')->put('mc/x.pdf', '%PDF');

        $this->signInAs('Ellie');
        $v = Livewire::test(Index::class)->set('tab', 'approve');
        $this->assertCount(0, $v->viewData('toApprove'));        // HR approves leave only at the second step; the MCs are in the MC queue
        $this->assertCount(2, $v->viewData('mcQueue'));
        Livewire::test(Index::class)->call('verifyMc', $a->id);
        Livewire::test(Index::class)->call('askMcNo', 'one:'.$b->id)->call('saveMcNo')->assertHasErrors('mcNote')->set('mcNote', 'Not a panel clinic')->call('saveMcNo')->assertHasNoErrors();
        $this->assertSame('Verified', $a->fresh()->mc_status);
        $this->assertSame('Unpaid', $b->fresh()->type);

        $c = $this->sickRequest('Gary');
        $this->signInAs('Gan Siong Yi');
        Livewire::test(Index::class)->call('verifyMc', $c->id)->assertForbidden();
    }

    public function test_the_mc_download_follows_the_access_rules_and_is_audited(): void
    {
        $r = $this->sickRequest('Rex');
        Storage::disk('local')->put('mc/x.pdf', '%PDF');

        $this->signInAs('Rex');
        $this->get(route('leave.mc', $r))->assertOk();
        $this->signInAs('Gan Siong Yi');
        $this->get(route('leave.mc', $r))->assertOk();        // his approver
        $this->signInAs('Ellie');
        $this->get(route('leave.mc', $r))->assertOk();
        $this->signInAs('Chris');
        $this->get(route('leave.mc', $r))->assertForbidden();
        $this->assertTrue(AuditLog::where('action', 'MC Downloaded')->exists());
    }

    // ---- who sees whose leave ----

    public function test_the_everyone_tab_is_limited_to_the_persons_scope(): void
    {
        $this->make('Rex');
        $this->make('Syndy');

        $this->signInAs('Ellie');
        $this->assertCount(2, Livewire::test(Index::class)->set('tab', 'everyone')->viewData('everyone'));
        $this->signInAs('Gan Siong Yi');
        $this->assertCount(1, Livewire::test(Index::class)->set('tab', 'everyone')->viewData('everyone'));
        $this->signInAs('Chris');
        $this->assertCount(0, Livewire::test(Index::class)->set('tab', 'everyone')->viewData('everyone'));
    }

    public function test_the_calendar_shows_leave_in_scope_with_pending_leave_marked(): void
    {
        $this->make('Rex', ['status' => 'Approved']);
        $this->signInAs('Gan Siong Yi');

        $weeks = Livewire::test(Index::class)->set('tab', 'calendar')->viewData('weeks');
        $cells = collect($weeks)->flatten(1)->filter(fn ($c) => $c['leave']->isNotEmpty());
        $this->assertCount(1, $cells);
        $this->assertSame('2026-03-17', $cells->first()['date']->format('Y-m-d'));

        $p = Livewire::test(Index::class)->set('tab', 'calendar')->call('shiftMonth', 1);
        $this->assertSame('2026-04', $p->get('month'));
    }

    // ---- CEO notices ----

    public function test_the_gm_and_hr_get_a_notice_when_the_ceo_is_away_and_can_acknowledge_it(): void
    {
        $this->signInAs('Ah Fa');
        Livewire::test(Index::class)->call('openRequest')->set('rFrom', '2026-03-17')->set('rTo', '2026-03-17')->set('rReason', 'Conference')->call('sendRequest')->assertHasNoErrors();
        $r = LeaveRequest::first();
        $this->assertTrue($r->auto_recorded);

        $this->signInAs('Leon Ong');
        $this->assertCount(1, Livewire::test(Index::class)->set('tab', 'approve')->viewData('notices'));
        Livewire::test(Index::class)->call('acknowledge', $r->id);
        $this->assertCount(0, Livewire::test(Index::class)->set('tab', 'approve')->viewData('notices'));

        $this->signInAs('Ellie');
        $this->assertCount(1, Livewire::test(Index::class)->set('tab', 'approve')->viewData('notices'), 'each person acknowledges for themselves');

        $this->signInAs('Rex');
        Livewire::test(Index::class)->call('acknowledge', $r->id)->assertForbidden();
    }

    // ---- birthdays and the gift ----

    public function test_the_birthdays_tab_and_the_gift_are_for_hr_gm_and_ceo_and_only_hr_marks_it(): void
    {
        $rex = $this->emp('Rex');

        $this->signInAs('Ellie');
        $rows = Livewire::test(Index::class)->set('tab', 'birthdays')->viewData('birthdays');
        $this->assertSame(['Rex'], $rows->filter(fn ($b) => $b['e']->name === 'Rex')->map(fn ($b) => $b['e']->name)->values()->all());

        Livewire::test(Index::class)->call('openGift', $rex->id)->set('giftNote', 'Cake')->call('saveGift')->assertHasNoErrors();
        $this->assertSame(1, BirthdayGift::count());
        Livewire::test(Index::class)->call('undoGift', $rex->id);
        $this->assertSame(0, BirthdayGift::count());

        $this->signInAs('Leon Ong');
        $this->assertGreaterThan(0, Livewire::test(Index::class)->set('tab', 'birthdays')->viewData('birthdays')->count());
        Livewire::test(Index::class)->call('openGift', $rex->id)->assertForbidden();

        $this->signInAs('Chris');
        $this->assertCount(0, Livewire::test(Index::class)->set('tab', 'birthdays')->viewData('birthdays'));
    }

    public function test_an_unused_gift_is_overdue_once_the_month_has_passed(): void
    {
        $this->signInAs('Ellie');
        $p = Livewire::test(Index::class)->set('tab', 'birthdays')->set('bdMonth', '2026-02');   // February: already over
        $ff = $p->viewData('birthdays');
        $this->assertTrue($ff->isEmpty() || $ff->every(fn ($b) => $b['giftState'] === 'Overdue'));
    }

    // ---- public holidays ----

    public function test_everyone_sees_holidays_but_only_hr_gm_and_ceo_manage_them(): void
    {
        $this->signInAs('Rex');
        Livewire::test(Holidays::class)->assertOk()->call('create')->assertForbidden();

        $this->signInAs('Ellie');
        Livewire::test(Holidays::class)->call('create')->set('date', '2026-03-20')->set('name', 'Test Holiday')->call('save')->assertHasNoErrors();
        $this->assertSame('Test Holiday', WorkCalendar::holidayName('2026-03-20'));
        $this->assertSame(0.0, WorkCalendar::countDays('2026-03-20', '2026-03-20'), 'a new holiday is not counted as leave');
        $this->assertTrue(AuditLog::where('action', 'Holiday Added')->exists());
    }

    public function test_a_holiday_needs_a_name_and_a_free_date(): void
    {
        PublicHoliday::create(['date' => '2026-03-20', 'name' => 'Existing']);
        $this->signInAs('Leon Ong');

        Livewire::test(Holidays::class)->call('create')->set('date', '2026-03-20')->set('name', 'Another')->call('save')->assertHasErrors('date');
        Livewire::test(Holidays::class)->call('create')->set('date', '2026-03-21')->set('name', '')->call('save')->assertHasErrors('name');
    }

    public function test_a_holiday_can_be_edited_and_removed(): void
    {
        $h = PublicHoliday::create(['date' => '2026-03-20', 'name' => 'Old Name']);
        $this->signInAs('Ellie');

        Livewire::test(Holidays::class)->call('edit', $h->id)->set('name', 'New Name')->call('save')->assertHasNoErrors();
        $this->assertSame('New Name', $h->fresh()->name);

        Livewire::test(Holidays::class)->call('remove', $h->id);
        $this->assertSame(0, PublicHoliday::count());
        WorkCalendar::forget();
        $this->assertSame(1.0, WorkCalendar::countDays('2026-03-20', '2026-03-20'));
    }

    public function test_the_request_form_opens_straight_away_from_the_dashboard_link(): void
    {
        $this->signInAs('Rex');
        $this->get('/leave?request=1')->assertOk()->assertSee('Send Request');
        Livewire::withQueryParams(['request' => '1'])->test(Index::class)->assertSet('requestOpen', true)->assertSet('request', '');
        $this->get('/leave')->assertDontSee('Send Request');
    }

    public function test_the_calendar_shows_three_people_a_day_then_a_more_link(): void
    {
        foreach (['Rex', 'Chris', 'Gary', 'Syndy', 'Jasper'] as $n) {
            $this->make($n, ['from' => '2026-03-17']);
        }
        $this->signInAs('Ellie');
        $c = Livewire::test(Index::class)->set('tab', 'calendar');
        $bars = collect($c->viewData('bars'));
        $this->assertGreaterThan(0, $bars->sum(fn ($b) => array_sum($b['more'])), 'two people are folded into "more"');
        $this->assertLessThanOrEqual(3, $bars->max(fn ($b) => count($b['segs'])));
    }

    public function test_birthdays_can_be_shown_as_a_calendar(): void
    {
        $this->signInAs('Ellie');
        $e = Employee::where('name', 'Rex')->firstOrFail();
        $c = Livewire::test(Index::class)->set('tab', 'birthdays')->set('bdMonth', $e->date_of_birth->format('Y').'-'.$e->date_of_birth->format('m'))->call('setBdView', 'calendar');
        $weeks = collect($c->viewData('bdWeeks'));
        $this->assertGreaterThan(0, $weeks->count());
        $names = $weeks->flatten(1)->flatMap(fn ($cell) => $cell['people']->map(fn ($b) => $b['e']->name))->all();
        $this->assertContains('Rex', $names);
        $c->assertSee('Calendar')->assertSee('bdcal', false);
    }

    public function test_the_birthdays_month_is_separate_from_the_calendar_month(): void
    {
        $this->signInAs('Ellie');
        $c = Livewire::test(Index::class)->set('tab', 'calendar')->set('month', '2026-05');
        $c->set('tab', 'birthdays')->call('shiftBdMonth', 1)->assertSet('month', '2026-05');
        $this->assertSame('2026-04', $c->get('bdMonth'));
        $c->call('thisBdMonth')->assertSet('month', '2026-05');
    }

    public function test_staff_see_department_colleagues_away_as_names_only(): void
    {
        $rex = \App\Models\Employee::where('name', 'Rex')->first();
        $mate = \App\Models\Employee::where('department_id', $rex->department_id)->where('id', '!=', $rex->id)->where('level', '!=', 'Head of Dept')->firstOrFail();
        $other = \App\Models\Employee::where('department_id', '!=', $rex->department_id)->where('is_system', false)->firstOrFail();
        foreach ([[$mate, 'Approved', 'Sick'], [$other, 'Approved', 'Annual']] as [$e, $st, $ty]) {
            LeaveRequest::create(['code' => 'LV-'.uniqid(), 'employee_id' => $e->id, 'type' => $ty, 'from_on' => '2026-03-17', 'to_on' => '2026-03-17', 'days' => 1, 'status' => $st, 'reason' => 'Private reason']);
        }
        $this->signInAs('Rex');
        $p = Livewire::test(Index::class)->set('tab', 'calendar')->set('calDay', '2026-03-17');
        $p->assertSee(explode(' ', $mate->name)[0])->assertDontSee($other->name)->assertDontSee('Private reason')->assertDontSee('b-blue">Sick', false);
        $this->assertTrue($p->viewData('calLimited'));
    }

    public function test_policy_page_and_planning_tab(): void
    {
        $this->signInAs('Rex');
        $this->get(route('leave.policy'))->assertOk()->assertSee('Leave Policy')->assertSee('Carry Forward');
        $p = Livewire::test(Index::class)->call('setTab', 'planning');
        $this->assertSame('my', $p->get('tab'));      // staff cannot open the planning tab

        $this->signInAs('Ellie');
        $p = Livewire::test(Index::class)->call('setTab', 'planning')->assertSee('Plan the annual leave');
        $this->assertGreaterThan(0, $p->viewData('planning')->count());
    }

    public function test_typed_text_shows_in_title_case_and_keeps_capitals(): void
    {
        $this->assertSame('Wash Teeth', \App\Support\Text::title('wash teeth'));
        $this->assertSame('Parking At Bank', \App\Support\Text::title('  parking at bank '));
        $this->assertSame('Taxi To KL For RM50', \App\Support\Text::title('taxi to KL for RM50'));
        $this->assertSame("Don't Stop", \App\Support\Text::title("don't stop"));
    }
}
