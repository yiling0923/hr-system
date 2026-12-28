<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\PublicHoliday;
use App\Support\Attendance;
use App\Support\EarlyCheckout;
use App\Support\WorkCalendar;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Fixed "today": Wednesday 18 March 2026. Friday 20 March is a public holiday. */
class AttendanceRulesTest extends TestCase
{
    use RefreshDatabase;

    private Employee $rex;

    private Employee $hr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->at('2026-03-18 08:50:00');
        $this->seed(DemoCompanySeeder::class);
        PublicHoliday::create(['date' => '2026-03-20', 'name' => 'Test Holiday']);
        WorkCalendar::forget();
        $this->rex = Employee::where('name', 'Rex')->first();
        $this->hr = Employee::where('name', 'Ellie')->first();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        WorkCalendar::forget();
        parent::tearDown();
    }

    private function at(string $when): void
    {
        Carbon::setTestNow($when);
        CarbonImmutable::setTestNow($when);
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

    // ---- the arithmetic ----

    public function test_arrive_at_8_and_leave_at_4_arrive_at_10_and_leave_at_6(): void
    {
        $this->assertSame('16:00', Attendance::leaveAt('08:00', 480));
        $this->assertSame('18:00', Attendance::leaveAt('10:00', 480));
        $this->assertSame('16:00', Attendance::leaveAt('07:15', 480), 'arriving before 08:00 counts from 08:00');
        $this->assertSame('12:50', Attendance::leaveAt('08:50', 240), 'a half day needs 4 hours');
    }

    public function test_hours_worked_start_from_8_even_if_you_arrive_earlier(): void
    {
        $r = new AttendanceRecord(['employee_id' => $this->rex->id, 'work_date' => '2026-03-18', 'check_in' => '07:30', 'check_out' => '16:00']);
        $this->assertSame(480, Attendance::worked($r));
        $this->assertNull(Attendance::worked(new AttendanceRecord(['check_in' => '08:00'])));
    }

    public function test_a_day_is_full_at_8_hours_and_short_below_that(): void
    {
        $full = AttendanceRecord::create(['employee_id' => $this->rex->id, 'work_date' => '2026-03-16', 'check_in' => '08:50', 'check_out' => '16:50']);
        $short = AttendanceRecord::create(['employee_id' => $this->rex->id, 'work_date' => '2026-03-17', 'check_in' => '08:50', 'check_out' => '15:20']);

        $this->assertSame(0, Attendance::short($this->rex, $full->fresh()));
        $this->assertSame(90, Attendance::short($this->rex, $short->fresh()));
        $this->assertSame('1h 30m', Attendance::hm(90));
    }

    public function test_a_half_day_leave_needs_4_hours_and_two_half_days_are_a_full_day_off(): void
    {
        $mk = fn ($half) => LeaveRequest::create(['code' => 'LV-'.uniqid(), 'employee_id' => $this->rex->id, 'type' => 'Annual', 'from_on' => '2026-03-18', 'to_on' => '2026-03-18', 'days' => 0.5, 'half' => $half, 'status' => 'Approved']);
        $mk('AM');

        $this->assertSame(240, Attendance::requiredMinutes($this->rex, '2026-03-18'));
        $this->assertSame('half', Attendance::leaveOn($this->rex, '2026-03-18'));
        $this->assertFalse(Attendance::short($this->rex, new AttendanceRecord(['work_date' => '2026-03-18', 'check_in' => '12:00', 'check_out' => '16:00'])) > 0);

        $mk('PM');
        $this->assertSame('full', Attendance::leaveOn($this->rex, '2026-03-18'));
    }

    // ---- checking in ----

    public function test_check_in_records_the_time_and_marks_late_after_10(): void
    {
        $r = Attendance::checkIn($this->rex);
        $this->assertSame('08:50', $r->check_in);
        $this->assertFalse($r->late);

        $chris = Employee::where('name', 'Chris')->first();
        $this->at('2026-03-18 10:01:00');
        $this->assertTrue(Attendance::checkIn($chris)->late);
        $this->assertSame('Late', Attendance::status($chris, '2026-03-18'));

        $gary = Employee::where('name', 'Gary')->first();
        $this->at('2026-03-18 10:00:00');
        $this->assertFalse(Attendance::checkIn($gary)->late, '10:00 is still on time');
    }

    public function test_one_check_in_a_day_and_not_on_a_weekend_holiday_or_leave_day(): void
    {
        Attendance::checkIn($this->rex);
        $this->refuses(fn () => Attendance::checkIn($this->rex), 'attendance');

        $this->at('2026-03-20 09:00:00');   // the holiday
        $this->refuses(fn () => Attendance::checkIn($this->rex), 'attendance');
        $this->at('2026-03-21 09:00:00');   // Saturday
        $this->refuses(fn () => Attendance::checkIn($this->rex), 'attendance');

        $chris = Employee::where('name', 'Chris')->first();
        $this->at('2026-03-18 09:00:00');
        LeaveRequest::create(['code' => 'LV-900', 'employee_id' => $chris->id, 'type' => 'Annual', 'from_on' => '2026-03-18', 'to_on' => '2026-03-18', 'days' => 1, 'status' => 'Approved']);
        $this->refuses(fn () => Attendance::checkIn($chris), 'attendance');
        $this->assertFalse(Attendance::mayCheckIn($chris));
    }

    public function test_pending_leave_does_not_stop_a_check_in(): void
    {
        $chris = Employee::where('name', 'Chris')->first();
        LeaveRequest::create(['code' => 'LV-901', 'employee_id' => $chris->id, 'type' => 'Annual', 'from_on' => '2026-03-18', 'to_on' => '2026-03-18', 'days' => 1, 'status' => 'Pending']);

        $this->assertTrue(Attendance::mayCheckIn($chris));
    }

    // ---- checking out ----

    public function test_checking_out_early_needs_a_confirmation_and_then_flags_the_short_day(): void
    {
        Attendance::checkIn($this->rex);            // 08:50, can leave from 16:50
        $this->at('2026-03-18 15:30:00');

        try {
            Attendance::checkOut($this->rex);
            $this->fail('should ask first');
        } catch (EarlyCheckout $e) {
            $this->assertSame('16:50', $e->from);
        }
        $this->assertNull(AttendanceRecord::first()->check_out);

        $r = Attendance::checkOut($this->rex, true);
        $this->assertSame('15:30', $r->check_out);
        $this->assertSame(80, Attendance::short($this->rex, $r));
        $this->assertTrue(AuditLog::where('action', 'Checked Out')->where('detail', 'like', '%short by 1h 20m%')->exists());
    }

    public function test_checking_out_after_the_required_time_needs_no_confirmation(): void
    {
        Attendance::checkIn($this->rex);
        $this->at('2026-03-18 17:05:00');

        $r = Attendance::checkOut($this->rex);

        $this->assertSame(0, Attendance::short($this->rex, $r));
    }

    public function test_check_out_needs_a_check_in_and_works_only_once(): void
    {
        $this->refuses(fn () => Attendance::checkOut($this->rex, true), 'attendance');
        Attendance::checkIn($this->rex);
        $this->at('2026-03-18 17:30:00');
        Attendance::checkOut($this->rex);
        $this->refuses(fn () => Attendance::checkOut($this->rex), 'attendance');
    }

    // ---- statuses ----

    public function test_day_statuses(): void
    {
        $this->assertSame('Not checked in', Attendance::status($this->rex, '2026-03-18'));
        $this->assertSame('Absent', Attendance::status($this->rex, '2026-03-17'));
        $this->assertSame('Weekend', Attendance::status($this->rex, '2026-03-14'));
        $this->assertSame('Holiday', Attendance::status($this->rex, '2026-03-20'));
        $this->assertSame('—', Attendance::status($this->rex, '2026-03-19'));
        LeaveRequest::create(['code' => 'LV-902', 'employee_id' => $this->rex->id, 'type' => 'Annual', 'from_on' => '2026-03-17', 'to_on' => '2026-03-17', 'days' => 1, 'status' => 'Approved']);
        $this->assertSame('On leave', Attendance::status($this->rex, '2026-03-17'));
    }

    // ---- HR corrections and decisions ----

    public function test_only_hr_corrects_attendance_and_a_reason_is_required(): void
    {
        $this->refuses(fn () => Attendance::correct($this->rex, '2026-03-17', '08:45', '17:00', 'Forgot', $this->rex), 'correct');
        $this->refuses(fn () => Attendance::correct($this->rex, '2026-03-17', '08:45', '17:00', '', $this->hr), 'reason');
        $this->refuses(fn () => Attendance::correct($this->rex, '2026-03-17', '8:45am', '17:00', 'Forgot', $this->hr), 'in');
        $this->refuses(fn () => Attendance::correct($this->rex, '2026-03-17', '09:00', '08:00', 'Forgot', $this->hr), 'out');
        $this->refuses(fn () => Attendance::correct($this->rex, '2026-03-19', '09:00', null, 'Forgot', $this->hr), 'correct');   // future

        $r = Attendance::correct($this->rex, '2026-03-17', '08:45', '17:00', 'Forgot to clock in', $this->hr);
        $this->assertSame('08:45', $r->check_in);
        $this->assertSame($this->hr->id, $r->corrected_by);
        $this->assertTrue(AuditLog::where('action', 'Attendance Corrected')->where('detail', 'like', '%Forgot to clock in%')->exists());
    }

    public function test_correcting_a_day_resets_an_earlier_decision(): void
    {
        $r = AttendanceRecord::create(['employee_id' => $this->rex->id, 'work_date' => '2026-03-17', 'check_in' => '08:50', 'check_out' => '15:00']);
        Attendance::decide($r->fresh(), 'accepted', null, $this->hr);

        $r = Attendance::correct($this->rex, '2026-03-17', '08:50', '14:00', 'Wrong time', $this->hr);

        $this->assertSame('open', $r->decision);
    }

    public function test_hr_decides_a_short_day(): void
    {
        $r = AttendanceRecord::create(['employee_id' => $this->rex->id, 'work_date' => '2026-03-17', 'check_in' => '08:50', 'check_out' => '15:20']);   // 90 minutes short

        $this->refuses(fn () => Attendance::decide($r->fresh(), 'deducted', '', $this->hr), 'reason');
        $this->refuses(fn () => Attendance::decide($r->fresh(), 'deducted', 'Left early', $this->rex), 'decision');
        $this->refuses(fn () => Attendance::decide($r->fresh(), 'maybe', null, $this->hr), 'decision');

        Attendance::decide($r->fresh(), 'deducted', 'Left early, no notice', $this->hr);
        $this->assertSame('deducted', $r->fresh()->decision);
        $this->assertSame(90, $r->fresh()->deduct_minutes);

        Attendance::decide($r->fresh(), 'accepted', null, $this->hr);
        $this->assertNull($r->fresh()->deduct_minutes);
        $this->assertTrue(AuditLog::where('action', 'Short Day Decided')->count() === 2);
    }

    public function test_a_full_day_cannot_be_decided(): void
    {
        $r = AttendanceRecord::create(['employee_id' => $this->rex->id, 'work_date' => '2026-03-17', 'check_in' => '08:00', 'check_out' => '16:30']);

        $this->refuses(fn () => Attendance::decide($r->fresh(), 'accepted', null, $this->hr), 'decision');
    }

    // ---- the month ----

    public function test_the_month_report_counts_the_days(): void
    {
        $rec = fn ($d, $in, $out) => AttendanceRecord::create(['employee_id' => $this->rex->id, 'work_date' => $d, 'check_in' => $in, 'check_out' => $out, 'late' => Attendance::minutes($in) > 600]);
        $rec('2026-03-02', '08:30', '16:30');        // full
        $rec('2026-03-03', '10:20', '18:20');        // late, full
        $rec('2026-03-04', '08:50', '15:20')->update(['decision' => 'deducted', 'deduct_minutes' => 90]);   // short
        LeaveRequest::create(['code' => 'LV-903', 'employee_id' => $this->rex->id, 'type' => 'Annual', 'from_on' => '2026-03-05', 'to_on' => '2026-03-05', 'days' => 1, 'status' => 'Approved']);

        $m = Attendance::month($this->rex, CarbonImmutable::parse('2026-03-01'));
        $t = $m['totals'];

        $this->assertSame(13, $t['working']);     // 1-18 March: 13 working days
        $this->assertSame(3, $t['present']);
        $this->assertSame(1, $t['late']);
        $this->assertSame(1, $t['short']);
        $this->assertSame(1, $t['leave']);
        $this->assertSame(8, $t['absent']);       // 13 working days - 3 present - 1 leave; today (18th) is "not checked in", not absent
        $this->assertSame(90, $t['deducted']);
        $this->assertSame(480 + 480 + 390, $t['minutes']);
    }

    public function test_check_in_saves_the_location_and_can_require_it(): void
    {
        config(['hr.attendance.require_location' => true]);
        $this->refuses(fn () => Attendance::checkIn($this->rex), 'attendance');                         // no location, refused
        $this->refuses(fn () => Attendance::checkIn($this->rex, null, ['lat' => 'x', 'lng' => 1]), 'attendance');
        $this->refuses(fn () => Attendance::checkIn($this->rex, null, ['lat' => 95, 'lng' => 101.7]), 'attendance');   // not on Earth
        $r = Attendance::checkIn($this->rex, null, ['lat' => 3.139003, 'lng' => 101.686855, 'acc' => 18]);
        $this->assertSame(3.139003, (float) $r->in_lat);
        $this->assertSame(101.686855, (float) $r->in_lng);
        $this->assertSame(18, $r->in_acc);
        $this->assertDatabaseHas('audit_logs', ['action' => 'Checked In']);
    }

    public function test_location_can_be_optional(): void
    {
        config(['hr.attendance.require_location' => false]);
        $r = Attendance::checkIn($this->rex);
        $this->assertNull($r->in_lat);
    }
}
