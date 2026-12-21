<?php

namespace Tests\Feature;

use App\Enums\EmploymentStatus as S;
use App\Enums\Level;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Support\Lifecycle;
use Database\Seeders\DemoCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SalaryWithDecisionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCompanySeeder::class);
    }

    private function emp(string $n): Employee
    {
        return Employee::where('name', $n)->firstOrFail();
    }

    private function refuses(callable $fn): void
    {
        try {
            $fn();
            $this->fail('expected a refusal');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lifecycle', $e->errors());
        }
    }

    public function test_an_intern_converted_with_a_new_salary(): void
    {
        $intern = $this->emp('Oswald');
        Lifecycle::convertIntern($intern, Level::Junior1, $this->emp('Ellie'), 3, '2800.50');
        $intern->refresh();
        $this->assertSame(S::Probation, $intern->status);
        $this->assertSame(280050, $intern->salary_sen);
        $this->assertTrue($intern->history()->where('kind', 'salary')->where('text', 'like', '%2,800.50%')->exists());
        $log = AuditLog::where('action', 'Salary Changed')->first();
        $this->assertStringNotContainsString('2800', json_encode($log->toArray()));
    }

    public function test_confirming_probation_can_raise_the_salary_and_blank_or_same_changes_nothing(): void
    {
        $p = $this->emp('Catherine');
        $before = $p->salary_sen;
        Lifecycle::confirm($p, $this->emp('Ellie'), number_format($before / 100, 2, '.', ''));   // unchanged
        $this->assertSame($before, $p->fresh()->salary_sen);
        $this->assertSame(0, AuditLog::where('action', 'Salary Changed')->count());

        $q = $this->emp('Ronnie');
        Lifecycle::confirm($q, $this->emp('Leon Ong'), '4100');
        $this->assertSame(410000, $q->fresh()->salary_sen);
        $this->assertSame(S::Active, $q->fresh()->status);
    }

    public function test_promotion_with_a_raise_is_put_back_if_not_passed(): void
    {
        $e = $this->emp('Wilson Chia');
        $before = $e->salary_sen;
        Lifecycle::promote($e, Level::Senior2, 3, $this->emp('Ellie'), '9999');
        $e->refresh();
        $this->assertSame(999900, $e->salary_sen);
        Lifecycle::notPassed($e, null, $this->emp('Ellie'));
        $this->assertSame($before, $e->fresh()->salary_sen);
        $this->assertTrue($e->history()->where('kind', 'salary')->where('text', 'like', '%promotion not passed%')->exists());
    }

    public function test_only_hr_gm_ceo_set_salary_and_the_amount_is_checked(): void
    {
        $p = $this->emp('Catherine');
        $this->refuses(fn () => Lifecycle::confirm($p, $this->emp('Angie'), '5000'));                    // a Head cannot
        $this->refuses(fn () => Lifecycle::confirm($p->fresh(), $this->emp('Ellie'), 'abc'));
        $this->refuses(fn () => Lifecycle::confirm($p->fresh(), $this->emp('Ellie'), '0'));
        $this->assertSame(S::Probation, $p->fresh()->status, 'a refused salary stops the whole decision');
        Lifecycle::confirm($p->fresh(), $this->emp('Angie'), '');                                          // a Head can still decide without a salary
        $this->assertSame(S::Active, $p->fresh()->status);
    }
}
