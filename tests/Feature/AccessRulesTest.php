<?php

namespace Tests\Feature;

use App\Models\Employee;
use Database\Seeders\DemoCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The "who sees what" rules from docs/FLOW.md section 0. */
class AccessRulesTest extends TestCase
{
    use RefreshDatabase;

    private function e(string $name): Employee
    {
        return Employee::where('name', $name)->firstOrFail();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCompanySeeder::class);
    }

    public function test_ceo_gm_and_hr_see_everyone_but_heads_and_staff_do_not(): void
    {
        $this->assertTrue($this->e('Ah Fa')->seesAll());
        $this->assertTrue($this->e('Leon Ong')->seesAll());
        $this->assertTrue($this->e('Ellie')->seesAll());
        $this->assertFalse($this->e('Gan Siong Yi')->seesAll());
        $this->assertFalse($this->e('Rex')->seesAll());
    }

    public function test_the_seeded_company_has_the_expected_shape(): void
    {
        $this->assertSame(51, Employee::count());
        $this->assertTrue($this->e('Gan Siong Yi')->isHead());
        $this->assertSame($this->e('Gan Siong Yi')->id, $this->e('Gan Siong Yi')->department->head_employee_id);
        $this->assertSame($this->e('Ah Fa')->id, $this->e('Leon Ong')->manager_id);
    }

    public function test_salary_and_id_numbers_are_visible_to_hr_gm_ceo_and_the_person_only(): void
    {
        $rex = $this->e('Rex');

        $this->assertTrue($this->e('Ellie')->canSeeSensitive($rex));
        $this->assertTrue($this->e('Leon Ong')->canSeeSensitive($rex));
        $this->assertTrue($this->e('Ah Fa')->canSeeSensitive($rex));
        $this->assertTrue($rex->canSeeSensitive($rex));
        $this->assertFalse($this->e('Gary')->canSeeSensitive($rex));
        $this->assertFalse($this->e('Gan Siong Yi')->canSeeSensitive($rex), 'a Head does not see salary');
    }

    public function test_the_gm_never_sees_the_ceos_salary_but_hr_does(): void
    {
        $ceo = $this->e('Ah Fa');

        $this->assertFalse($this->e('Leon Ong')->canSeeSensitive($ceo));
        $this->assertTrue($this->e('Ellie')->canSeeSensitive($ceo));
        $this->assertTrue($ceo->canSeeSensitive($ceo));
    }

    public function test_the_ic_number_is_encrypted_in_the_database_and_found_by_hash(): void
    {
        $rex = $this->e('Rex');
        $raw = \DB::table('employees')->where('id', $rex->id)->value('id_number');

        $this->assertNotSame($rex->id_number, $raw);
        $this->assertStringNotContainsString('930328', $raw);
        $this->assertNotNull(\DB::table('employees')->where('id', $rex->id)->value('id_number_hash'));
    }

    public function test_money_is_kept_as_whole_sen(): void
    {
        $this->assertSame(3010000, $this->e('Ah Fa')->salary_sen);
    }
}
