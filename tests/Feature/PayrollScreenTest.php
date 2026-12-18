<?php

namespace Tests\Feature;

use App\Livewire\Payroll\Index;
use App\Livewire\Payroll\Show;
use App\Models\Employee;
use App\Models\EmployeeDetail;
use App\Models\PayLine;
use App\Models\PayRun;
use App\Support\WorkCalendar;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** Fixed "today": Tuesday 31 March 2026. */
class PayrollScreenTest extends TestCase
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

    public function test_staff_cannot_open_payroll_but_see_their_own_payslips_when_paid(): void
    {
        $this->signInAs('Rex');
        $this->get('/payroll')->assertOk()->assertSee('My Payslips')->assertDontSee('New Pay Run')->assertDontSee('Statutory Settings');   // staff only get their own payslips tab
        $this->get('/payroll?tab=rates')->assertOk()->assertDontSee('Statutory Settings');
        $this->get('/payslips')->assertOk()->assertSee('No payslips yet');

        $hr = Employee::where('name', 'Ellie')->first();
        $run = \App\Support\Payroll::prepare($hr, '2026-03');
        $line = $run->lines()->where('employee_id', Employee::where('name', 'Rex')->first()->id)->first();
        $this->get(route('payslip', $line))->assertForbidden();                    // not paid yet
        $run->update(['status' => 'Paid']);
        $this->get('/payslips')->assertSee('Paid On');
        $res = $this->get(route('payslip', $line))->assertOk();
        $this->assertStringStartsWith('%PDF', $res->getContent());
        $other = PayLine::where('employee_id', Employee::where('name', 'Wilson Chia')->first()->id)->first();
        $this->get(route('payslip', $other))->assertForbidden();                   // never someone else's
    }

    public function test_hr_prepares_the_run_and_the_gm_approves_it(): void
    {
        $this->signInAs('Ellie');
        $this->get('/payroll')->assertOk()->assertSee('New Pay Run');
        Livewire::test(Index::class)->call('openPrepare')->set('month', '2026-03')->call('prepare')->assertRedirect(route('payroll.show', '2026-03'));
        $run = PayRun::first();
        $this->get(route('payroll.show', '2026-03'))->assertOk()->assertSee('PR-2603');
        $c = Livewire::test(Show::class, ['run' => $run]);
        $line = $run->lines()->where('employee_id', Employee::where('name', 'Rex')->first()->id)->first();
        $c->call('openEdit', $line->id)->set('eAllowance', '100')->set('eOtherDesc', 'Advance')->set('eOther', '10')->set('eNote', 'Allowance')->call('saveEdit')->assertHasNoErrors();
        $this->assertSame('Advance', $line->fresh()->other_desc);
        $this->assertDatabaseHas('pay_run_events', ['pay_run_id' => $run->id, 'text' => 'Pay run created']);
        $c->call('ask', 'submit')->call('submit');
        $this->assertSame('Pending Approval', $run->fresh()->status);

        $this->signInAs('Leon Ong');                                                // the GM
        $g = Livewire::test(Show::class, ['run' => $run]);
        $this->assertSame($run->lines()->count() - 1, $g->viewData('lines')->count());   // the CEO's line is hidden
        $g->call('openBack')->call('saveBack')->assertHasErrors('backNote')->set('backNote', 'Please recheck')->call('saveBack');
        $this->assertSame('Draft', $run->fresh()->status);

        $this->signInAs('Ellie');
        Livewire::test(Show::class, ['run' => $run->fresh()])->call('submit');
        $this->signInAs('Ah Fa');
        Livewire::test(Show::class, ['run' => $run->fresh()])->call('approve');
        $this->assertSame('Approved', $run->fresh()->status);

        $this->signInAs('Ellie');
        Livewire::test(Show::class, ['run' => $run->fresh()])->call('openPaid')->call('savePaid');
        $this->assertSame('Approved', $run->fresh()->status);                       // blocked: bank details missing
        foreach (Employee::all() as $e) {
            EmployeeDetail::updateOrCreate(['employee_id' => $e->id], ['bank' => 'Maybank', 'bank_account' => '123456789012', 'epf_no' => '1234', 'tax_no' => 'SG1']);
        }
        Livewire::test(Show::class, ['run' => $run->fresh()])->call('openPaid')->call('savePaid');
        $this->assertSame('Paid', $run->fresh()->status);
        $this->get(route('payroll.bank', $run))->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->get(route('payroll.statutory', $run))->assertOk();

        $this->signInAs('Leon Ong');
        $this->get(route('payroll.bank', $run))->assertForbidden();                 // exports are HR only
    }

    public function test_rates_tab_is_view_only_for_the_gm(): void
    {
        $this->signInAs('Leon Ong');
        $this->get('/payroll?tab=rates')->assertOk()->assertSee('Demo rates');
        Livewire::test(Index::class)->call('saveRates')->assertForbidden();
    }
}
