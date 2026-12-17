<?php

namespace Tests\Feature;

use App\Enums\EmploymentStatus as S;
use App\Enums\Level;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Support\Lifecycle;
use Database\Seeders\DemoCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LifecycleTest extends TestCase
{
    use RefreshDatabase;

    private Employee $hr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCompanySeeder::class);
        $this->hr = $this->emp('Ellie');
    }

    private function emp(string $name): Employee
    {
        return Employee::where('name', $name)->firstOrFail();
    }

    // ---- probation ----

    public function test_confirming_probation_makes_the_person_active(): void
    {
        $e = $this->emp('Ronnie');
        $this->assertSame(S::Probation, $e->status);

        Lifecycle::confirm($e, $this->hr);

        $this->assertSame(S::Active, $e->fresh()->status);
        $this->assertTrue($e->history()->where('kind', 'confirm')->exists());
        $this->assertTrue(AuditLog::where('action', 'Probation Confirmed')->where('employee_id', $e->id)->exists());
    }

    public function test_only_someone_on_probation_can_be_confirmed(): void
    {
        $this->expectException(ValidationException::class);
        Lifecycle::confirm($this->emp('Rex'), $this->hr);
    }

    public function test_extending_probation_moves_the_end_date_and_keeps_a_record(): void
    {
        $e = $this->emp('Catherine');
        $end = $e->period_end->copy();

        Lifecycle::extend($e, 2, 'Needs more time', $this->hr);

        $e->refresh();
        $this->assertSame($end->addMonths(2)->format('Y-m-d'), $e->period_end->format('Y-m-d'));
        $this->assertSame(1, $e->extensions()->count() - 0);
        $this->assertSame(2, $e->extensions()->latest('id')->first()->months);
    }

    public function test_extension_length_and_status_are_checked(): void
    {
        $e = $this->emp('Catherine');
        foreach ([0, 4] as $bad) {
            try {
                Lifecycle::extend($e, $bad, 'x', $this->hr);
                $this->fail('should refuse '.$bad.' months');
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }
        $this->expectException(ValidationException::class);
        Lifecycle::extend($this->emp('Rex'), 1, 'x', $this->hr);   // not on probation
    }

    public function test_probation_not_passed_starts_the_exit_flow(): void
    {
        $e = $this->emp('Ronnie');

        Lifecycle::notPassed($e, today()->addDays(10)->format('Y-m-d'), $this->hr);

        $e->refresh();
        $this->assertSame(S::Exiting, $e->status);
        $this->assertSame('Probation not passed', $e->exit->reason);
        $this->assertSame(6, $e->exit->tasks()->count());
    }

    // ---- internship ----

    public function test_an_intern_can_be_converted_to_probation_and_stays(): void
    {
        $e = $this->emp('Oswald');
        $this->assertSame(S::Intern, $e->status);

        Lifecycle::convertIntern($e, Level::Junior1, $this->hr);

        $e->refresh();
        $this->assertSame(S::Probation, $e->status);
        $this->assertSame(Level::Junior1, $e->level);
        $this->assertSame(today()->addMonths(3)->format('Y-m-d'), $e->period_end->format('Y-m-d'));
    }

    public function test_an_intern_can_only_be_converted_to_junior_1_or_2(): void
    {
        $this->expectException(ValidationException::class);
        Lifecycle::convertIntern($this->emp('Oswald'), Level::Senior1, $this->hr);
    }

    public function test_ending_an_internship_starts_an_exit(): void
    {
        $e = $this->emp('Oswald');

        Lifecycle::endInternship($e, today()->addDays(7)->format('Y-m-d'), $this->hr);

        $this->assertSame('Internship ended', $e->fresh()->exit->reason);
    }

    // ---- promotion ----

    public function test_promotion_options_follow_the_rules(): void
    {
        $this->assertSame([Level::Gm], Lifecycle::promotionOptions(Level::Head));
        $this->assertSame([Level::Head], Lifecycle::promotionOptions(Level::Senior2));
        $this->assertSame([Level::Head, Level::Senior2, Level::Senior1, Level::Junior2], Lifecycle::promotionOptions(Level::Junior1));
        $this->assertSame([], Lifecycle::promotionOptions(Level::Gm));
        $this->assertSame([], Lifecycle::promotionOptions(Level::Ceo));
        $this->assertSame([], Lifecycle::promotionOptions(Level::Intern));
    }

    public function test_a_promotion_starts_a_probation_and_can_be_confirmed(): void
    {
        $e = $this->emp('Gary');   // Junior 2
        $this->assertSame(Level::Junior2, $e->level);

        Lifecycle::promote($e, Level::Senior1, 3, $this->hr);

        $e->refresh();
        $this->assertSame(Level::Senior1, $e->level);
        $this->assertSame(S::PromotionProbation, $e->status);
        $this->assertSame('Junior 2', $e->prev_level);
        $this->assertSame(today()->addMonths(3)->format('Y-m-d'), $e->period_end->format('Y-m-d'));

        Lifecycle::confirm($e, $this->hr);
        $e->refresh();
        $this->assertSame(S::Active, $e->status);
        $this->assertSame(Level::Senior1, $e->level);
        $this->assertNull($e->prev_level);
    }

    public function test_a_failed_promotion_puts_the_old_level_back_and_the_person_stays(): void
    {
        $e = $this->emp('Gary');
        Lifecycle::promote($e, Level::Senior1, 2, $this->hr);

        Lifecycle::notPassed($e->fresh(), null, $this->hr);

        $e->refresh();
        $this->assertSame(Level::Junior2, $e->level);
        $this->assertSame(S::Active, $e->status);
        $this->assertNull($e->exit);
        $this->assertTrue(AuditLog::where('action', 'Promotion Not Passed')->exists());
    }

    public function test_only_active_people_can_be_promoted_and_only_to_allowed_levels(): void
    {
        foreach ([['Ronnie', Level::Junior2], ['Gary', Level::Ceo], ['Gary', Level::Gm], ['Gary', Level::Junior1], ['Oswald', Level::Junior1]] as [$name, $lvl]) {
            try {
                Lifecycle::promote($this->emp($name), $lvl, 3, $this->hr);
                $this->fail("$name to {$lvl->value} should be refused");
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_one_cannot_be_promoted_to_head_where_a_head_already_sits(): void
    {
        $this->expectException(ValidationException::class);
        Lifecycle::promote($this->emp('Chris'), Level::Head, 3, $this->hr);   // Back End has Gan Siong Yi
    }

    public function test_promotion_to_head_fills_the_seat_and_failing_it_empties_it_again(): void
    {
        $admin = Department::where('code', 'ADM')->first();      // Admin has no head
        $ellie = $this->emp('Ellie');                           // Senior 1, Admin
        Lifecycle::promote($this->emp('Jun Yee'), Level::Senior2, 3, $this->hr);   // a normal promotion first, unrelated
        $e = $ellie;
        $e->update(['level' => Level::Senior2]);

        Lifecycle::promote($e->fresh(), Level::Head, 3, $this->emp('Leon Ong'));
        $this->assertSame($e->id, $admin->fresh()->head_employee_id);
        $this->assertSame($this->emp('Leon Ong')->id, $e->fresh()->manager_id);

        Lifecycle::notPassed($e->fresh(), null, $this->hr);
        $this->assertNull($admin->fresh()->head_employee_id);
        $this->assertSame(Level::Senior2, $e->fresh()->level);
    }

    public function test_head_to_gm_moves_the_head_to_the_executive_team_and_their_reports_up(): void
    {
        $head = $this->emp('Gan Siong Yi');
        $oldBoss = $head->manager;                         // Leon Ong, the GM
        $reports = Employee::where('manager_id', $head->id)->pluck('id')->all();
        $this->assertNotEmpty($reports);
        $ceo = $this->emp('Ah Fa');

        Lifecycle::promote($head, Level::Gm, 3, $this->hr);

        $head->refresh();
        $this->assertSame(Level::Gm, $head->level);
        $this->assertSame('EXEC', $head->department->code);
        $this->assertSame($ceo->id, $head->manager_id);
        $this->assertNull(Department::where('code', 'BE')->value('head_employee_id'));
        $this->assertSame(array_fill(0, count($reports), $oldBoss->id), Employee::whereIn('id', $reports)->orderBy('id')->pluck('manager_id')->all());
        $this->assertTrue($head->isGm());
    }

    public function test_a_failed_head_to_gm_promotion_puts_everything_back(): void
    {
        $head = $this->emp('Gan Siong Yi');
        $be = Department::where('code', 'BE')->first();
        $boss = $head->manager_id;
        $reports = Employee::where('manager_id', $head->id)->orderBy('id')->pluck('id')->all();
        Lifecycle::promote($head, Level::Gm, 3, $this->hr);

        Lifecycle::notPassed($head->fresh(), null, $this->hr);

        $head->refresh();
        $this->assertSame(Level::Head, $head->level);
        $this->assertSame(S::Active, $head->status);
        $this->assertSame($be->id, $head->department_id);
        $this->assertSame($boss, $head->manager_id);
        $this->assertSame($head->id, $be->fresh()->head_employee_id);
        $this->assertSame(array_fill(0, count($reports), $head->id), Employee::whereIn('id', $reports)->orderBy('id')->pluck('manager_id')->all());
    }

    // ---- exits ----

    public function test_an_exit_needs_a_reason_and_a_last_day_that_is_not_in_the_past(): void
    {
        $e = $this->emp('Rex');
        foreach ([['Resignation', today()->subDay()->format('Y-m-d')], ['Because', today()->addDay()->format('Y-m-d')]] as [$reason, $day]) {
            try {
                Lifecycle::startExit($e, $reason, $day, $this->hr);
                $this->fail('should be refused');
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }
        $this->assertSame(S::Active, $e->fresh()->status);
    }

    public function test_starting_an_exit_creates_the_checklist_and_can_be_cancelled(): void
    {
        $e = $this->emp('Rex');

        Lifecycle::startExit($e, 'Resignation', today()->addDays(20)->format('Y-m-d'), $this->hr);
        $e->refresh();
        $this->assertSame(S::Exiting, $e->status);
        $this->assertSame(6, $e->exit->tasks()->count());

        Lifecycle::cancelExit($e, $this->hr);
        $e->refresh();
        $this->assertSame(S::Active, $e->status);
        $this->assertNull($e->last_working_day);
        $this->assertSame('Cancelled', $e->exit->status);
    }

    public function test_after_the_last_day_the_person_leaves_and_their_reports_move_to_their_manager(): void
    {
        $head = $this->emp('Gan Siong Yi');
        $gm = $head->manager;
        $reports = Employee::where('manager_id', $head->id)->pluck('id')->all();
        Lifecycle::startExit($head, 'Resignation', today()->addDays(5)->format('Y-m-d'), $this->hr);

        $this->assertSame(0, Lifecycle::processExits());                 // not yet
        $head->update(['last_working_day' => today()->subDay()]);        // time passes

        $this->assertSame(1, Lifecycle::processExits());
        $this->assertSame(0, Lifecycle::processExits(), 'safe to run again');

        $head->refresh();
        $this->assertSame(S::Exited, $head->status);
        $this->assertNull(Department::where('code', 'BE')->value('head_employee_id'));
        $this->assertSame(array_fill(0, count($reports), $gm->id), Employee::whereIn('id', $reports)->orderBy('id')->pluck('manager_id')->all());
        $this->assertSame('System', AuditLog::where('action', 'Left The Company')->first()->actor_name);
    }

    public function test_someone_who_has_left_cannot_sign_in(): void
    {
        $rex = $this->emp('Rex');
        $rex->update(['status' => S::Exited]);

        $this->post('/login', ['email' => $rex->user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        config(['hr.demo' => true]);
        $this->post(route('demo-login', $rex))->assertNotFound();
    }

    public function test_a_session_that_is_still_open_is_ended_when_the_person_leaves(): void
    {
        $rex = $this->emp('Rex');
        $this->actingAs($rex->user);
        $rex->update(['status' => S::Exited]);

        $this->get('/')->assertRedirect('/login');
    }

    public function test_who_may_decide_and_who_may_promote(): void
    {
        $rex = $this->emp('Rex');
        $head = $this->emp('Gan Siong Yi');

        $this->assertTrue($this->hr->canDecideLifecycle($rex));
        $this->assertTrue($head->canDecideLifecycle($rex));
        $this->assertFalse($head->canDecideLifecycle($this->emp('Syndy')), 'another department');
        $this->assertFalse($rex->canDecideLifecycle($this->emp('Chris')));
        $this->assertFalse($this->hr->canDecideLifecycle($this->hr), 'nobody decides about themselves');
        $this->assertTrue($this->emp('Leon Ong')->canPromote($rex));
        $this->assertFalse($head->canPromote($rex), 'a Head cannot promote');
    }
}
