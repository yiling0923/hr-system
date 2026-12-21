<?php

namespace Tests\Feature;

use App\Enums\CandidateStage;
use App\Livewire\Recruitment\CandidateForm;
use App\Livewire\Recruitment\CandidateShow;
use App\Livewire\Recruitment\Index;
use App\Models\AuditLog;
use App\Models\Candidate;
use App\Models\Department;
use App\Models\Employee;
use App\Models\JobOpening;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class RecruitmentTest extends TestCase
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

    // ---- who sees recruitment ----

    public function test_staff_cannot_open_recruitment(): void
    {
        $this->signInAs('Rex');

        $this->get('/recruitment')->assertForbidden();
        $this->get('/onboarding')->assertForbidden();
        $this->get(route('candidates.show', $this->cand('Sarah Lim')))->assertForbidden();
    }

    public function test_hr_sees_all_candidates_and_a_head_only_their_departments(): void
    {
        $this->signInAs('Ellie');
        $this->assertCount(7, Livewire::test(Index::class)->set('view', 'all')->viewData('rows'));

        $this->signInAs('Gan Siong Yi'); // Back End
        $rows = Livewire::test(Index::class)->set('view', 'all')->viewData('rows');
        $this->assertTrue($rows->every(fn ($c) => $c->opening->department->code === 'BE'));
        $this->assertCount(4, $rows);
    }

    public function test_a_head_cannot_open_another_departments_candidate(): void
    {
        $this->signInAs('Gan Siong Yi');

        $this->get(route('candidates.show', $this->cand('Daniel Tan')))->assertOk();
        $this->get(route('candidates.show', $this->cand('Sarah Lim')))->assertForbidden(); // Customer Service
    }

    public function test_an_interviewer_sees_the_candidate_but_not_the_ic_or_salary(): void
    {
        $rex = $this->signInAs('Rex'); // interviewer of Daniel Tan

        $this->get(route('candidates.show', $this->cand('Daniel Tan')))->assertOk()->assertDontSee('950730-14-5231')->assertSee('masked')->assertSee('Hidden for interviewers');
        $this->assertTrue($rex->isInterviewerFor($this->cand('Daniel Tan')));
        $this->assertFalse($rex->canManageCandidate($this->cand('Daniel Tan')));
    }

    public function test_resume_download_follows_the_same_access_and_is_audited(): void
    {
        $c = $this->cand('Daniel Tan');

        $this->signInAs('Ellie');
        $this->get(route('candidates.resume', $c))->assertOk();
        $this->assertTrue(AuditLog::where('action', 'Resume Opened')->exists());

        $this->signInAs('Gary'); // not involved
        $this->get(route('candidates.resume', $c))->assertForbidden();
    }

    // ---- openings ----

    public function test_hr_raises_an_opening_and_only_the_gm_or_ceo_approves_it(): void
    {
        $this->signInAs('Ellie');
        $be = Department::where('code', 'BE')->first();
        Livewire::test(Index::class)->call('newOpening')->set('oTitle', 'QA Engineer')->set('oDept', (string) $be->id)->set('oLevel', 'Junior 1')->call('saveOpening')->assertHasNoErrors();
        $o = JobOpening::where('title', 'QA Engineer')->first();
        $this->assertSame('Pending approval', $o->status);

        Livewire::test(Index::class)->call('approveOpening', $o->id)->assertForbidden();   // HR cannot approve

        $this->signInAs('Leon Ong');
        Livewire::test(Index::class)->call('approveOpening', $o->id);
        $this->assertSame('Open', $o->fresh()->status);
        $this->assertTrue(AuditLog::where('action', 'Opening Approved')->exists());

        $this->signInAs('Ah Fa');
        $o2 = JobOpening::create(['code' => 'JOB-099', 'title' => 'X', 'department_id' => $be->id, 'level' => 'Junior 1', 'headcount' => 1, 'status' => 'Pending approval']);
        Livewire::test(Index::class)->call('approveOpening', $o2->id);
        $this->assertSame('Open', $o2->fresh()->status);
    }

    public function test_a_head_can_raise_openings_only_for_their_own_department(): void
    {
        $this->signInAs('Gan Siong Yi');
        $fe = Department::where('code', 'FE')->first();

        Livewire::test(Index::class)->call('newOpening')->set('oTitle', 'Tester')->set('oDept', (string) $fe->id)->set('oLevel', 'Junior 1')->call('saveOpening')->assertForbidden();
        $this->assertSame(0, JobOpening::where('title', 'Tester')->count());

        Livewire::test(Index::class)->call('newOpening')->set('oTitle', 'Tester')->set('oLevel', 'Junior 1')->call('saveOpening')->assertHasNoErrors();
        $this->assertSame(Department::where('code', 'BE')->value('id'), JobOpening::where('title', 'Tester')->first()->department_id);
    }

    public function test_rejecting_an_opening_needs_a_reason(): void
    {
        $o = JobOpening::where('status', 'Pending approval')->first();
        $this->signInAs('Leon Ong');

        Livewire::test(Index::class)->call('askRejectOpening', $o->id)->call('rejectOpening')->assertHasErrors('rejectNote');
        Livewire::test(Index::class)->call('askRejectOpening', $o->id)->set('rejectNote', 'No budget')->call('rejectOpening')->assertHasNoErrors();
        $this->assertSame('Rejected', $o->fresh()->status);
    }

    public function test_staff_cannot_raise_openings(): void
    {
        $this->signInAs('Gary');
        Livewire::test(Index::class)->assertForbidden();
    }

    // ---- candidate form ----

    private function fillCandidate($page, array $over = [])
    {
        return $page->set('name', $over['name'] ?? 'Aiman Hakim')->set('id_number', $over['id_number'] ?? '960505105577')->set('email', $over['email'] ?? 'aiman@mail.example')
            ->set('phone', $over['phone'] ?? '0123456789')->set('referred_by', (string) \App\Models\Employee::where('name', 'Rex')->value('id'))->set('job_opening_id', (string) ($over['job'] ?? JobOpening::where('status', 'Open')->first()->id));
    }

    public function test_a_candidate_is_added_with_a_resume_and_tidied_values_and_returns_to_the_list(): void
    {
        $this->signInAs('Ellie');
        $page = $this->fillCandidate(Livewire::test(CandidateForm::class))->set('resume', UploadedFile::fake()->create('cv.pdf', 200, 'application/pdf'));

        $page->call('save')->assertHasNoErrors()->assertRedirect(route('recruitment'));

        $c = $this->cand('Aiman Hakim');
        $this->assertSame('960505-10-5577', $c->id_number);
        $this->assertSame('012-3456789', $c->phone);
        $this->assertSame(CandidateStage::Applied, $c->stage);
        Storage::disk('local')->assertExists($c->resume_path);
        $this->assertTrue(AuditLog::where('action', 'Candidate Added')->exists());
        $this->assertSame($c->code, Livewire::test(Index::class)->set('view', 'all')->viewData('rows')->first()->code, 'the newest candidate is on top');
    }

    public function test_bad_details_and_a_missing_resume_are_refused(): void
    {
        $this->signInAs('Ellie');

        $this->fillCandidate(Livewire::test(CandidateForm::class), ['name' => 'Aiman 3', 'id_number' => 'ewfwef', 'email' => 'fwefwe', 'phone' => 'abc'])
            ->call('save')->assertHasErrors(['name', 'id_number', 'email', 'phone', 'resume']);
        $this->assertSame(7, Candidate::count());

        $this->fillCandidate(Livewire::test(CandidateForm::class))->set('resume', UploadedFile::fake()->create('cv.exe', 10, 'application/x-msdownload'))
            ->call('save')->assertHasErrors('resume');
    }

    public function test_duplicate_e_mail_and_duplicate_ic_are_refused(): void
    {
        $this->signInAs('Ellie');
        $file = fn () => UploadedFile::fake()->create('cv.pdf', 50, 'application/pdf');

        $this->fillCandidate(Livewire::test(CandidateForm::class), ['email' => 'daniel.tan@mail.example'])->set('resume', $file())->call('save')->assertHasErrors('email');
        $this->fillCandidate(Livewire::test(CandidateForm::class), ['id_number' => '950730-14-5231'])->set('resume', $file())->call('save')->assertHasErrors('id_number');   // a candidate
        $this->fillCandidate(Livewire::test(CandidateForm::class), ['id_number' => '930328-02-3325'])->set('resume', $file())->call('save')->assertHasErrors('id_number');   // Rex, an employee
    }

    public function test_a_passport_candidate_is_accepted(): void
    {
        $this->signInAs('Ellie');

        $this->fillCandidate(Livewire::test(CandidateForm::class), ['id_number' => 'tr 1234567'])->set('id_type', 'passport')->set('nationality', 'Japanese')
            ->set('resume', UploadedFile::fake()->create('cv.pdf', 50, 'application/pdf'))->call('save')->assertHasNoErrors();

        $c = $this->cand('Aiman Hakim');
        $this->assertSame('TR1234567', $c->id_number);
        $this->assertSame('passport', $c->id_type);
    }

    public function test_a_head_can_only_add_candidates_to_their_own_departments_openings(): void
    {
        $this->signInAs('Gan Siong Yi');
        $cs = JobOpening::where('status', 'Open')->whereHas('department', fn ($d) => $d->where('code', 'CS'))->first();

        $this->fillCandidate(Livewire::test(CandidateForm::class), ['job' => $cs->id])->set('resume', UploadedFile::fake()->create('cv.pdf', 50, 'application/pdf'))
            ->call('save')->assertHasErrors('job_opening_id');
    }

    public function test_editing_a_candidate_is_audited_and_can_keep_the_old_resume(): void
    {
        $this->signInAs('Ellie');
        $c = $this->cand('Sarah Lim');

        Livewire::test(CandidateForm::class, ['candidate' => $c])->set('phone', '017-1112222')->set('source', 'Agency')->call('save')->assertHasNoErrors();

        $c->refresh();
        $this->assertSame('017-1112222', $c->phone);
        $this->assertSame('Agency', $c->source);
        $this->assertSame('sarah-lim-cv.pdf', $c->resume_name);
        $this->assertStringContainsString('phone', AuditLog::where('action', 'Candidate Edited')->first()->detail);
    }

    public function test_the_edit_page_is_for_people_who_manage_the_candidate(): void
    {
        $this->signInAs('Rex'); // interviewer only
        $this->get(route('candidates.edit', $this->cand('Daniel Tan')))->assertForbidden();
    }

    public function test_a_referral_candidate_needs_to_say_who_referred_them(): void
    {
        $this->signInAs('Ellie');
        $f = fn () => $this->fillCandidate(Livewire::test(CandidateForm::class))->set('resume', UploadedFile::fake()->create('cv.pdf', 50, 'application/pdf'));

        $f()->set('source', 'Referral')->set('referred_by', '')->call('save')->assertHasErrors('referred_by');
        $f()->set('source', 'Job board')->set('referred_by', '')->call('save')->assertHasNoErrors();
        $this->assertNull($this->cand('Aiman Hakim')->referred_by);
    }

    public function test_the_referrer_is_saved_and_shown(): void
    {
        $this->signInAs('Ellie');
        $rex = \App\Models\Employee::where('name', 'Rex')->firstOrFail();
        $page = $this->fillCandidate(Livewire::test(CandidateForm::class))->set('resume', UploadedFile::fake()->create('cv.pdf', 50, 'application/pdf'));
        $page->set('source', 'Referral')->set('referred_by', (string) $rex->id)->call('save')->assertHasNoErrors();
        $c = $this->cand('Aiman Hakim');
        $this->assertSame($rex->id, $c->referred_by);
        $this->get(route('candidates.show', $c))->assertOk()->assertSee('referred by')->assertSee('Rex');
    }

    public function test_a_new_opening_can_be_for_an_intern_and_reports_to_the_head_or_the_gm(): void
    {
        $this->signInAs('Ellie');
        $back = \App\Models\Department::where('name', 'Back End')->firstOrFail();
        $head = \App\Models\Employee::findOrFail($back->head_employee_id);
        $page = Livewire::test(Index::class)->call('newOpening')->set('oDept', (string) $back->id);
        $page->assertSet('oManager', (string) $head->id);

        $noHead = \App\Models\Department::whereNull('head_employee_id')->firstOrFail();
        $gm = \App\Models\Employee::where('level', \App\Enums\Level::Gm->value)->firstOrFail();
        $page->set('oDept', (string) $noHead->id)->assertSet('oManager', (string) $gm->id);

        $page->set('oTitle', 'Marketing Intern')->set('oLevel', 'Intern')->call('saveOpening')->assertHasNoErrors();
        $o = JobOpening::where('title', 'Marketing Intern')->firstOrFail();
        $this->assertSame('Intern', $o->level);
        $this->assertSame($gm->id, $o->manager_id);
    }

    public function test_reports_to_only_lists_the_chosen_departments_people(): void
    {
        $this->signInAs('Ellie');
        $back = Department::where('name', 'Back End')->firstOrFail();
        $c = Livewire::test(Index::class)->call('newOpening')->set('oDept', (string) $back->id);
        $names = $c->viewData('managers')->pluck('name');
        $this->assertTrue($c->viewData('managers')->every(fn ($e) => $e->department_id === $back->id), 'only Back End people');
        $this->assertContains(Employee::find($back->head_employee_id)->name, $names->all());
        $this->assertNotContains('Leon Ong', $names->all(), 'the GM only appears when the department has no Head');
        $this->assertCount(0, Livewire::test(Index::class)->call('newOpening')->viewData('managers'), 'nothing until a department is chosen');
    }
}
