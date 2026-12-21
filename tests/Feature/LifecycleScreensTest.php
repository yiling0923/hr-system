<?php

namespace Tests\Feature;

use App\Enums\EmploymentStatus as S;
use App\Enums\Level;
use App\Livewire\Lifecycle\Index;
use App\Livewire\Onboarding\Index as OnboardingIndex;
use App\Livewire\People\Show;
use App\Models\Employee;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class LifecycleScreensTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed([\Database\Seeders\DemoCompanySeeder::class, \Database\Seeders\DemoRecruitmentSeeder::class, \Database\Seeders\DemoTimeSeeder::class]);
    }

    private function emp(string $name): Employee
    {
        return Employee::where('name', $name)->firstOrFail();
    }

    private function names($c): array
    {
        return $c->viewData('rows')->pluck('name')->all();
    }

    public function test_hr_sees_everyone_in_probation_or_internship_soonest_end_first(): void
    {
        $this->signInAs('Ellie');

        $this->assertSame(['Ronnie', 'Oswald', 'Catherine', 'Syndy'], $this->names(Livewire::test(Index::class)));
        $this->assertSame(['Oswald', 'Syndy'], $this->names(Livewire::test(Index::class)->set('tab', 'int')));
        $this->assertSame(['Ronnie', 'Catherine'], $this->names(Livewire::test(Index::class)->set('tab', 'pro')));
    }

    public function test_a_head_sees_only_their_department_and_staff_see_nothing(): void
    {
        $this->signInAs('Angie');   // Customer Service
        $this->assertSame(['Ronnie', 'Catherine'], $this->names(Livewire::test(Index::class)));

        $this->signInAs('Rex');
        $this->get('/probation')->assertForbidden();
    }

    public function test_confirm_extend_and_not_passed_from_the_screen(): void
    {
        $this->signInAs('Ellie');
        $ronnie = $this->emp('Ronnie');
        $cath = $this->emp('Catherine');
        $end = $cath->period_end->copy();

        Livewire::test(Index::class)->call('open', 'confirm', $ronnie->id)->call('confirmIt');
        $this->assertSame(S::Active, $ronnie->fresh()->status);

        Livewire::test(Index::class)->call('open', 'extend', $cath->id)->set('months', '2')->set('reason', '')->call('extendIt')->assertHasErrors('reason');
        Livewire::test(Index::class)->call('open', 'extend', $cath->id)->set('months', '2')->set('reason', 'Needs time')->call('extendIt')->assertHasNoErrors();
        $this->assertSame($end->addMonths(2)->format('Y-m-d'), $cath->fresh()->period_end->format('Y-m-d'));

        Livewire::test(Index::class)->call('open', 'notpassed', $cath->id)->set('lastDay', today()->addDays(9)->format('Y-m-d'))->call('notPassedIt')->assertHasNoErrors();
        $this->assertSame(S::Exiting, $cath->fresh()->status);
    }

    public function test_intern_actions_from_the_screen(): void
    {
        $this->signInAs('Ellie');
        $os = $this->emp('Oswald');

        Livewire::test(Index::class)->call('open', 'convert', $os->id)->set('level', 'Senior 2')->call('convertIt')->assertHasErrors('level');
        Livewire::test(Index::class)->call('open', 'convert', $os->id)->set('level', 'Junior 2')->call('convertIt')->assertHasNoErrors();
        $this->assertSame(Level::Junior2, $os->fresh()->level);

        $sy = $this->emp('Syndy');
        Livewire::test(Index::class)->call('open', 'endintern', $sy->id)->set('lastDay', today()->addDays(5)->format('Y-m-d'))->call('endInternIt')->assertHasNoErrors();
        $this->assertSame('Internship ended', $sy->fresh()->exit->reason);
    }

    public function test_a_head_cannot_decide_about_another_department_or_themselves(): void
    {
        $this->signInAs('Angie');

        Livewire::test(Index::class)->call('open', 'confirm', $this->emp('Oswald')->id)->assertForbidden();   // WordPress
        Livewire::test(Index::class)->call('open', 'confirm', $this->emp('Ronnie')->id)->call('confirmIt');
        $this->assertSame(S::Active, $this->emp('Ronnie')->status);
    }

    // ---- profile actions ----

    public function test_hr_promotes_from_the_profile_and_a_head_cannot(): void
    {
        $gary = $this->emp('Gary');   // Junior 2

        $this->signInAs('Gan Siong Yi');
        Livewire::test(Show::class, ['employee' => $gary])->call('openPromote')->assertForbidden();

        $this->signInAs('Ellie');
        Livewire::test(Show::class, ['employee' => $gary])->call('openPromote')->assertSet('newLevel', 'Senior 1')->set('promoMonths', '2')->call('savePromote')->assertHasNoErrors();
        $this->assertSame(S::PromotionProbation, $gary->fresh()->status);
        $this->assertSame(Level::Senior1, $gary->fresh()->level);
    }

    public function test_the_promote_list_for_a_head_only_offers_gm(): void
    {
        $this->signInAs('Ellie');
        $page = Livewire::test(Show::class, ['employee' => $this->emp('Gan Siong Yi')])->call('openPromote');

        $page->assertSet('newLevel', 'GM');
        $this->assertSame([Level::Gm], $page->viewData('promoOptions'));
    }

    public function test_an_active_head_to_gm_promotion_from_the_screen_makes_them_a_gm_with_access(): void
    {
        $this->signInAs('Ellie');
        $head = $this->emp('Gan Siong Yi');
        Livewire::test(Show::class, ['employee' => $head])->call('openPromote')->set('promoMonths', '3')->call('savePromote')->assertHasNoErrors();

        $head->refresh();
        $this->assertTrue($head->isGm());
        $this->assertTrue($head->seesAll(), 'GM access straight away');
        $this->assertSame('Executive', $head->department->name);
    }

    public function test_start_exit_and_cancel_exit_from_the_profile(): void
    {
        $rex = $this->emp('Rex');
        $this->signInAs('Ellie');

        Livewire::test(Show::class, ['employee' => $rex])->call('openExit')->set('exitDay', today()->subDay()->format('Y-m-d'))->call('saveExit')->assertHasErrors('exitDay');
        Livewire::test(Show::class, ['employee' => $rex])->call('openExit')->set('exitReason', 'Resignation')->set('exitDay', today()->addDays(30)->format('Y-m-d'))->call('saveExit')->assertHasNoErrors();
        $this->assertSame(S::Exiting, $rex->fresh()->status);

        Livewire::test(Show::class, ['employee' => $rex->fresh()])->call('cancelExit');
        $this->assertSame(S::Active, $rex->fresh()->status);
    }

    public function test_staff_cannot_start_an_exit_for_anyone(): void
    {
        $this->signInAs('Chris');
        Livewire::test(Show::class, ['employee' => $this->emp('Chris')])->call('openExit')->assertForbidden();
    }

    // ---- exit checklists ----

    public function test_hr_ticks_the_exit_checklist_and_it_completes_with_the_button(): void
    {
        $this->signInAs('Ellie');
        $x = $this->emp('Adam Koh')->exit;   // seeded "Exiting" person, 2 of 6 done
        $page = Livewire::test(OnboardingIndex::class)->set('tab', 'exit');

        foreach ($x->tasks()->whereNull('done_at')->get() as $t) {
            $page->call('toggleExit', $t->id);
        }
        $this->assertSame('Open', $x->fresh()->status);
        $page->call('finishExit', $x->id);
        $this->assertSame('Completed', $x->fresh()->status);
    }

    public function test_only_hr_ticks_exit_tasks(): void
    {
        $t = $this->emp('Adam Koh')->exit->tasks()->whereNull('done_at')->first();
        $this->signInAs('Leon Ong');

        Livewire::test(OnboardingIndex::class)->call('toggleExit', $t->id)->assertForbidden();
    }

    public function test_the_onboarding_guide_marks_the_form_as_sent(): void
    {
        $this->signInAs('Ellie');
        $onb = $this->emp('Oswald')->onboarding;   // seeded 5 of 7 done (form sent is done)
        $onb2 = $this->emp('Catherine')->onboarding;
        $onb2->tasks()->where('key', 'form_sent')->update(['done_at' => null]);

        Livewire::test(OnboardingIndex::class)->call('markFormSent', $onb2->id);

        $this->assertNotNull($onb2->tasks()->where('key', 'form_sent')->value('done_at'));
    }

    public function test_the_head_of_department_can_extend_or_end_probation_early(): void
    {
        $head = $this->emp('Gan Siong Yi');
        $p = \App\Models\Employee::where('department_id', $head->department_id)->where('status', 'Probation')->first();
        if (! $p) {
            $p = $this->emp('Rex');
            $p->update(['status' => 'Probation', 'probation_months' => 3, 'period_start' => today()->subMonth(), 'period_end' => today()->addMonths(2)]);
        }
        $this->assertTrue($head->canDecideLifecycle($p));
        $this->assertFalse($this->emp('Wilson Chia')->canDecideLifecycle($p), 'a colleague cannot');
        $end = $p->period_end;
        \App\Support\Lifecycle::extend($p->refresh(), 1, 'Needs more time', $head);   // extend while still well before the end
        $this->assertTrue($p->fresh()->period_end->gt($end));
        \App\Support\Lifecycle::confirm($p->fresh(), $head);                          // confirm early
        $this->assertSame('Active', $p->fresh()->status->value);
    }

    public function test_finished_checklists_are_hidden_after_seven_days(): void
    {
        $this->signInAs('Ellie');
        $a = \App\Models\Onboarding::first();
        $b = \App\Models\Onboarding::where('id', '!=', $a->id)->first();
        if (! $b) {
            $this->markTestSkipped('needs two onboardings');
        }
        $a->forceFill(['status' => 'Completed', 'completed_at' => now()->subDays(3)])->save();
        $b->forceFill(['status' => 'Completed', 'completed_at' => now()->subDays(8)])->save();
        $ids = Livewire::test(OnboardingIndex::class)->viewData('done')->pluck('id')->all();
        $this->assertContains($a->id, $ids);
        $this->assertNotContains($b->id, $ids);
    }
}
