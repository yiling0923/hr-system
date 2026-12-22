<?php

namespace Tests\Feature;

use App\Enums\CandidateStage;
use App\Livewire\Lifecycle\Index as LifecycleIndex;
use App\Livewire\Recruitment\CandidateShow;
use App\Livewire\Recruitment\Index;
use App\Models\Candidate;
use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AreaBMockupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed([\Database\Seeders\DemoCompanySeeder::class, \Database\Seeders\DemoRecruitmentSeeder::class, \Database\Seeders\DemoTimeSeeder::class]);
    }

    private function cand(string $n): Candidate
    {
        return Candidate::where('name', $n)->firstOrFail();
    }

    public function test_a_passed_result_with_a_scorecard_goes_to_reviewing_and_a_second_interview_can_still_be_booked(): void
    {
        $this->signInAs('Ellie');
        $iv = $this->cand('Daniel Tan')->interviews->first();
        Livewire::test(CandidateShow::class, ['candidate' => $this->cand('Daniel Tan')])->call('openResult', $iv->id)->set('rResult', 'Passed')->set('rScores', ['skills' => '5', 'experience' => '5', 'problem' => '5', 'communication' => '5', 'teamwork' => '5'])->set('rCard', 'Solid')->call('saveResult')->assertHasNoErrors();

        $this->assertSame(CandidateStage::Reviewing, $this->cand('Daniel Tan')->stage);
        $this->assertSame(5, $iv->scorecards()->where('employee_id', Employee::where('name', 'Ellie')->value('id'))->value('score'));

        $p = Livewire::test(CandidateShow::class, ['candidate' => $this->cand('Daniel Tan')])->call('openBook')->assertHasNoErrors();
        $p->set('bDate', today()->addDays(3)->format('Y-m-d'))->set('bLink', 'https://meet.example.com/x')->set('bWho', [(string) Employee::where('name', 'Gan Siong Yi')->value('id')])->call('saveBook')->assertHasNoErrors();
        $this->assertSame(CandidateStage::Interview2, $this->cand('Daniel Tan')->stage);
    }

    public function test_an_online_interview_needs_a_link_and_can_be_rescheduled(): void
    {
        $this->signInAs('Ellie');
        $p = Livewire::test(CandidateShow::class, ['candidate' => $this->cand('Sarah Lim')])->call('openBook')
            ->set('bDate', today()->addDays(3)->format('Y-m-d'))->set('bWho', [(string) $this->cand('Sarah Lim')->opening->manager_id])->call('saveBook')->assertHasErrors('bLink');
        $p->set('bMode', 'In person')->call('saveBook')->assertHasNoErrors();

        $iv = $this->cand('Sarah Lim')->interviews->first();
        Livewire::test(CandidateShow::class, ['candidate' => $this->cand('Sarah Lim')])->call('openEditIv', $iv->id)->set('eDate', today()->addDays(5)->format('Y-m-d'))->set('ePlace', 'Room 2')->call('saveEditIv')->assertHasNoErrors();
        $this->assertSame('Room 2', $iv->fresh()->place);
        $this->assertSame(today()->addDays(5)->format('Y-m-d'), $iv->fresh()->starts_at->format('Y-m-d'));
    }

    public function test_hire_lets_you_choose_level_and_period(): void
    {
        $this->signInAs('Ellie');
        Livewire::test(CandidateShow::class, ['candidate' => $this->cand('Farah Aziz')])->call('openHire', 'Probation')
            ->set('hLevel', 'Senior 1')->set('hMonths', '5')->set('hSalary', '4000')->call('saveHire')->assertHasNoErrors();
        $e = Employee::where('name', 'Farah Aziz')->firstOrFail();
        $this->assertSame('Senior 1', $e->level->value);
        $this->assertSame(today()->addDays(14)->addMonths(5)->format('Y-m-d'), $e->period_end->format('Y-m-d'));
    }

    public function test_bulk_reject_and_board_layout(): void
    {
        $this->signInAs('Ellie');
        $c = $this->cand('Sarah Lim');
        Livewire::test(Index::class)->set('layout', 'board')->assertSee('Hire decision')
            ->set('layout', 'list')->set('selected', [(string) $c->id])->call('openBulkReject')->call('bulkReject')->assertHasErrors('bulkReason')
            ->set('bulkReason', 'Not a fit')->call('bulkReject')->assertHasNoErrors();
        $this->assertSame(CandidateStage::Rejected, $c->fresh()->stage);
    }

    public function test_bulk_confirm_on_the_probation_page(): void
    {
        $this->signInAs('Ellie');
        $pro = Employee::where('status', 'Probation')->first();
        Livewire::test(LifecycleIndex::class)->set('selected', [(string) $pro->id])->call('openBulk', 'confirm')->call('bulkRun')->assertHasNoErrors();
        $this->assertSame('Active', $pro->fresh()->status->value);
    }

    public function test_the_drawer_and_the_hired_banner_render(): void
    {
        $this->signInAs('Ellie');
        $c = $this->cand('Daniel Tan');
        Livewire::test(Index::class)->call('peekCandidate', $c->id)->assertSee('Next interview')->set('peekTab', 'iv')->assertSee('Round 1')->set('peekTab', 'doc')->assertSee('Resume / CV');
        $code = Employee::whereHas('onboarding', fn ($q) => $q->where('status', 'Open'))->value('code');
        Livewire::test(\App\Livewire\Onboarding\Index::class)->set('new', $code)->assertSee('step')->set('tab', 'exit')->assertSee('Serving Notice')->assertSee('Ready To Complete');
    }
}
