<?php

namespace Tests\Feature;

use App\Models\Claim;
use App\Models\Employee;
use App\Models\PanelVisit;
use App\Models\Setting;
use App\Support\Benefits;
use App\Support\Claims;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Fixed "today": Wednesday 18 March 2026. */
class ClaimsRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-03-18 10:00:00');
        CarbonImmutable::setTestNow('2026-03-18 10:00:00');
        Storage::fake('local');
        $this->seed(DemoCompanySeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function emp(string $n): Employee
    {
        return Employee::where('name', $n)->firstOrFail();
    }

    private function file(): UploadedFile
    {
        return UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf');
    }

    private function submit(string $who, array $o = []): Claim
    {
        return Claims::submit($this->emp($who), $o + ['type' => 'Travel & Transport', 'amount' => '45.50', 'date' => '2026-03-10', 'description' => 'Taxi to client'], $this->file());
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

    public function test_the_normal_route_manager_then_hr_check_then_payment(): void
    {
        $c = $this->submit('Rex');
        $this->assertSame('Pending Manager', $c->status);
        $this->assertSame(4550, $c->amount_sen);
        Storage::disk('local')->assertExists($c->receipt_path);

        $this->refuses(fn () => Claims::approve($this->emp('Ellie'), $c), 'claim');          // HR is not the manager
        $this->refuses(fn () => Claims::approve($this->emp('Rex'), $c), 'claim');            // nobody approves their own
        Claims::approve($this->emp('Gan Siong Yi'), $c->fresh());
        $c->refresh();
        $this->assertSame('Pending HR Check', $c->status);

        $this->refuses(fn () => Claims::check($this->emp('Gan Siong Yi'), $c, '45.50', false), 'claim');
        Claims::check($this->emp('Ellie'), $c, '45.50', false);
        $c->refresh();
        $this->assertSame('Awaiting Payment', $c->status);
        $this->assertSame(4550, $c->approved_sen);

        $this->refuses(fn () => Claims::pay($this->emp('Ellie'), $c, ''), 'reference');
        Claims::pay($this->emp('Ellie'), $c, 'TRX123');
        $this->assertSame('Paid', $c->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'Claim Paid', 'target' => $c->code]);
    }

    public function test_special_routes(): void
    {
        // CEO's claim goes straight to HR
        $this->assertSame('Pending HR Check', $this->submit('Ah Fa')->status);
        // GM's claim: only the CEO approves
        $gm = $this->submit('Leon Ong');
        $this->refuses(fn () => Claims::approve($this->emp('Gan Siong Yi'), $gm), 'claim');
        Claims::approve($this->emp('Ah Fa'), $gm);
        // Head's claim: GM or CEO
        $head = $this->submit('Gan Siong Yi');
        Claims::approve($this->emp('Leon Ong'), $head);
        // HR's own claim: the manager's approval is enough (no separate HR check), then the GM or CEO pays it
        $hr = $this->submit('Ellie');
        Claims::approve($this->emp('Leon Ong'), $hr);
        $hr->refresh();
        $this->assertSame('Awaiting Payment', $hr->status);
        $this->assertSame(4550, $hr->approved_sen);
        $this->refuses(fn () => Claims::pay($this->emp('Rex'), $hr, 'REF1'), 'claim');
        Claims::pay($this->emp('Ellie'), $hr, 'REF1');   // HR may pay their own claim
        $this->assertSame('Paid', $hr->fresh()->status);
    }

    public function test_reject_needs_a_reason_and_withdraw_only_while_pending(): void
    {
        $c = $this->submit('Rex');
        $this->refuses(fn () => Claims::reject($this->emp('Gan Siong Yi'), $c, ' '), 'reason');
        Claims::reject($this->emp('Gan Siong Yi'), $c, 'Not a business trip');
        $this->assertSame('Rejected', $c->fresh()->status);
        $this->assertSame('Not a business trip', $c->fresh()->reject_reason);

        $d = $this->submit('Rex');
        $this->refuses(fn () => Claims::withdraw($this->emp('Wilson Chia'), $d), 'claim');
        Claims::withdraw($this->emp('Rex'), $d);
        $this->assertSame('Withdrawn', $d->fresh()->status);
    }

    public function test_submit_validation(): void
    {
        $this->refuses(fn () => $this->submit('Rex', ['amount' => 'abc']), 'amount');
        $this->refuses(fn () => $this->submit('Rex', ['amount' => '0']), 'amount');
        $this->refuses(fn () => $this->submit('Rex', ['date' => '2026-03-19']), 'date');
        $this->refuses(fn () => $this->submit('Rex', ['description' => '']), 'description');
        $this->refuses(fn () => $this->submit('Rex', ['type' => 'Gifts']), 'type');
        $this->refuses(fn () => Claims::submit($this->emp('Rex'), ['type' => 'Travel & Transport', 'amount' => '5', 'date' => '2026-03-10', 'description' => 'x'], null), 'receipt');
    }

    public function test_dental_window_balance_and_eligibility(): void
    {
        // 60 days from 17 Jan is 18 Mar: still fine. 16 Jan is too late.
        $this->submit('Rex', ['type' => 'Dental & Optical', 'date' => '2026-01-17', 'amount' => '100']);
        $this->refuses(fn () => $this->submit('Rex', ['type' => 'Dental & Optical', 'date' => '2026-01-16']), 'date');
        // not confirmed: a person on probation
        $p = $this->emp('Catherine');
        $this->assertFalse(Benefits::eligible($p));
        $this->refuses(fn () => Claims::submit($p, ['type' => 'Dental & Optical', 'amount' => '50', 'date' => '2026-03-10', 'description' => 'Check'], $this->file()), 'type');
        // HR can change the window
        Setting::put('claim_window_days', 90);
        $this->submit('Rex', ['type' => 'Dental & Optical', 'date' => '2026-01-01', 'amount' => '10']);
    }

    public function test_dental_pays_only_up_to_the_balance_and_needs_the_original_receipt(): void
    {
        $rex = $this->emp('Rex');
        $a = $this->submit('Rex', ['type' => 'Dental & Optical', 'amount' => '400']);
        $this->assertSame(50000 - 40000, Benefits::dentalLeft($rex));
        $b = $this->submit('Rex', ['type' => 'Dental & Optical', 'amount' => '300']);
        Claims::approve($this->emp('Gan Siong Yi'), $a);
        Claims::approve($this->emp('Gan Siong Yi'), $b);
        $b->refresh();
        $this->assertSame(10000, Claims::suggestedSen($b));          // only RM100 is left
        $this->refuses(fn () => Claims::check($this->emp('Ellie'), $b, '300', true), 'approved');
        $this->refuses(fn () => Claims::check($this->emp('Ellie'), $b, '100', false), 'original');
        $this->refuses(fn () => Claims::check($this->emp('Ellie'), $b, '100', true), 'note');    // less than claimed needs a reason
        Claims::check($this->emp('Ellie'), $b, '100', true, 'Balance only');
        $this->assertSame(10000, $b->fresh()->approved_sen);
    }

    public function test_limits_are_prorated_for_a_new_joiner(): void
    {
        $e = $this->emp('Ah Fa');                                   // joined 14 Jan 2026
        $days = 352;                                                // 14 Jan to 31 Dec, both counted
        $this->assertSame((int) floor(70000 * $days / 365), Benefits::limit($e, 'panel', 2026));
        $this->assertSame(70000, Benefits::limit($this->emp('Rex'), 'panel', 2026));
    }

    public function test_panel_visits(): void
    {
        $hr = $this->emp('Ellie');
        $rex = $this->emp('Rex');
        $this->refuses(fn () => Benefits::recordVisit($rex, $rex, ['kind' => 'Basic Consultation', 'date' => '2026-03-10', 'clinic' => 'C', 'bill' => '50']), 'employee');
        $v = Benefits::recordVisit($hr, $rex, ['kind' => 'Basic Consultation', 'date' => '2026-03-10', 'clinic' => 'HealthMetrics KL', 'bill' => '650']);
        $this->assertSame(65000, $v->company_pays_sen);
        $this->assertSame(5000, Benefits::panelLeft($rex));
        $w = Benefits::recordVisit($hr, $rex, ['kind' => 'Basic Medication', 'date' => '2026-03-11', 'clinic' => 'HealthMetrics KL', 'bill' => '120']);
        $this->assertSame(5000, $w->company_pays_sen);               // only what is left
        $this->assertSame(7000, $w->employee_pays_sen);
        $n = Benefits::recordVisit($hr, $rex, ['kind' => 'Vitamins Or Supplements', 'date' => '2026-03-11', 'clinic' => 'X', 'bill' => '80']);
        $this->assertSame(0, $n->company_pays_sen);                  // not covered: the employee pays
        $this->refuses(fn () => Benefits::recordVisit($hr, $rex, ['kind' => 'Further Check-Up Or Test (With Panel Letter)', 'date' => '2026-03-11', 'clinic' => 'X', 'bill' => '80']), 'letter');
        $this->refuses(fn () => Benefits::voidVisit($hr, $v, ''), 'reason');
        Benefits::voidVisit($hr, $v, 'Wrong person');
        $this->assertSame(70000 - 5000, Benefits::panelLeft($rex));
    }

    public function test_only_hr_changes_limits_and_it_is_audited(): void
    {
        $this->refuses(fn () => Benefits::saveSettings($this->emp('Rex'), ['panel' => '800', 'dental' => '500', 'window' => '60']), 'panel');
        Benefits::saveSettings($this->emp('Ellie'), ['panel' => '800', 'dental' => '500', 'window' => '45']);
        $this->assertSame(80000, Setting::int('panel_limit_sen'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'Benefit Limits Changed']);
    }
}
