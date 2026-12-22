<?php

namespace Tests\Feature;

use App\Enums\CandidateStage;
use App\Enums\EmploymentStatus;
use App\Enums\Level;
use App\Livewire\Onboarding\Index as OnboardingIndex;
use App\Livewire\Recruitment\CandidateShow;
use App\Models\AuditLog;
use App\Models\Candidate;
use App\Models\Employee;
use App\Models\Interview;
use App\Models\JobOpening;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class HiringFlowTest extends TestCase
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

    private function cand(string $name): Candidate
    {
        return Candidate::where('name', $name)->firstOrFail();
    }

    private function show(string $name)
    {
        return Livewire::test(CandidateShow::class, ['candidate' => $this->cand($name)]);
    }

    private function book($page, array $who = null)
    {
        return $page->call('openBook')->set('bDate', today()->addDays(3)->format('Y-m-d'))->set('bTime', '10:00')->set('bLink', 'https://meet.example.com/abc')->set('bWho', $who ?? [(string) $this->emp('Gan Siong Yi')->id])->call('saveBook');
    }

    // ---- interviews ----

    public function test_booking_round_1_moves_the_candidate_to_interview_1(): void
    {
        $this->signInAs('Ellie');

        $this->book($this->show('Sarah Lim'), [(string) $this->emp('Angie')->id])->assertHasNoErrors();

        $c = $this->cand('Sarah Lim');
        $this->assertSame(CandidateStage::Interview1, $c->stage);
        $this->assertSame(1, $c->interviews->first()->round);
        $this->assertSame(['Angie'], $c->interviews->first()->interviewers->pluck('name')->all());
        $this->assertTrue(AuditLog::where('action', 'Interview Booked')->exists());
    }

    public function test_an_interview_must_be_in_the_future_and_have_an_interviewer(): void
    {
        $this->signInAs('Ellie');
        $page = $this->show('Sarah Lim')->call('openBook');

        $page->set('bDate', today()->subDay()->format('Y-m-d'))->set('bWho', [(string) $this->cand('Sarah Lim')->opening->manager_id])->call('saveBook')->assertHasErrors('bDate');
        $page->set('bDate', today()->addDay()->format('Y-m-d'))->set('bWho', [])->call('saveBook')->assertHasErrors('bWho');
        $page->set('bLink', 'not a link')->set('bWho', [(string) $this->cand('Sarah Lim')->opening->manager_id])->call('saveBook')->assertHasErrors('bLink');
        $this->assertSame(0, Interview::where('candidate_id', $this->cand('Sarah Lim')->id)->count());
    }

    public function test_round_2_can_only_be_booked_after_round_1_passed_and_never_a_third(): void
    {
        $this->signInAs('Ellie');
        $this->book($this->show('Sarah Lim'), [(string) $this->emp('Angie')->id]);

        $this->show('Sarah Lim')->call('openBook')->assertForbidden();   // round 1 has no result yet

        $iv = $this->cand('Sarah Lim')->interviews->first();
        $this->show('Sarah Lim')->call('openResult', $iv->id)->set('rResult', 'Passed')->call('saveResult');
        $this->book($this->show('Sarah Lim'), [(string) $this->emp('Angie')->id])->assertHasNoErrors();
        $this->assertSame(CandidateStage::Interview2, $this->cand('Sarah Lim')->stage);

        $iv2 = $this->cand('Sarah Lim')->interviews->last();
        $this->show('Sarah Lim')->call('openResult', $iv2->id)->set('rResult', 'Passed')->call('saveResult');
        $this->show('Sarah Lim')->call('openBook')->assertForbidden();   // no third interview
    }

    public function test_only_the_interviewers_can_score_and_only_once(): void
    {
        $iv = $this->cand('Daniel Tan')->interviews->first();   // interviewers: Gan Siong Yi and Rex

        $this->signInAs('Gary');
        $this->show('Daniel Tan')->assertForbidden();

        $this->signInAs('Rex');
        $this->show('Daniel Tan')->call('openCard', $iv->id)->set('cScores', ['skills' => '5', 'experience' => '5', 'problem' => '5', 'communication' => '5', 'teamwork' => '5'])->set('cLang', ['English' => '5', 'Mandarin' => '3'])->set('cNote', 'Great')->call('saveCard')->assertHasNoErrors();
        $card = $iv->scorecards()->where('employee_id', $this->emp('Rex')->id)->first();
        $this->assertSame(['English' => 5, 'Mandarin' => 3], $card->languages, 'only the languages that were tested are kept');
        $this->assertSame(5, $card->scores['skills']);
        $this->assertSame(5, $iv->scorecards()->where('employee_id', $this->emp('Rex')->id)->value('score'));

        $this->show('Daniel Tan')->call('openCard', $iv->id)->assertForbidden();   // already scored

        $this->signInAs('Ellie');   // HR manages but is not an interviewer
        $this->show('Daniel Tan')->call('openCard', $iv->id)->assertForbidden();
    }

    public function test_a_scorecard_needs_valid_scores(): void
    {
        $iv = $this->cand('Daniel Tan')->interviews->first();
        $this->signInAs('Rex');

        $this->show('Daniel Tan')->call('openCard', $iv->id)->set('cScores.skills', '9')->set('cLang.English', '8')->call('saveCard')->assertHasErrors(['cScores.skills', 'cLang.English']);
    }

    public function test_only_those_who_manage_the_candidate_can_record_a_result(): void
    {
        $iv = $this->cand('Daniel Tan')->interviews->first();

        $this->signInAs('Rex');   // interviewer, not a manager
        $this->show('Daniel Tan')->call('openResult', $iv->id)->assertForbidden();

        $this->signInAs('Gan Siong Yi');   // Head of the opening's department
        $this->show('Daniel Tan')->call('openResult', $iv->id)->set('rResult', 'Passed')->call('saveResult')->assertHasNoErrors();
        $this->assertSame('Passed', $iv->fresh()->result);
    }

    public function test_a_rejected_interview_rejects_the_candidate_with_a_reason(): void
    {
        $this->signInAs('Ellie');
        $iv = $this->cand('Daniel Tan')->interviews->first();

        $this->show('Daniel Tan')->call('openResult', $iv->id)->set('rResult', 'Rejected')->set('rNote', '')->call('saveResult')->assertHasErrors('rNote');
        $this->show('Daniel Tan')->call('openResult', $iv->id)->set('rResult', 'Rejected')->set('rNote', 'Weak SQL')->call('saveResult')->assertHasNoErrors();

        $c = $this->cand('Daniel Tan');
        $this->assertSame(CandidateStage::Rejected, $c->stage);
        $this->assertStringContainsString('Weak SQL', $c->reject_reason);
    }

    public function test_the_hire_decision_stage_needs_a_passed_interview(): void
    {
        $this->signInAs('Ellie');

        $this->show('Daniel Tan')->call('toHireDecision')->assertForbidden();   // round 1 not passed yet
        $this->show('Kelvin Lee')->call('toHireDecision')->assertHasNoErrors();  // passed round 1, round 2 still optional
        $this->assertSame(CandidateStage::HireDecision, $this->cand('Kelvin Lee')->stage);
    }

    public function test_reject_needs_a_reason_and_works_at_any_active_stage(): void
    {
        $this->signInAs('Ellie');

        $this->show('Sarah Lim')->call('openReject')->call('saveReject')->assertHasErrors('xReason');
        $this->show('Sarah Lim')->call('openReject')->set('xReason', 'Not a fit')->call('saveReject')->assertHasNoErrors();
        $this->assertSame(CandidateStage::Rejected, $this->cand('Sarah Lim')->stage);
        $this->show('Sarah Lim')->call('openReject')->assertForbidden();   // already closed
    }

    public function test_only_the_openings_department_can_interview(): void
    {
        $this->signInAs('Ellie');
        $page = $this->show('Farah Aziz')->call('openBook');
        $page->set('bDate', today()->addDays(3)->format('Y-m-d'))->set('bLink', 'https://meet.example.com/x')->set('bWho', [(string) $this->emp('Angie')->id])->call('saveBook')->assertHasErrors('bWho');
    }

    // ---- the hire decision ----

    private function hire(string $who, array $over = [])
    {
        if (($over['kind'] ?? 'Probation') === 'Intern') {
            $this->cand($who)->opening->update(['level' => 'Intern']);
        }

        return $this->show($who)->call('openHire')
            ->set('hKind', $over['kind'] ?? 'Probation')->set('hMonths', $over['months'] ?? '3')->set('hStart', $over['start'] ?? today()->addDays(10)->format('Y-m-d'))
            ->set('hSalary', $over['salary'] ?? '4500')->set('hTeam', $over['team'] ?? '')->call('saveHire');
    }

    public function test_pressing_hire_e_mails_the_information_form_link(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $this->signInAs('Ellie');
        $this->hire('Farah Aziz')->assertHasNoErrors();
        $e = $this->emp('Farah Aziz');
        \Illuminate\Support\Facades\Notification::assertSentOnDemand(\App\Notifications\InformationFormLink::class);
        $this->assertSame('Sent', \App\Support\FormLinks::current($e)->status);
        $this->assertNotNull($e->onboarding->tasks()->where('key', 'form_sent')->value('done_at'));
    }

    public function test_the_hire_form_starts_with_the_openings_level(): void
    {
        $this->signInAs('Ellie');
        $c = $this->cand('Farah Aziz');
        $c->opening->update(['level' => 'Senior 1']);
        $page = $this->show('Farah Aziz')->call('openHire')->assertSet('hLevel', 'Senior 1');
        $page->assertSeeHtml('<option selected>Senior 1</option>');
    }

    // ---- the offer stage ----

    private function makeOffer(string $who = 'Farah Aziz', array $over = [])
    {
        return $this->show($who)->call('openOfferNow')->assertSet('hOffer', true)
            ->set('hMonths', $over['months'] ?? '3')->set('hStart', $over['start'] ?? today()->addDays(20)->format('Y-m-d'))->set('hSalary', $over['salary'] ?? '4800')
            ->set('hValid', $over['valid'] ?? today()->addDays(7)->format('Y-m-d'))->call('saveHire');
    }

    public function test_an_offer_is_sent_and_the_candidate_waits_for_the_reply(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $this->signInAs('Ellie');
        $this->makeOffer()->assertHasNoErrors();
        $c = $this->cand('Farah Aziz');
        $this->assertSame(CandidateStage::Offer, $c->stage);
        $o = $c->offer;
        $this->assertSame('Sent', $o->status);
        $this->assertSame(480000, $o->salary_sen);
        $this->assertNull($c->employee_id);                                       // not hired yet
        \Illuminate\Support\Facades\Notification::assertSentOnDemand(\App\Notifications\OfferLetter::class);
        $this->assertTrue(AuditLog::where('action', 'Offer Sent')->exists());

        $pdf = $this->get(route('candidates.offer', $c))->assertOk()->getContent();
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringContainsString('OFFER OF EMPLOYMENT', $pdf);
        $this->assertStringContainsString('4,800.00', $pdf);
    }

    public function test_accepting_the_offer_hires_with_what_the_offer_said(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $this->signInAs('Ellie');
        $this->makeOffer('Farah Aziz', ['months' => '2', 'salary' => '5000']);
        $this->show('Farah Aziz')->call('acceptOffer')->assertRedirect();
        $e = $this->emp('Farah Aziz');
        $this->assertSame(500000, $e->salary_sen);
        $this->assertSame(2, $e->probation_months);
        $c = $this->cand('Farah Aziz');
        $this->assertSame(CandidateStage::Hired, $c->stage);
        $this->assertSame('Accepted', $c->offer->status);
        $this->assertSame($e->id, $c->offer->employee_id);
        $this->assertTrue(AuditLog::where('action', 'Offer Accepted')->exists());
    }

    public function test_declining_closes_the_candidate_and_withdrawing_goes_back(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $this->signInAs('Ellie');
        $this->makeOffer();
        $p = $this->show('Farah Aziz')->call('withdrawOffer');
        $this->assertSame(CandidateStage::HireDecision, $this->cand('Farah Aziz')->stage);
        $this->assertSame('Withdrawn', $this->cand('Farah Aziz')->offer->status);

        $this->makeOffer();
        $this->show('Farah Aziz')->call('askDecline')->set('dReason', ' ')->call('declineOffer')->assertHasErrors('dReason');
        $this->show('Farah Aziz')->call('askDecline')->set('dReason', 'Took another job')->call('declineOffer')->assertHasNoErrors();
        $c = $this->cand('Farah Aziz');
        $this->assertSame(CandidateStage::Rejected, $c->stage);
        $this->assertSame('Offer declined: Took another job', $c->reject_reason);
        $this->assertSame('Declined', $c->offer->status);
    }

    public function test_the_offer_end_date_cannot_pass_the_start_date_and_hiring_without_an_offer_still_works(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $this->signInAs('Ellie');
        $this->makeOffer('Farah Aziz', ['start' => today()->addDays(5)->format('Y-m-d'), 'valid' => today()->addDays(9)->format('Y-m-d')])->assertHasErrors('hValid');
        $this->assertSame(CandidateStage::HireDecision, $this->cand('Farah Aziz')->stage);
        $this->hire('Farah Aziz')->assertHasNoErrors();                          // the old direct route is still there
        $this->assertSame(CandidateStage::Hired, $this->cand('Farah Aziz')->stage);
    }

    public function test_an_offer_that_ran_out_is_raised_for_follow_up(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $this->signInAs('Ellie');
        $this->makeOffer();
        $this->cand('Farah Aziz')->offer->update(['valid_until' => today()->subDay()]);
        $items = \App\Support\Approvals::for($this->emp('Ellie'))->where('kind', 'Offer')->filter(fn ($i) => str_starts_with($i['key'], 'offerlate'));
        $this->assertCount(1, $items);
    }

    public function test_hiring_on_probation_creates_the_employee_the_checklist_and_closes_the_candidate(): void
    {
        $this->signInAs('Ellie');
        $start = today()->addDays(10);

        $this->hire('Farah Aziz', ['team' => 'Alpha', 'start' => $start->format('Y-m-d')])->assertHasNoErrors()->assertRedirect(route('onboarding', ['focus' => 'LN-052', 'new' => 1]));

        $e = $this->emp('Farah Aziz');
        $this->assertSame('LN-052', $e->code);
        $this->assertSame(Level::Junior2, $e->level);                       // the opening's level
        $this->assertSame(EmploymentStatus::Probation, $e->status);
        $this->assertSame(3, $e->probation_months);
        $this->assertSame($start->copy()->addMonths(3)->format('Y-m-d'), $e->period_end->format('Y-m-d'));
        $this->assertSame('Back End', $e->department->name);
        $this->assertSame('Alpha', $e->team);
        $this->assertSame('Gan Siong Yi', $e->manager->name);               // the opening's manager
        $this->assertSame('farah.aziz@mail.example', $e->personal_email);
        $this->assertNull($e->work_email);                                  // assigned later with the laptop and accounts
        $this->assertSame(450000, $e->salary_sen);
        $this->assertSame('2000-06-12', $e->date_of_birth->format('Y-m-d')); // from the IC
        $this->assertSame('000612-08-0144', $e->id_number);

        $this->assertSame(7, $e->onboarding->tasks()->count());
        $this->assertSame('Open', $e->onboarding->status);
        $c = $this->cand('Farah Aziz');
        $this->assertSame(CandidateStage::Hired, $c->stage);
        $this->assertSame($e->id, $c->employee_id);
        $this->assertTrue(AuditLog::where('action', 'Hire Decision')->where('employee_id', $e->id)->exists());
        $this->assertTrue($e->history()->where('kind', 'hire')->exists());
    }

    public function test_hiring_an_intern_uses_the_internship_length(): void
    {
        $this->signInAs('Ellie');

        $this->hire('Priya Nair', ['kind' => 'Intern', 'months' => '6', 'salary' => '1300']);

        $e = $this->emp('Priya Nair');
        $this->assertSame(Level::Intern, $e->level);
        $this->assertSame(EmploymentStatus::Intern, $e->status);
        $this->assertSame(6, $e->intern_months);
        $this->assertNull($e->probation_months);
        $this->assertSame($e->joined_on->copy()->addMonths(6)->format('Y-m-d'), $e->period_end->format('Y-m-d'));
    }

    public function test_an_opening_is_filled_when_its_headcount_is_reached(): void
    {
        $this->signInAs('Ellie');
        $o = $this->cand('Priya Nair')->opening;          // Customer Service Executive, headcount 1
        $this->assertSame('Open', $o->status);

        $this->hire('Priya Nair', ['kind' => 'Intern', 'months' => '3']);

        $this->assertSame('Filled', $o->fresh()->status);
    }

    public function test_the_hire_decision_is_checked(): void
    {
        $this->signInAs('Ellie');

        $this->hire('Farah Aziz', ['salary' => 'e2332'])->assertHasErrors('hSalary');
        $this->hire('Farah Aziz', ['salary' => '0'])->assertHasErrors('hSalary');
        $this->hire('Farah Aziz', ['start' => today()->subDay()->format('Y-m-d')])->assertHasErrors('hStart');
        $this->hire('Farah Aziz', ['kind' => 'Intern', 'months' => '4'])->assertHasErrors('hMonths');
        $this->assertSame(CandidateStage::HireDecision, $this->cand('Farah Aziz')->stage);
        $this->assertSame(51, Employee::count());
    }

    public function test_only_a_candidate_at_the_hire_decision_stage_can_be_hired(): void
    {
        $this->signInAs('Ellie');

        $this->show('Daniel Tan')->call('openHire')->assertForbidden();
        $this->show('Sarah Lim')->call('openHire')->assertForbidden();
    }

    public function test_a_candidate_cannot_be_hired_twice(): void
    {
        $this->signInAs('Ellie');
        $this->hire('Farah Aziz');

        $this->show('Farah Aziz')->call('openHire')->assertForbidden();
        $this->assertSame(52, Employee::count());
    }

    public function test_hr_gm_ceo_and_the_head_of_that_department_can_hire_but_nobody_else(): void
    {
        $this->signInAs('Gan Siong Yi');   // Back End Head, Farah Aziz applied to Back End
        $this->hire('Farah Aziz')->assertHasNoErrors();

        $this->signInAs('Gan Siong Yi');   // not the Customer Service Head
        $this->show('Priya Nair')->assertForbidden();

        $this->signInAs('Angie');          // Customer Service Head
        $this->hire('Priya Nair', ['kind' => 'Intern', 'months' => '3'])->assertHasNoErrors();

        $this->signInAs('Rex');
        $this->show('Kelvin Lee')->assertForbidden();
    }

    public function test_a_second_employee_gets_the_next_code(): void
    {
        $this->signInAs('Ellie');
        $this->hire('Farah Aziz');
        $this->show('Kelvin Lee')->call('toHireDecision');
        $this->hire('Kelvin Lee');

        $this->assertSame('LN-053', $this->emp('Kelvin Lee')->code);
    }

    // ---- onboarding ----

    public function test_hr_ticks_tasks_and_the_onboarding_completes_by_itself(): void
    {
        $this->signInAs('Ellie');
        $this->hire('Farah Aziz');
        $onb = $this->emp('Farah Aziz')->onboarding;

        $page = Livewire::test(OnboardingIndex::class);
        foreach ($onb->tasks as $t) {
            if ($t->key === 'form_signed') {
                $page->call('toggle', $t->id);   // ticks itself when the form is saved, not by hand
                $this->assertNull($t->fresh()->done_at);
                $t->update(['done_at' => now(), 'done_by' => $this->emp('Ellie')->id]);

                continue;
            }
            if ($t->key === 'form_sent') {
                $this->assertNotNull($t->fresh()->done_at, 'the link was sent when the candidate was hired');

                continue;
            }
            $page->call('toggle', $t->id);
        }
        $onb->fresh()->refreshStatus();
        $this->assertSame('Completed', $onb->fresh()->status);
        $this->assertNotNull($onb->fresh()->completed_at);
        $this->assertTrue(AuditLog::where('action', 'Onboarding Completed')->exists());
        $this->assertSame(6, AuditLog::where('action', 'Onboarding Task Done')->count());

        $page->call('toggle', $onb->tasks->first()->id);   // un-tick one: reopens
        $this->assertSame('Open', $onb->fresh()->status);
    }

    public function test_only_hr_can_tick_onboarding_tasks(): void
    {
        $task = $this->emp('Catherine')->onboarding->tasks->firstWhere('done_at', null);

        $this->signInAs('Leon Ong');
        Livewire::test(OnboardingIndex::class)->call('toggle', $task->id)->assertForbidden();

        $this->signInAs('Angie');   // a Head can see, not tick
        Livewire::test(OnboardingIndex::class)->assertOk()->call('toggle', $task->id)->assertForbidden();
        $this->assertNull($task->fresh()->done_at);
    }

    public function test_a_head_sees_onboarding_for_their_own_department_only(): void
    {
        $this->signInAs('Angie');   // Customer Service: Catherine and Ronnie are there, Oswald is WordPress

        $open = Livewire::test(OnboardingIndex::class)->viewData('open');
        $this->assertSame(['Catherine'], $open->map(fn ($o) => $o->employee->name)->all());
    }

    public function test_a_passed_result_goes_to_reviewing_and_a_manager_can_invite_more_people(): void
    {
        $this->signInAs('Ellie');
        $iv = $this->cand('Daniel Tan')->interviews->first();
        $outsider = (string) $this->emp('Angie')->id;   // Customer Service, not Back End
        $this->show('Daniel Tan')->call('openInvite', $iv->id)->set('iWho', [$outsider])->call('saveInvite')->assertHasErrors('iWho');
        $chris = (string) $this->emp('Chris')->id;
        $this->show('Daniel Tan')->call('openInvite', $iv->id)->set('iWho', [$chris])->call('saveInvite')->assertHasNoErrors();
        $this->assertTrue($iv->fresh()->interviewers->contains('id', (int) $chris));
        $this->assertTrue($iv->fresh()->interviewers->count() > 1, 'the people already invited stay');
        $this->show('Daniel Tan')->call('openInvite', $iv->id)->set('iWho', [])->call('saveInvite')->assertHasErrors('iWho');

        $this->show('Daniel Tan')->call('openResult', $iv->id)->set('rResult', 'Passed')->call('saveResult')->assertHasNoErrors();
        $this->assertSame(CandidateStage::Reviewing, $this->cand('Daniel Tan')->stage);
        $this->show('Daniel Tan')->call('openInvite', $iv->id)->assertForbidden();   // the interview is over
        $this->show('Daniel Tan')->call('toHireDecision')->assertHasNoErrors();
        $this->assertSame(CandidateStage::HireDecision, $this->cand('Daniel Tan')->stage);
    }

    public function test_the_second_interview_only_shows_once_it_is_booked(): void
    {
        $this->signInAs('Ellie');
        $c = $this->show('Daniel Tan');
        $labels = collect($c->viewData('steps'))->pluck('label')->all();
        $this->assertNotContains('Interview 2', $labels);
        $this->assertContains('Reviewing', $labels);
    }

    public function test_the_invite_list_can_be_searched_and_a_picked_person_removed(): void
    {
        $this->signInAs('Ellie');
        $iv = $this->cand('Daniel Tan')->interviews->first();
        $chris = (string) $this->emp('Chris')->id;
        $c = $this->show('Daniel Tan')->call('openInvite', $iv->id)->set('iSearch', 'chri')->assertSee('Chris')->assertDontSee('Adam Koh');
        $c->set('iWho', [$chris])->assertSee("Remove Chris");
        $this->assertStringContainsString('wire:model.live="iWho"', $c->html(), 'ticking shows the person straight away');
        $c->call('removeInvitee', $chris)->assertSet('iWho', []);
    }

    public function test_the_hire_button_opens_the_form_and_the_type_follows_the_opening(): void
    {
        $this->signInAs('Ellie');
        $c = $this->show('Kelvin Lee')->call('openHireNow')->assertHasNoErrors();
        $this->assertSame(CandidateStage::HireDecision, $this->cand('Kelvin Lee')->stage);
        $c->assertSet('modal', 'hire')->assertSet('hKind', 'Probation');

        $this->cand('Priya Nair')->opening->update(['level' => 'Intern']);   // a different opening from Kelvin's
        $this->show('Priya Nair')->call('openHire')->assertSet('hKind', 'Intern');
        // the type cannot be changed from the form: a non-intern opening always hires on probation
        $this->show('Kelvin Lee')->call('openHire')->set('hKind', 'Intern')->set('hStart', today()->addDays(10)->format('Y-m-d'))->set('hSalary', '2000')->call('saveHire');
        $this->assertSame(\App\Enums\EmploymentStatus::Probation, Employee::where('name', 'Kelvin Lee')->first()->status);
    }

    public function test_the_hire_form_offers_the_departments_teams_and_can_start_a_new_one(): void
    {
        $this->signInAs('Ellie');
        $dept = $this->cand('Kelvin Lee')->opening->department;
        Employee::where('department_id', $dept->id)->limit(2)->update(['team' => 'Platform']);
        $c = $this->show('Kelvin Lee')->call('openHireNow');
        $this->assertSame(['Platform'], $c->viewData('deptTeams')->all());
        $c->set('hTeam', 'Platform')->set('hStart', today()->addDays(10)->format('Y-m-d'))->set('hSalary', '3000')->call('saveHire')->assertHasNoErrors();
        $this->assertSame('Platform', Employee::where('name', 'Kelvin Lee')->value('team'));

        $d = $this->show('Farah Aziz')->call('openHireNow');
        $d->set('hTeam', '__new')->set('hStart', today()->addDays(10)->format('Y-m-d'))->set('hSalary', '3000')->call('saveHire')->assertHasErrors('hTeamNew');
        $d->set('hTeamNew', 'Payments')->call('saveHire')->assertHasNoErrors();
        $this->assertSame('Payments', Employee::where('name', 'Farah Aziz')->value('team'));
    }
}
