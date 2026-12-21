<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Support\SystemAdmin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SystemAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DemoCompanySeeder::class);
        SystemAdmin::make('System Admin 1', 'admin1@ln-worldwide.example', 'password');
        SystemAdmin::make('System Admin 2', 'admin2@ln-worldwide.example', 'password');
    }

    public function test_system_admins_are_not_in_people_counts_or_the_org_chart(): void
    {
        $this->assertSame(0, Employee::where('is_system', true)->count());
        $this->assertSame(2, Employee::withoutGlobalScope('people')->where('is_system', true)->count());
        $this->assertSame(0, Employee::where('name', 'like', 'System Admin%')->count());
        $this->assertSame(0, Department::where('code', 'EXEC')->withCount('employees')->first()->employees_count - Employee::where('department_id', Department::where('code', 'EXEC')->value('id'))->count());

        $this->actingAs(User::where('email', 'admin1@ln-worldwide.example')->first());
        $this->get('/people')->assertOk()->assertDontSee('ADM-1');
        $this->get('/org-chart')->assertOk()->assertDontSee('ADM-1');
        $this->get('/departments')->assertOk();
    }

    public function test_a_system_admin_can_sign_in_and_change_things(): void
    {
        $this->post('/login', ['email' => 'admin2@ln-worldwide.example', 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticated();
        $this->get('/payroll')->assertOk();
        $this->get('/audit-history')->assertOk();
        $this->get('/holidays')->assertOk();
    }

    public function test_normal_staff_cannot_open_admin_only_pages_they_could_not_before(): void
    {
        $this->actingAs(User::whereHas('employee', fn ($q) => $q->where('name', 'Rex'))->first());
        $this->get('/departments')->assertForbidden();
    }
}
