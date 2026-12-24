<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BirthdayGift;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\PublicHoliday;
use App\Support\Leave;
use App\Support\WorkCalendar;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Fixed "today": Monday 16 March 2026. Friday 20 March is a public holiday. */
class LeaveRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hr.leave.enforce_notice' => false]);
        CarbonImmutable::setTestNow('2026-03-16 09:00:00');
        \Illuminate\Support\Carbon::setTestNow('2026-03-16 09:00:00');
        Storage::fake('local');
        $this->seed(DemoCompanySeeder::class);
        PublicHoliday::create(['date' => '2026-03-20', 'name' => 'Test Holiday']);
        WorkCalendar::forget();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        \Illuminate\Support\Carbon::setTestNow();
        WorkCalendar::forget();
        parent::tearDown();
    }

    private function emp(string $n): Employee
    {
        return Employee::where('name', $n)->firstOrFail();
    }

    private function req(Employee $e, array $d, ?UploadedFile $mc = null): LeaveRequest
    {
        return Leave::request($e, $d + ['type' => 'Annual', 'reason' => 'Family trip'], $mc);
    }

    private function refuses(callable $fn, string $field): void
    {
        try {
            $fn();
            $this->fail("expected a refusal on {$field}");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }

    // ---- working days ----

    public function test_weekends_and_public_holidays_are_not_counted(): void
    {
        $this->assertSame(4.0, WorkCalendar::countDays('2026-03-16', '2026-03-22'));   // Mon-Sun with Friday a holiday
        $this->assertSame(0.0, WorkCalendar::countDays('2026-03-21', '2026-03-22'));   // a weekend
        $this->assertSame(0.5, WorkCalendar::countDays('2026-03-17', '2026-03-17', 'AM'));
        $this->assertSame(0.0, WorkCalendar::countDays('2026-03-20', '2026-03-20', 'AM'));
        $this->assertSame('Test Holiday', WorkCalendar::holidayName('2026-03-20'));
    }

    // ---- requesting ----

    public function test_a_request_is_pending_with_the_working_days_counted_and_audited(): void
    {
        $r = $this->req($this->emp('Rex'), ['from' => '2026-03-17', 'to' => '2026-03-23']);   // Tue to Mon: 17,18,19,23 (20 holiday)

        $this->assertSame('Pending', $r->status);
        $this->assertSame(4.0, $r->days);
        $this->assertSame('LV-001', $r->code);
        $this->assertTrue(AuditLog::where('action', 'Leave Requested')->exists());
    }

    public function test_the_basic_checks(): void
    {
        $rex = $this->emp('Rex');
        $this->refuses(fn () => $this->req($rex, ['type' => 'Holiday', 'from' => '2026-03-17']), 'type');
        $this->refuses(fn () => $this->req($rex, ['from' => '']), 'from');
        $this->refuses(fn () => $this->req($rex, ['from' => '2026-03-18', 'to' => '2026-03-17']), 'to');
        $this->refuses(fn () => $this->req($rex, ['from' => '2026-03-13']), 'from');                          // the past
        $this->refuses(fn () => $this->req($rex, ['from' => '2026-03-21', 'to' => '2026-03-22']), 'from');    // only a weekend
        $this->refuses(fn () => $this->req($rex, ['from' => '2026-03-17', 'reason' => 'x']), 'reason');
        $this->refuses(fn () => $this->req($rex, ['from' => '2026-03-17', 'to' => '2026-03-18', 'half' => 'AM']), 'half');
        $this->assertSame(0, LeaveRequest::count());
    }

    public function test_overlapping_requests_are_refused_but_the_two_halves_of_a_day_are_fine(): void
    {
        $rex = $this->emp('Rex');
        $this->req($rex, ['from' => '2026-03-17', 'half' => 'AM']);

        $this->req($rex, ['from' => '2026-03-17', 'half' => 'PM']);                                          // the other half
        $this->refuses(fn () => $this->req($rex, ['from' => '2026-03-17', 'half' => 'AM']), 'from');        // same half
        $this->refuses(fn () => $this->req($rex, ['from' => '2026-03-17']), 'from');                        // whole day
        $this->refuses(fn () => $this->req($rex, ['from' => '2026-03-16', 'to' => '2026-03-18']), 'from');  // a range over it
        $this->assertSame(2, LeaveRequest::count());
    }

    public function test_a_cancelled_or_rejected_request_frees_the_dates(): void
    {
        $rex = $this->emp('Rex');
        $r = $this->req($rex, ['from' => '2026-03-17']);
        Leave::cancel($r, $rex);

        $this->req($rex, ['from' => '2026-03-17'])->save();
        $this->assertSame(1, LeaveRequest::where('status', 'Pending')->count());
    }

    public function test_the_yearly_balance_is_enforced_and_unpaid_leave_is_not_limited(): void
    {
        $rex = $this->emp('Rex');
        $this->req($rex, ['from' => '2026-03-23', 'to' => '2026-04-03']);                       // 10 working days of 14
        $this->assertSame(12.0, Leave::left($rex, 'Annual'));                                    // Senior with 3-4 years: 16 a year + 6 carried from last year, minus 10

        $this->refuses(fn () => $this->req($rex, ['from' => '2026-04-06', 'to' => '2026-04-22']), 'from');   // 13 > 12 left
        $this->req($rex, ['from' => '2026-04-06', 'to' => '2026-04-21']);                       // exactly 12
        $this->assertSame(0.0, Leave::left($rex, 'Annual'));
        $this->req($rex, ['type' => 'Unpaid', 'from' => '2026-05-04', 'to' => '2026-05-29']);   // unpaid: no limit
        $this->assertNull(Leave::left($rex, 'Unpaid'));
    }

    public function test_the_balance_counts_pending_and_approved_but_not_rejected_requests(): void
    {
        $rex = $this->emp('Rex');
        $r = $this->req($rex, ['type' => 'Other', 'from' => '2026-03-17', 'to' => '2026-03-19']);     // 3 of 3
        $this->assertSame(0.0, Leave::left($rex, 'Other'));

        Leave::reject($r, $this->emp('Gan Siong Yi'), 'Busy week');
        $this->assertSame(3.0, Leave::left($rex, 'Other'));
    }

    public function test_sick_leave_needs_an_mc_and_can_be_a_few_days_back(): void
    {
        $rex = $this->emp('Rex');
        $this->refuses(fn () => $this->req($rex, ['type' => 'Sick', 'from' => '2026-03-16', 'reason' => 'Fever']), 'mc');
        $this->refuses(fn () => $this->req($rex, ['type' => 'Sick', 'from' => '2026-03-02', 'reason' => 'Fever'], UploadedFile::fake()->create('mc.pdf', 50)), 'from');   // 14 days back

        $r = $this->req($rex, ['type' => 'Sick', 'from' => '2026-03-12', 'reason' => 'Fever', 'mc_panel' => true, 'mc_bears_name' => true], UploadedFile::fake()->create('mc.pdf', 50, 'application/pdf'));
        $this->assertSame('Pending check', $r->mc_status);
        $this->assertTrue($r->mc_panel);
        Storage::disk('local')->assertExists($r->mc_path);
    }

    public function test_the_ceos_leave_is_recorded_automatically(): void
    {
        $r = $this->req($this->emp('Ah Fa'), ['from' => '2026-03-17']);

        $this->assertSame('Approved', $r->status);
        $this->assertTrue($r->auto_recorded);
        $this->assertNull($r->decided_by);
        $this->assertTrue(AuditLog::where('action', 'Leave Recorded')->exists());
    }

    // ---- birthday leave ----

    public function test_birthday_leave_is_only_in_the_birthday_month_and_one_day_set_automatically(): void
    {
        $rex = $this->emp('Rex');           // born 28 March 1993: Saturday 28 March 2026
        $this->assertSame(1.0, Leave::birthdayLeft($rex));
        $this->assertSame('2026-03-30', Leave::birthdayLeaveDate($rex)->format('Y-m-d'), 'the birthday is a Saturday, so the next working day');

        $r = Leave::request($rex, ['type' => 'Birthday', 'from' => '2026-03-02']);   // the date typed is ignored
        $this->assertSame('2026-03-30', $r->from_on->format('Y-m-d'));
        $this->assertSame(1.0, $r->days);
        $this->assertSame(0.0, Leave::birthdayLeft($rex));
    }

    public function test_birthday_leave_in_another_month_is_refused(): void
    {
        $this->refuses(fn () => Leave::request($this->emp('Chris'), ['type' => 'Birthday', 'from' => '2026-03-17']), 'type');   // Chris: July
    }

    public function test_a_birthday_that_has_already_passed_this_month_uses_the_next_working_day(): void
    {
        $e = $this->emp('Rex');
        $e->update(['date_of_birth' => '1993-03-05']);

        $this->assertSame('2026-03-16', Leave::birthdayLeaveDate($e->fresh())->format('Y-m-d'));
    }

    public function test_birthday_leave_can_be_two_half_days_but_no_more_than_one_day(): void
    {
        $rex = $this->emp('Rex');
        Leave::request($rex, ['type' => 'Birthday', 'half' => 'AM']);
        Leave::request($rex, ['type' => 'Birthday', 'half' => 'PM']);

        $this->assertSame(0.0, Leave::birthdayLeft($rex));
        $this->refuses(fn () => Leave::request($rex, ['type' => 'Birthday', 'half' => 'AM']), 'from');   // that day is already taken
    }

    public function test_birthday_leave_cannot_be_used_twice_in_a_year_even_on_another_day(): void
    {
        $rex = $this->emp('Rex');
        Leave::request($rex, ['type' => 'Birthday']);   // the whole day
        \Illuminate\Support\Carbon::setTestNow('2026-03-31 09:00:00');
        CarbonImmutable::setTestNow('2026-03-31 09:00:00');

        $this->refuses(fn () => Leave::request($rex, ['type' => 'Birthday']), 'type');
    }

    public function test_birthday_leave_needs_a_date_of_birth(): void
    {
        $e = $this->emp('Rex');
        $e->update(['date_of_birth' => null]);

        $this->refuses(fn () => Leave::request($e->fresh(), ['type' => 'Birthday']), 'type');
    }

    public function test_the_29_february_birthday_falls_on_the_28th_in_other_years(): void
    {
        $e = $this->emp('Rex');
        $e->update(['date_of_birth' => '1992-02-29']);

        $this->assertSame('2026-02-28', Leave::birthday($e->fresh(), 2026)->format('Y-m-d'));
        $this->assertSame('2028-02-29', Leave::birthday($e->fresh(), 2028)->format('Y-m-d'));
    }

    // ---- deciding ----

    public function test_who_may_approve(): void
    {
        $rex = $this->emp('Rex');             // reports to Gan Siong Yi (Head, Back End)
        $head = $this->emp('Gan Siong Yi');
        $gm = $this->emp('Leon Ong');
        $ceo = $this->emp('Ah Fa');
        $hr = $this->emp('Ellie');

        $r = $this->req($rex, ['from' => '2026-03-17']);
        $this->assertTrue($head->canDecideLeave($r), 'step 1: the Head of the department');
        $this->assertFalse($gm->canDecideLeave($r), 'the GM only steps in when there is no Head');
        $this->assertFalse($ceo->canDecideLeave($r));
        $this->assertFalse($hr->canDecideLeave($r), 'HR comes second');
        $this->assertFalse($rex->canDecideLeave($r), 'never your own');
        $this->assertFalse($this->emp('Angie')->canDecideLeave($r), 'a Head of another department');

        Leave::approve($r, $head);
        $r = $r->fresh();
        $this->assertTrue($hr->canDecideLeave($r), 'step 2: HR');
        $this->assertFalse($head->canDecideLeave($r));
        $this->assertFalse($gm->canDecideLeave($r));

        // a Head's own leave goes to the GM first
        $h = $this->req($head, ['from' => '2026-03-19']);
        $this->assertTrue($gm->canDecideLeave($h));
        $this->assertFalse($head->canDecideLeave($h));
        $this->assertFalse($hr->canDecideLeave($h));

        // the GM's leave goes to the CEO first, then HR
        $g = $this->req($gm, ['from' => '2026-03-23']);
        $this->assertTrue($ceo->canDecideLeave($g));
        $this->assertFalse($hr->canDecideLeave($g));
        Leave::approve($g, $ceo);
        $this->assertTrue($hr->canDecideLeave($g->fresh()));

        // HR's own leave: step 1 as usual, step 2 is the GM or the CEO, never HR
        $e = $this->req($hr, ['from' => '2026-03-25']);
        $this->assertFalse($hr->canDecideLeave($e));
        Leave::approve($e, $this->emp($hr->department->head?->name ?? 'Leon Ong'));
        $e = $e->fresh();
        $this->assertFalse($hr->canDecideLeave($e));
        $this->assertTrue($gm->canDecideLeave($e) || $ceo->canDecideLeave($e));
    }

    public function test_a_department_without_a_head_goes_to_the_gm_first(): void
    {
        $dept = \App\Models\Department::whereNull('head_employee_id')->whereHas('employees', fn ($q) => $q->where('level', \App\Enums\Level::Junior1->value))->firstOrFail();
        $person = Employee::where('department_id', $dept->id)->where('level', \App\Enums\Level::Junior1->value)->firstOrFail();
        $r = $this->req($person, ['from' => '2026-03-17']);
        $this->assertSame('Pending GM Approval', $r->label());
        $this->assertTrue($this->emp('Leon Ong')->canDecideLeave($r));
        Leave::approve($r, $this->emp('Leon Ong'));
        $this->assertSame('Pending HR Approval', $r->fresh()->label());
    }

    public function test_approve_reject_and_cancel_rules(): void
    {
        $rex = $this->emp('Rex');
        $head = $this->emp('Gan Siong Yi');
        $hr = $this->emp('Ellie');
        $a = $this->req($rex, ['from' => '2026-03-17']);
        $b = $this->req($rex, ['from' => '2026-03-18']);
        $c = $this->req($rex, ['from' => '2026-03-19']);

        Leave::approve($a, $head);                                   // first approval: still pending, now with HR
        $this->assertSame('Pending', $a->fresh()->status);
        $this->assertSame(2, $a->fresh()->stage);
        $this->assertSame($head->id, $a->fresh()->first_by);
        $this->assertSame('Pending HR Approval', $a->fresh()->label());
        Leave::approve($a->fresh(), $hr);                            // second approval
        $this->assertSame('Approved', $a->fresh()->status);
        $this->assertSame($hr->id, $a->fresh()->decided_by);

        $this->refuses(fn () => Leave::reject($b, $head, ''), 'note');
        Leave::reject($b, $head, 'Deadline week');
        $this->assertSame('Rejected', $b->fresh()->status);

        Leave::approve($c, $head);                                   // HR may still reject at the second step
        Leave::reject($c->fresh(), $hr, 'Not enough cover');
        $this->assertSame('Rejected', $c->fresh()->status);

        $d = $this->req($rex, ['from' => '2026-03-24']);
        Leave::cancel($d, $rex);
        $this->assertSame('Cancelled', $d->fresh()->status);

        $this->refuses(fn () => Leave::approve($a->fresh(), $hr), 'status');   // already decided
        $this->refuses(fn () => Leave::cancel($a->fresh(), $rex), 'status');   // only pending can be cancelled
    }

    // ---- medical certificates ----

    private function sick(Employee $e): LeaveRequest
    {
        return $this->req($e, ['type' => 'Sick', 'from' => '2026-03-17', 'reason' => 'Fever', 'mc_panel' => true, 'mc_bears_name' => true], UploadedFile::fake()->create('mc.pdf', 40, 'application/pdf'));
    }

    public function test_hr_verifies_an_mc(): void
    {
        $r = $this->sick($this->emp('Rex'));

        Leave::verifyMc($r, $this->emp('Ellie'));

        $this->assertSame('Verified', $r->fresh()->mc_status);
        $this->assertSame('Sick', $r->fresh()->type);
        $this->refuses(fn () => Leave::verifyMc($r->fresh(), $this->emp('Ellie')), 'mc');   // only once
    }

    public function test_an_mc_that_is_not_acceptable_turns_the_sick_leave_into_unpaid_leave(): void
    {
        $rex = $this->emp('Rex');
        $r = $this->sick($rex);
        $this->assertSame(13.0, Leave::left($rex, 'Sick'));

        Leave::rejectMc($r, $this->emp('Ellie'));

        $r->refresh();
        $this->assertSame('Unpaid', $r->type);
        $this->assertSame('Sick', $r->converted_from);
        $this->assertSame('Not acceptable', $r->mc_status);
        $this->assertSame(14.0, Leave::left($rex, 'Sick'), 'the sick day is given back');
        $this->assertTrue(AuditLog::where('action', 'MC Not Acceptable')->exists());
    }

    // ---- birthday gift ----

    public function test_the_birthday_gift_is_marked_once_and_can_be_undone(): void
    {
        $rex = $this->emp('Rex');
        $hr = $this->emp('Ellie');

        Leave::giveGift($rex, $hr, 'Handed over');
        $this->assertSame(1, BirthdayGift::count());
        $this->refuses(fn () => Leave::giveGift($rex, $hr), 'gift');

        Leave::undoGift($rex, $hr);
        $this->assertSame(0, BirthdayGift::count());
    }

    public function test_the_birthday_reward_is_chosen_from_the_settings_list(): void
    {
        \App\Models\Setting::put('birthday_rewards', "RM 100\nBirthday cake\nGift voucher");
        $this->assertSame(['RM 100', 'Birthday cake', 'Gift voucher'], Leave::rewardChoices());
        $hr = $this->emp('Ellie');
        $rex = $this->emp('Rex');
        $g = Leave::giveGift($rex, $hr, null, 2026, '2026-03-16', 'Birthday cake');
        $this->assertSame('Birthday cake', $g->reward);
        $other = Leave::giveGift($this->emp('Chris'), $hr, null, 2026, '2026-03-16', 'Something not on the list');
        $this->assertSame('RM 100', $other->reward, 'an unknown reward falls back to the default');
    }

    // ---- annual leave policy ----

    private function person(string $level, string $joined, string $status = 'Active'): Employee
    {
        $e = $this->emp('Rex');
        $e->forceFill(['level' => $level, 'joined_on' => $joined, 'status' => $status])->save();

        return $e->fresh();
    }

    public function test_entitlement_follows_level_and_years_of_service(): void
    {
        $this->assertSame(16.0, Leave::entitlement($this->person('Head of Dept', '2025-01-01'), 'Annual', 2026));   // year 2
        $this->assertSame(18.0, Leave::entitlement($this->person('Head of Dept', '2023-01-01'), 'Annual', 2026));   // year 4
        $this->assertSame(20.0, Leave::entitlement($this->person('GM', '2020-01-01'), 'Annual', 2026));
        $this->assertSame(14.0, Leave::entitlement($this->person('Senior 1', '2025-01-01'), 'Annual', 2026));
        $this->assertSame(16.0, Leave::entitlement($this->person('Senior 2', '2023-01-01'), 'Annual', 2026));
        $this->assertSame(18.0, Leave::entitlement($this->person('Senior 2', '2020-01-01'), 'Annual', 2026));
        $this->assertSame(14.0, Leave::entitlement($this->person('Junior 1', '2018-01-01'), 'Annual', 2026));
    }

    public function test_joining_year_is_pro_rated_and_the_15th_rule_applies(): void
    {
        $this->assertSame(7.0, Leave::entitlement($this->person('Junior 1', '2026-07-14'), 'Annual', 2026));   // July counts: 6 of 12 months
        $this->assertSame(6.0, Leave::entitlement($this->person('Junior 1', '2026-07-15'), 'Annual', 2026));   // July does not: 5 of 12, rounded to a half day
        $this->assertSame(14.0, Leave::entitlement($this->person('Junior 1', '2026-01-01'), 'Annual', 2026));
    }

    public function test_october_to_december_joiners_have_two_calendar_years_as_year_one(): void
    {
        $e = $this->person('Head of Dept', '2024-11-03');
        $this->assertSame(1, Leave::serviceYear($e, 2024));
        $this->assertSame(1, Leave::serviceYear($e, 2025));
        $this->assertSame(2, Leave::serviceYear($e, 2026));
        $this->assertSame(1, Leave::serviceYear($this->person('Head of Dept', '2024-09-03'), 2024));
        $this->assertSame(2, Leave::serviceYear($this->person('Head of Dept', '2024-09-03'), 2025));
    }

    public function test_at_most_six_days_carry_over_and_they_expire_after_31_march(): void
    {
        $e = $this->person('Junior 1', '2024-01-01');          // 14 a year, nothing used in 2025 => 6 carried (capped)
        $this->assertSame(6.0, Leave::carried($e, 2026));
        $this->assertSame(20.0, Leave::left($e, 'Annual', 2026, \Carbon\CarbonImmutable::parse('2026-03-20')));
        $this->assertSame(14.0, Leave::left($e, 'Annual', 2026, \Carbon\CarbonImmutable::parse('2026-04-02')));   // carried days are gone
    }

    public function test_annual_leave_waits_for_confirmation(): void
    {
        $e = $this->person('Junior 1', '2026-01-05', 'Probation');
        $this->refuses(fn () => $this->req($e, ['from' => '2026-04-20']), 'type');
        $this->req($e, ['from' => '2026-04-20', 'type' => 'Unpaid']);
    }

    public function test_annual_leave_needs_notice(): void
    {
        config(['hr.leave.enforce_notice' => true]);
        $e = $this->emp('Rex');
        $this->refuses(fn () => $this->req($e, ['from' => '2026-03-18']), 'from');                                  // 2 days ahead, 1 day long
        $this->refuses(fn () => $this->req($e, ['from' => '2026-03-17', 'to' => '2026-03-23']), 'from');            // more than 3 days, only 1 day ahead
        $this->req($e, ['from' => '2026-03-19']);                                                                    // 3 days ahead is fine
        $this->refuses(fn () => $this->req($e, ['from' => '2026-03-19', 'to' => '2026-03-26']), 'from');            // clashes (and is more than 3 days)
        $this->req($e, ['from' => '2026-03-27', 'to' => '2026-03-31'], null);                                        // 11 days ahead
        $this->req($e, ['from' => '2026-03-17', 'type' => 'Other']);                                                 // other leave types are not held to it
    }

    public function test_emergency_annual_leave_needs_a_reason_and_a_document(): void
    {
        config(['hr.leave.enforce_notice' => true]);
        \Illuminate\Support\Facades\Storage::fake('local');
        $e = $this->emp('Rex');
        $doc = \Illuminate\Http\UploadedFile::fake()->create('proof.pdf', 20, 'application/pdf');
        $this->refuses(fn () => $this->req($e, ['from' => '2026-03-17', 'emergency' => true, 'reason' => 'Family matter'], null), 'mc');      // no document
        $this->refuses(fn () => $this->req($e, ['from' => '2026-03-17', 'emergency' => true, 'reason' => 'Trip'], $doc), 'reason');          // reason too short
        $r = $this->req($e, ['from' => '2026-03-17', 'emergency' => true, 'reason' => 'Father in hospital'], $doc);
        $this->assertTrue($r->emergency);
        $this->assertNotNull($r->mc_path);
        $this->assertNull($r->mc_status);
    }

    public function test_hr_can_withdraw_annual_leave_when_the_person_was_absent_without_approval(): void
    {
        $rex = $this->emp('Rex');
        $r = $this->req($rex, ['from' => '2026-03-23']);
        $this->refuses(fn () => Leave::withdrawAnnual($r, $rex, 'Absent without approval'), 'status');                    // only HR
        $hr = $this->emp('Ellie');
        $this->refuses(fn () => Leave::withdrawAnnual($r, $hr, 'no'), 'reason');
        Leave::withdrawAnnual($r, $hr, 'Absent without approval on 12 Mar');
        $this->assertSame('Unpaid', $r->fresh()->type);
        $this->assertSame('Annual', $r->fresh()->converted_from);
        $this->assertDatabaseHas('audit_logs', ['action' => 'Annual Leave Withdrawn']);
    }

    public function test_approvers_can_see_who_else_in_the_department_is_away(): void
    {
        $rex = $this->emp('Rex');
        $mate = Employee::where('department_id', $rex->department_id)->where('id', '!=', $rex->id)->firstOrFail();
        $a = $this->req($rex, ['from' => '2026-03-24']);
        $b = $this->req($mate, ['from' => '2026-03-24']);
        $this->assertSame([$mate->id], Leave::overlaps($a)->pluck('employee_id')->all());
        $this->assertSame([$rex->id], Leave::overlaps($b)->pluck('employee_id')->all());
    }

    public function test_the_balance_on_exit_is_pro_rated_to_the_last_day(): void
    {
        $e = $this->person('Junior 1', '2024-01-01');
        $e->forceFill(['last_working_day' => '2026-06-30'])->save();
        // 14 a year, about half the year by 30 June; the 6 carried days were lost after 31 March
        $this->assertEqualsWithDelta(7.0, Leave::exitBalance($e->fresh()), 1.0);
    }
}
