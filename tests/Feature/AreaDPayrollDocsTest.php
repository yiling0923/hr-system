<?php

namespace Tests\Feature;

use App\Livewire\AuditHistory;
use App\Livewire\Documents\Index as DocsIndex;
use App\Livewire\Payroll\Index;
use App\Livewire\Payroll\Show;
use App\Models\Employee;
use App\Models\PayLine;
use App\Models\Setting;
use App\Support\Audit;
use App\Support\Payroll;
use App\Support\Payslip;
use App\Support\WorkCalendar;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoCompanySeeder;
use Database\Seeders\TemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class AreaDPayrollDocsTest extends TestCase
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

    public function test_hrd_levy_and_intern_toggles_and_the_divisor(): void
    {
        $this->assertSame(0, Payroll::statutory(400000, 35, false)['hrd_er']);
        Setting::put('hrd_bp', 100);
        $this->assertSame(4000, Payroll::statutory(400000, 35, false)['hrd_er']);
        Setting::put('intern_epf', 0);
        Setting::put('intern_socso', 0);
        $i = Payroll::statutory(400000, 22, true);
        $this->assertSame([0, 0, 0, 0], [$i['epf_ee'], $i['epf_er'], $i['socso_ee'], $i['socso_er']]);
        $this->assertGreaterThan(0, Payroll::statutory(400000, 35, false)['epf_ee']);
        Setting::put('day_divisor', 30);
        $this->assertSame(30, Payroll::divisor());
    }

    public function test_tax_estimate_uses_spouse_and_child_reliefs_and_rounds_to_5_sen(): void
    {
        $single = Payroll::pcbEstimate(1000000, 110000, false, 0, 6000);
        $family = Payroll::pcbEstimate(1000000, 110000, true, 2, 6000);
        $this->assertGreaterThan($family, $single);
        $this->assertSame(0, $single % 5);
    }

    public function test_hr_gm_can_open_a_payslip_before_release_but_staff_cannot(): void
    {
        $hr = Employee::where('name', 'Ellie')->first();
        $run = Payroll::prepare($hr, '2026-03');
        $line = $run->lines()->where('employee_id', Employee::where('name', 'Rex')->first()->id)->first();
        $this->signInAs('Ellie');
        Livewire::test(Show::class, ['run' => $run])->call('viewSlip', $line->id)->assertSee('not released')->assertSee('PS-202603-'.$line->employee->code)->assertSee('Private &amp; Confidential', false);
        $this->get(route('payslip', $line))->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'Payslip Viewed']);
        $this->signInAs('Rex');
        $this->get(route('payslip', $line))->assertForbidden();
        $this->get('/payroll/2026-03')->assertForbidden();
    }

    public function test_payslip_pdf_has_the_mockup_blocks(): void
    {
        $run = Payroll::prepare(Employee::where('name', 'Ellie')->first(), '2026-03');
        $line = PayLine::where('pay_run_id', $run->id)->first();
        $d = Payslip::data($line);
        $this->assertCount(12, $d['info']);
        $this->assertStringStartsWith('Ringgit Malaysia', Payslip::words($line->net_sen));
        $pdf = Payslip::pdf($line);
        $this->assertStringContainsString('Private & Confidential', str_replace('\\&', '&', $pdf));
        $this->assertStringContainsString('Generated', $pdf);
    }

    public function test_exports_only_when_approved_and_history_is_kept(): void
    {
        $hr = Employee::where('name', 'Ellie')->first();
        $run = Payroll::prepare($hr, '2026-03');
        $this->signInAs('Ellie');
        $this->get(route('payroll.statutory', $run))->assertForbidden();             // still a draft
        Payroll::submit($hr, $run);
        Payroll::approve(Employee::where('name', 'Leon Ong')->first(), $run->fresh());
        $csv = $this->get(route('payroll.statutory', $run))->assertOk()->getContent();
        $this->assertStringContainsString('HRD levy', $csv);
        $this->assertStringContainsString('EPF no.', $csv);
        $this->assertSame(['Pay run created', 'Submitted for approval', 'Approved'], $run->events()->reorder('id')->pluck('text')->all());
        Livewire::test(Show::class, ['run' => $run->fresh()])->call('bank')->assertSet('bankWarnOpen', true)->call('bank', true)->assertSet('bankWarnOpen', false);
        Livewire::test(Show::class, ['run' => $run->fresh()])->call('openPaid')->assertSet('cannotPayOpen', true);
    }

    public function test_settings_edit_saves_and_is_audited(): void
    {
        $this->signInAs('Ellie');
        $c = Livewire::test(Index::class)->call('setTab', 'rates')->call('openEdit')->assertSet('editOpen', true)->set('rates.hrd_bp', '1')->set('rates.day_divisor', '30')->set('effective', '2026-04-01')->call('saveRates')->assertHasNoErrors()->assertSet('editOpen', false);
        $this->assertSame(100, Setting::int('hrd_bp'));
        $this->assertSame(30, Setting::int('day_divisor'));
        $this->assertSame('2026-04-01', Setting::get('rates_effective'));
        $c->call('openEdit')->set('rates.day_divisor', '0')->call('saveRates')->assertHasErrors('rates.day_divisor');
    }

    public function test_documents_filters_policies_and_header_upload(): void
    {
        $this->seed(TemplateSeeder::class);
        $this->signInAs('Ellie');
        Livewire::test(DocsIndex::class)->assertSee('Any Expiry')->assertSee('Upload Document')
            ->call('setTab', 'policies')->assertSee('Employee handbook')->assertSee('POL-004')
            ->call('setTab', 'templates')->assertSee('TPL-001')->assertSee('Add Template');
        $this->signInAs('Rex');
        Livewire::test(DocsIndex::class)->assertDontSee('Upload Document');
    }

    public function test_audit_badges_are_coloured_and_capped(): void
    {
        $this->signInAs('Ellie');
        for ($i = 0; $i < 160; $i++) {
            Audit::record($i % 2 ? 'Leave Rejected' : 'Leave Approved', 'X'.$i);
        }
        Audit::failure('System Error', 'x', 'boom');   // a failed line is red, a successful one is green (result) and blue (action)
        Livewire::test(AuditHistory::class)->assertSee('b-red', false)->assertSee('b-green', false)->assertSee('b-blue', false)->assertSee('Showing the newest 150');
    }
}
