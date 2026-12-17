<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeDetail;
use App\Models\LeaveRequest;
use App\Models\PayRun;
use App\Models\PublicHoliday;
use App\Support\Payroll;
use App\Support\Payslip;
use App\Support\WorkCalendar;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Fixed "today": Tuesday 31 March 2026, so March is a full month. */
class PayrollRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-03-31 18:00:00');
        CarbonImmutable::setTestNow('2026-03-31 18:00:00');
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

    private function refuses(callable $fn, string $field): void
    {
        try {
            $fn();
            $this->fail("expected a refusal on {$field}");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }

    public function test_statutory_for_a_normal_employee(): void
    {
        // RM4,000: EPF 11% / 13%, SOCSO 0.5% / 1.75%, EIS 0.2% / 0.2%
        $s = Payroll::statutory(400000, 35, false);
        $this->assertSame(44000, $s['epf_ee']);
        $this->assertSame(52000, $s['epf_er']);
        $this->assertSame(2000, $s['socso_ee']);
        $this->assertSame(7000, $s['socso_er']);
        $this->assertSame(800, $s['eis_ee']);
        // above RM5,000 the employer EPF is 12%; EPF rounds up to the next ringgit
        $this->assertSame(66000, Payroll::statutory(550000, 35, false)['epf_er']);
        $this->assertSame(11100, Payroll::statutory(100001, 35, false)['epf_ee']);
        // SOCSO and EIS stop at the wage ceiling
        $this->assertSame(Payroll::statutory(600000, 35, false)['socso_ee'], Payroll::statutory(900000, 35, false)['socso_ee']);
    }

    public function test_age_sixty_and_interns(): void
    {
        $old = Payroll::statutory(400000, 61, false);
        $this->assertSame(0, $old['epf_ee']);
        $this->assertSame(16000, $old['epf_er']);
        $this->assertSame(0, $old['socso_ee']);
        $this->assertSame(5000, $old['socso_er']);
        $this->assertSame(0, $old['eis_ee']);
        // interns pay EPF and SOCSO; EIS can be switched off
        $this->assertSame(800, Payroll::statutory(400000, 22, true)['eis_ee']);
        \App\Models\Setting::put('intern_eis', 0);
        $i = Payroll::statutory(400000, 22, true);
        $this->assertSame(0, $i['eis_ee']);
        $this->assertSame(44000, $i['epf_ee']);
    }

    public function test_pcb_estimate_is_zero_for_low_pay_and_grows(): void
    {
        $this->assertSame(0, Payroll::pcbEstimate(300000, 33000));
        $mid = Payroll::pcbEstimate(800000, 88000);
        $high = Payroll::pcbEstimate(1500000, 165000);
        $this->assertGreaterThan(0, $mid);
        $this->assertGreaterThan($mid, $high);
    }

    public function test_a_run_is_built_with_pro_rating_unpaid_leave_and_deductions(): void
    {
        $hr = $this->emp('Ellie');
        $rex = $this->emp('Rex');
        $rex->update(['salary_sen' => 260000]);                       // RM2,600: one day = RM100
        LeaveRequest::create(['code' => 'LV-901', 'employee_id' => $rex->id, 'type' => 'Unpaid', 'from_on' => '2026-03-10', 'to_on' => '2026-03-11', 'days' => 2, 'status' => 'Approved']);
        \App\Models\AttendanceRecord::create(['employee_id' => $rex->id, 'work_date' => '2026-03-12', 'check_in' => '09:00', 'check_out' => '13:00', 'late' => false, 'decision' => 'deducted', 'deduct_minutes' => 240]);
        $joiner = $this->emp('Wilson Chia');
        $joiner->update(['joined_on' => '2026-03-16', 'salary_sen' => 310000]);   // 16 of 31 days
        $leaver = $this->emp('Jasper');
        $leaver->update(['last_working_day' => '2026-03-15', 'salary_sen' => 310000]);

        $run = Payroll::prepare($hr, '2026-03');
        $l = $run->lines()->where('employee_id', $rex->id)->first();
        $this->assertSame(260000, $l->basic_sen);
        $this->assertSame(2.0, $l->unpaid_days);
        $this->assertSame(20000, $l->unpaid_sen);
        $this->assertSame(5000, $l->short_sen);                        // 4 of 8 hours = half a day
        $this->assertSame(260000 - 20000 - 5000 - $l->absent_sen, $l->gross_sen);
        $this->assertSame($l->gross_sen - $l->epf_ee_sen - $l->socso_ee_sen - $l->eis_ee_sen - $l->pcb_sen, $l->net_sen);

        $j = $run->lines()->where('employee_id', $joiner->id)->first();
        $this->assertSame(16, $j->paid_days);
        $this->assertSame((int) round(310000 * 16 / 31), $j->basic_sen);
        $m = $run->lines()->where('employee_id', $leaver->id)->first();
        $this->assertSame(15, $m->paid_days);

        $this->refuses(fn () => Payroll::prepare($hr, '2026-03'), 'month');
        $this->refuses(fn () => Payroll::prepare($hr, '2026-05'), 'month');
        $this->refuses(fn () => Payroll::prepare($rex, '2026-02'), 'run');
    }

    public function test_adjustments_pcb_override_and_the_approval_flow(): void
    {
        $hr = $this->emp('Ellie');
        $run = Payroll::prepare($hr, '2026-03');
        $line = $run->lines()->where('employee_id', $this->emp('Rex')->id)->first();
        $before = $line->gross_sen;
        $this->refuses(fn () => Payroll::adjust($hr, $line, '200', '', '', '', ''), 'note');
        $this->refuses(fn () => Payroll::adjust($hr, $line, 'abc', '', '', '', 'x'), 'allowance');
        Payroll::adjust($hr, $line, '200', '', '50', '12.34', 'Transport allowance');
        $line->refresh();
        $this->assertSame($before + 20000, $line->gross_sen);
        $this->assertSame(1234, $line->pcb_sen);
        $this->assertTrue($line->pcb_overridden);
        $this->assertSame($line->gross_sen - $line->epf_ee_sen - $line->socso_ee_sen - $line->eis_ee_sen - 1234 - 5000, $line->net_sen);

        $this->refuses(fn () => Payroll::approve($this->emp('Leon Ong'), $run), 'run');   // not submitted yet
        Payroll::submit($hr, $run);
        $run->refresh();
        $this->assertSame('Pending Approval', $run->status);
        $this->refuses(fn () => Payroll::adjust($hr, $line, '1', '', '', '', 'x'), 'run');  // locked while waiting
        $this->refuses(fn () => Payroll::approve($hr, $run), 'run');                          // HR cannot approve
        $this->refuses(fn () => Payroll::sendBack($this->emp('Leon Ong'), $run, ''), 'note');
        Payroll::sendBack($this->emp('Leon Ong'), $run, 'Check Rex');
        $this->assertSame('Draft', $run->fresh()->status);
        Payroll::submit($hr, $run->fresh());
        Payroll::approve($this->emp('Ah Fa'), $run->fresh());
        $this->assertSame('Approved', $run->fresh()->status);
    }

    public function test_mark_as_paid_is_blocked_without_bank_details(): void
    {
        $hr = $this->emp('Ellie');
        $run = Payroll::prepare($hr, '2026-03');
        Payroll::submit($hr, $run);
        Payroll::approve($this->emp('Leon Ong'), $run->fresh());
        $run->refresh();
        $this->assertTrue(Payroll::withoutBank($run)->isNotEmpty());
        $this->refuses(fn () => Payroll::markPaid($hr, $run, ''), 'run');

        foreach (Employee::all() as $e) {
            EmployeeDetail::updateOrCreate(['employee_id' => $e->id], ['bank' => 'Maybank', 'bank_account' => '1234567890', 'epf_no' => '12345678', 'tax_no' => 'SG1234567890']);
        }
        $run->refresh();
        $this->assertSame([], Payslip::bankFile($run)['left_out']);
        Payroll::markPaid($hr, $run->load('lines'), 'Batch 1');
        $this->assertSame('Paid', $run->fresh()->status);
        $this->refuses(fn () => Payroll::refresh($hr, $run->fresh()), 'run');                // locked
    }

    public function test_visibility_and_payslips(): void
    {
        $hr = $this->emp('Ellie');
        $run = Payroll::prepare($hr, '2026-03');
        $ceoLine = $run->lines()->where('employee_id', $this->emp('Ah Fa')->id)->first();
        $rexLine = $run->lines()->where('employee_id', $this->emp('Rex')->id)->first();
        $this->assertFalse(Payroll::canSeeLine($this->emp('Leon Ong'), $ceoLine));          // GM never sees the CEO's pay
        $this->assertTrue(Payroll::canSeeLine($hr, $ceoLine));
        $this->assertTrue(Payroll::canSeeLine($this->emp('Leon Ong'), $rexLine));
        $this->assertFalse(Payroll::canSeeLine($this->emp('Rex'), $rexLine));                // staff use My Payslips
        $this->assertFalse(Payroll::canSeePayslip($this->emp('Rex'), $rexLine));              // not paid yet

        $run->update(['status' => 'Paid']);
        $rexLine->refresh();
        $this->assertTrue(Payroll::canSeePayslip($this->emp('Rex'), $rexLine));
        $this->assertFalse(Payroll::canSeePayslip($this->emp('Wilson Chia'), $rexLine));
        $pdf = Payslip::pdf($rexLine);
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('%%EOF', $pdf);
        $this->assertStringContainsString(Payslip::words($rexLine->net_sen), str_replace(['\\(', '\\)'], ['(', ')'], $pdf));
    }

    public function test_net_pay_in_words(): void
    {
        $this->assertSame('One Thousand Two Hundred Thirty-Four Ringgit And Fifty Sen Only', Payslip::words(123450));
        $this->assertSame('Zero Ringgit And Five Sen Only', Payslip::words(5));
        $this->assertSame('Two Million Ringgit Only', Payslip::words(200000000));
    }

    public function test_only_hr_changes_rates_and_it_is_audited(): void
    {
        $in = collect(Payroll::RATE_KEYS)->mapWithKeys(fn ($k) => [$k => str_ends_with($k, '_bp') ? (string) (\App\Models\Setting::int($k) / 100) : (str_ends_with($k, '_sen') ? (string) (\App\Models\Setting::int($k) / 100) : (string) \App\Models\Setting::int($k))])->all();
        $in['epf_ee_bp'] = '10';
        $this->refuses(fn () => Payroll::saveRates($this->emp('Leon Ong'), $in), 'run');
        $bad = $in;
        $bad['epf_ee_bp'] = 'abc';
        $this->refuses(fn () => Payroll::saveRates($this->emp('Ellie'), $bad), 'epf_ee_bp');
        Payroll::saveRates($this->emp('Ellie'), $in);
        $this->assertSame(1000, \App\Models\Setting::int('epf_ee_bp'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'Payroll Rates Changed']);
    }
}
