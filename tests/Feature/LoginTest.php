<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Employee;
use Database\Seeders\DemoCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCompanySeeder::class);
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/audit-history')->assertRedirect('/login');
    }

    public function test_a_person_can_sign_in_with_e_mail_and_password(): void
    {
        $emp = Employee::where('name', 'Ellie')->first();

        $this->post('/login', ['email' => $emp->user->email, 'password' => 'password'])->assertRedirect('/');
        $this->assertAuthenticatedAs($emp->user);
    }

    public function test_a_wrong_password_is_refused_and_nothing_is_recorded_as_signed_in(): void
    {
        $emp = Employee::where('name', 'Ellie')->first();

        $this->from('/login')->post('/login', ['email' => $emp->user->email, 'password' => 'wrong'])
            ->assertRedirect('/login')->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertSame(0, AuditLog::where('action', 'Signed In')->count());
    }

    public function test_signing_in_and_out_is_written_to_the_audit_history(): void
    {
        $emp = Employee::where('name', 'Rex')->first();

        $this->post('/login', ['email' => $emp->user->email, 'password' => 'password']);
        $in = AuditLog::where('action', 'Signed In')->first();
        $this->assertSame($emp->id, $in->actor_id);
        $this->assertSame($emp->id, $in->employee_id);

        $this->post('/logout');
        $this->assertGuest();
        $this->assertSame(1, AuditLog::where('action', 'Signed Out')->count());
    }

    public function test_demo_logins_are_listed_only_in_demo_mode_and_there_is_no_one_click_bypass(): void
    {
        $rex = Employee::where('name', 'Rex')->first();

        config(['hr.demo' => true]);
        $this->get('/login')->assertOk()->assertSee('Demo accounts')->assertSee('ah.fa@ln-worldwide.example')->assertSee('rex@ln-worldwide.example')->assertSee('password');
        $this->post('/login', ['email' => 'rex@ln-worldwide.example', 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticatedAs($rex->user);

        auth()->logout();
        config(['hr.demo' => false]);
        $this->get('/login')->assertOk()->assertDontSee('Demo accounts')->assertDontSee('ah.fa@ln-worldwide.example');
    }
}
