<?php

namespace Tests\Feature;

use App\Livewire\People\Show;
use App\Models\Employee;
use App\Models\User;
use App\Support\Accounts;
use Database\Seeders\DemoCompanySeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class AccountsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCompanySeeder::class);
    }

    private function newHire(): Employee
    {
        $e = Employee::where('name', 'Rex')->first();
        $e->user->delete();
        $e->update(['work_email' => 'rex.new@ln.test']);

        return $e->refresh();
    }

    public function test_hr_invites_a_new_person_who_then_chooses_a_password(): void
    {
        Notification::fake();
        $hr = Employee::where('name', 'Ellie')->first();
        $e = $this->newHire();
        Accounts::invite($hr, $e);
        $user = User::where('employee_id', $e->id)->first();
        $this->assertSame('rex.new@ln.test', $user->email);
        $this->assertDatabaseHas('audit_logs', ['action' => 'Login Invite Sent']);
        Notification::assertSentTo($user, ResetPassword::class, function ($n) use ($user, &$token) {
            $token = $n->token;

            return true;
        });

        $this->post('/reset-password', ['token' => $token, 'email' => $user->email, 'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->post('/reset-password', ['token' => $token, 'email' => $user->email, 'password' => 'Correct-horse-9', 'password_confirmation' => 'Correct-horse-9'])->assertRedirect(route('login'));
        $this->post('/login', ['email' => 'rex.new@ln.test', 'password' => 'Correct-horse-9'])->assertRedirect();
        $this->assertAuthenticated();
        $this->assertDatabaseHas('audit_logs', ['action' => 'Password Set']);
    }

    public function test_only_hr_invites_and_a_work_email_is_needed(): void
    {
        $e = $this->newHire();
        $this->assertFalse(Accounts::canInvite(Employee::where('name', 'Wilson Chia')->first(), $e));
        $this->assertFalse(Accounts::canInvite(Employee::where('name', 'Leon Ong')->first(), $e));
        $e->update(['work_email' => null]);
        try {
            Accounts::invite(Employee::where('name', 'Ellie')->first(), $e->refresh());
            $this->fail('expected a refusal');
        } catch (ValidationException $ex) {
            $this->assertArrayHasKey('invite', $ex->errors());
        }
        $this->signInAs('Ellie');
        Livewire::test(Show::class, ['employee' => Employee::where('name', 'Wilson Chia')->first()])->call('toggleMenu')->assertSee('Send Login Link');
    }

    public function test_forgot_password_gives_the_same_answer_for_everyone(): void
    {
        Notification::fake();
        $user = User::first();
        $a = $this->post('/forgot-password', ['email' => $user->email]);
        $b = $this->post('/forgot-password', ['email' => 'nobody@nowhere.test']);
        $msg = 'If that e-mail has a login, a link to choose a new password is on its way.';
        $a->assertSessionHas('status', $msg);
        $b->assertSessionHas('status', $msg);
        Notification::assertSentToTimes($user, ResetPassword::class, 1);
        $this->get('/forgot-password')->assertOk();
        $this->get('/login')->assertSee('Forgot password?');
    }

    public function test_a_bad_link_is_refused(): void
    {
        $user = User::first();
        $this->post('/reset-password', ['token' => 'nope', 'email' => $user->email, 'password' => 'Correct-horse-9', 'password_confirmation' => 'Correct-horse-9'])->assertSessionHasErrors('email');
    }
}
