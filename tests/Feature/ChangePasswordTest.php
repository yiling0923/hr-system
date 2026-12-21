<?php

namespace Tests\Feature;

use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ChangePasswordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DemoCompanySeeder::class);
    }

    public function test_a_signed_in_person_can_change_their_password(): void
    {
        $this->signInAs('Rex');
        $this->get('/account/password')->assertOk()->assertSee('Change Password');
        $this->post('/account/password', ['current_password' => 'password', 'password' => 'NewPass12345', 'password_confirmation' => 'NewPass12345'])->assertRedirect('/account/password');
        $user = Employee::where('name', 'Rex')->first()->user->fresh();
        $this->assertTrue(Hash::check('NewPass12345', $user->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'Password Changed']);
    }

    public function test_wrong_current_password_or_weak_new_password_is_refused(): void
    {
        $this->signInAs('Rex');
        $this->post('/account/password', ['current_password' => 'nope', 'password' => 'NewPass12345', 'password_confirmation' => 'NewPass12345'])->assertSessionHasErrors('current_password');
        $this->post('/account/password', ['current_password' => 'password', 'password' => 'short1', 'password_confirmation' => 'short1'])->assertSessionHasErrors('password');
        $this->post('/account/password', ['current_password' => 'password', 'password' => 'NewPass12345', 'password_confirmation' => 'Different12345'])->assertSessionHasErrors('password');
    }

    public function test_it_needs_a_sign_in(): void
    {
        $this->get('/account/password')->assertRedirect('/login');
    }
}
