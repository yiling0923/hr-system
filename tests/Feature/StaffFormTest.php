<?php

namespace Tests\Feature;

use App\Livewire\People\InformationForm as HrForm;
use App\Livewire\Staff\InformationForm as StaffForm;
use App\Models\Employee;
use App\Models\FormSubmission;
use App\Notifications\InformationFormLink;
use App\Support\FormLinks;
use Database\Seeders\DemoCompanySeeder;
use Database\Seeders\DemoRecruitmentSeeder;
use Database\Seeders\DemoTimeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class StaffFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed([DemoCompanySeeder::class, DemoRecruitmentSeeder::class, DemoTimeSeeder::class]);
    }

    private function emp(string $n): Employee
    {
        return Employee::where('name', $n)->firstOrFail();
    }

    /** Sends the link and returns [submission, token]. */
    private function send(string $who = 'Catherine'): array
    {
        Notification::fake();
        $e = $this->emp($who);
        $e->update(['personal_email' => 'new.hire@example.com']);
        $s = FormLinks::send($this->emp('Ellie'), $e->refresh());
        $token = null;
        Notification::assertSentOnDemand(InformationFormLink::class, function ($n, $channels, $notifiable) use (&$token) {
            $token = basename($n->toMail($notifiable)->actionUrl);

            return true;
        });

        return [$s, $token];
    }

    private function fillIn($c)
    {
        foreach (['address' => '12 Jalan Ampang, Kuala Lumpur', 'date_of_birth' => '1999-05-05', 'emergency_name' => 'Lim Mei Ling', 'emergency_phone' => '0123456789', 'epf_no' => '12345678', 'tax_no' => 'SG1234567890', 'bank' => 'Maybank', 'bank_account' => '1131125686'] as $k => $v) {
            $c->set($k, $v);
        }

        return $c;
    }

    public function test_only_hr_sends_and_a_personal_email_is_needed(): void
    {
        $e = $this->emp('Catherine');
        $e->update(['personal_email' => null]);
        try {
            FormLinks::send($this->emp('Ellie'), $e->refresh());
            $this->fail('expected a refusal');
        } catch (ValidationException $x) {
            $this->assertArrayHasKey('form', $x->errors());
        }
        $e->update(['personal_email' => 'a@b.com']);
        $this->expectException(ValidationException::class);
        FormLinks::send($this->emp('Leon Ong'), $e->refresh());
    }

    public function test_the_link_opens_without_signing_in_and_only_a_hash_is_kept(): void
    {
        [$s, $token] = $this->send();
        $this->assertNotSame($token, $s->token_hash);
        $this->assertSame(hash('sha256', $token), $s->token_hash);
        $this->get('/form/'.$token)->assertOk()->assertSee('Employee Information Form')->assertSee('Catherine');
        $this->get('/form/not-a-real-token')->assertOk()->assertSee('This Link Is Not Valid');
        $this->assertDatabaseHas('audit_logs', ['action' => 'Information Form Link Sent']);
    }

    public function test_draft_then_sign_and_submit(): void
    {
        [$s, $token] = $this->send();
        $c = Livewire::test(StaffForm::class, ['token' => $token]);
        $this->fillIn($c)->call('saveDraft');
        $this->assertSame('Draft', $s->fresh()->status);

        // coming back later: the draft is still there
        Livewire::test(StaffForm::class, ['token' => $token])->assertSet('address', '12 Jalan Ampang, Kuala Lumpur');

        $c = Livewire::test(StaffForm::class, ['token' => $token]);
        $c->call('submit')->assertHasErrors('signed_name');
        $c->set('signed_name', 'Somebody Else')->set('agree', true)->call('submit')->assertHasErrors('signed_name');
        $c->set('signed_name', $s->employee->name)->set('agree', false)->call('submit')->assertHasErrors('agree');
        $c->set('agree', true)->call('submit')->assertHasNoErrors();
        $s->refresh();
        $this->assertSame('Submitted', $s->status);
        $this->assertNotNull($s->signed_at);
        $this->assertSame($s->employee->name, $s->signed_name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'Information Form Submitted']);

        // handed in: read-only now
        $this->get('/form/'.$token)->assertSee('Thank You');
        $this->expectException(ValidationException::class);
        FormLinks::saveDraft($s, ['address' => 'changed']);
    }

    public function test_the_answers_are_checked_like_the_hr_form(): void
    {
        [$s, $token] = $this->send();
        Livewire::test(StaffForm::class, ['token' => $token])->set('signed_name', $s->employee->name)->set('agree', true)->call('submit')
            ->assertHasErrors(['address', 'emergency_name', 'bank_account']);
        $this->assertSame('Sent', $s->fresh()->status);
    }

    public function test_hr_reviews_corrects_and_accepts(): void
    {
        [$s, $token] = $this->send();
        $c = $this->fillIn(Livewire::test(StaffForm::class, ['token' => $token]))->set('signed_name', $s->employee->name)->set('agree', true)->call('submit');
        $e = $s->employee;

        $this->signInAs('Ellie');
        $page = Livewire::test(HrForm::class, ['employee' => $e])->assertSet('address', '12 Jalan Ampang, Kuala Lumpur')->assertSet('submissionId', $s->id);
        $page->set('address', '14 Jalan Ampang, Kuala Lumpur')->call('save')->assertHasNoErrors();   // no scan is needed
        $this->assertSame('Accepted', $s->fresh()->status);
        $this->assertNull($s->fresh()->payload, 'the copy of the answers is dropped');
        $this->assertSame('14 Jalan Ampang, Kuala Lumpur', $e->fresh()->details->address);
        $this->assertStringContainsString('Signed online', $e->fresh()->details->form_name);
        $pdf = Storage::disk('local')->get($e->fresh()->details->form_path);
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringContainsString('EMPLOYEE INFORMATION FORM', $pdf);
        $this->assertStringContainsString('14 Jalan Ampang', $pdf);
        $this->get(route('people.form', $e))->assertOk()->assertHeader('content-disposition');
        $this->assertDatabaseHas('audit_logs', ['action' => 'Information Form Accepted']);
        $this->assertNotNull($e->onboarding->tasks()->where('key', 'form_signed')->value('done_at'));
        $this->get('/form/'.$token)->assertSee('This Link Is Not Valid');
    }

    public function test_staff_can_upload_a_picture_and_hr_acceptance_keeps_it(): void
    {
        [$s, $token] = $this->send();
        $c = $this->fillIn(Livewire::test(StaffForm::class, ['token' => $token]))
            ->set('photo', \Illuminate\Http\UploadedFile::fake()->image('me.png', 200, 200));
        $c->assertHasNoErrors();
        $pending = $c->get('photo_pending');
        Storage::disk('local')->assertExists($pending);
        $c->set('signed_name', $s->employee->name)->set('agree', true)->call('submit');
        $e = $s->employee;

        $this->signInAs('Ellie');
        Livewire::test(HrForm::class, ['employee' => $e])->call('save')->assertHasNoErrors();
        $e->refresh();
        $this->assertNotNull($e->photo_path);
        Storage::disk('local')->assertExists($e->photo_path);
        Storage::disk('local')->assertMissing($pending);
    }

    public function test_a_non_image_picture_is_refused(): void
    {
        [$s, $token] = $this->send();
        Livewire::test(StaffForm::class, ['token' => $token])->set('photo', \Illuminate\Http\UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'))->assertHasErrors('photo');
    }

    public function test_hr_can_copy_a_fresh_link_without_e_mail(): void
    {
        Notification::fake();
        $this->signInAs('Ellie');
        $e = $this->emp('Catherine');
        $e->update(['personal_email' => null]);   // no e-mail needed to copy the link
        Livewire::test(\App\Livewire\Onboarding\Index::class)->call('copyFormLink', $e->id)->assertDispatched('copy-link');
        Notification::assertNothingSent();
        $this->assertSame('Sent', FormLinks::current($e)->status);
    }

    public function test_hr_returns_the_form_with_a_note_and_the_old_link_stops_working(): void
    {
        [$s, $token] = $this->send();
        $this->fillIn(Livewire::test(StaffForm::class, ['token' => $token]))->set('signed_name', $s->employee->name)->set('agree', true)->call('submit');

        $this->signInAs('Ellie');
        Notification::fake();
        Livewire::test(HrForm::class, ['employee' => $s->employee])->call('openReturn')->call('sendBack')->assertHasErrors('returnNote')
            ->set('returnNote', 'Please check the bank account number')->call('sendBack');
        Notification::assertSentOnDemand(InformationFormLink::class);
        $this->assertSame('Cancelled', $s->fresh()->status);
        $new = FormSubmission::where('employee_id', $s->employee_id)->where('status', 'Returned')->first();
        $this->assertNotNull($new);
        $this->assertNotNull($new->payload, 'what they typed is kept so they only fix the problem');
        $this->get('/form/'.$token)->assertSee('This Link Is Not Valid');
    }

    public function test_an_expired_link_does_not_open(): void
    {
        [$s, $token] = $this->send();
        $s->update(['expires_at' => now()->subDay()]);
        $this->get('/form/'.$token)->assertSee('This Link Is Not Valid');
    }
}
