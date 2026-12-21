<?php

namespace Tests\Feature;

use App\Livewire\People\InformationForm;
use App\Livewire\People\Show;
use App\Models\AuditLog;
use App\Models\Employee;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class InformationFormTest extends TestCase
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

    private function fill($page, array $over = [])
    {
        $data = $over + [
            'address' => '12 Jalan Ampang, Kuala Lumpur', 'date_of_birth' => '1999-05-05', 'emergency_name' => 'Lim Mei Ling', 'emergency_phone' => '0123456789',
            'epf_no' => '12345678', 'tax_no' => 'SG1234567890', 'bank' => 'Maybank', 'bank_account' => '1131125686',
        ];
        foreach ($data as $k => $v) {
            $page->set($k, $v);
        }

        return $page;
    }

    private function scan(): UploadedFile
    {
        return UploadedFile::fake()->create('signed.pdf', 120, 'application/pdf');
    }

    public function test_only_hr_can_open_the_form(): void
    {
        $e = $this->emp('Ronnie');
        foreach (['Leon Ong', 'Ah Fa', 'Angie', 'Rex'] as $name) {
            $this->signInAs($name);
            $this->get(route('people.information', $e))->assertForbidden();
        }
        $this->signInAs('Ellie');
        $this->get(route('people.information', $e))->assertOk();
    }

    public function test_saving_keeps_everything_and_ticks_the_onboarding_tasks(): void
    {
        $this->signInAs('Ellie');
        $e = $this->emp('Catherine');   // onboarding: 3 of 7 done, "form sent" is done, "form signed" is not
        $this->assertNull($e->onboarding->tasks()->where('key', 'form_signed')->value('done_at'));

        $page = $this->fill(Livewire::test(InformationForm::class, ['employee' => $e]))->set('form', $this->scan())
            ->set('jobs.0.employer', 'Acme Sdn Bhd')->set('jobs.0.start_pay', '2500')->set('jobs.0.phone', '03-12345678')
            ->set('references.0.name', 'Tan Wei Ming')->set('references.0.email', 'WM@Mail.Example')
            ->set('edu.0.school', 'UM')->set('edu.0.from', '2018-09')->set('edu.0.to', '2022-06');
        $page->call('save')->assertHasNoErrors()->assertRedirect(route('people.show', ['employee' => 'LN-050', 'tab' => 'app']));

        $e->refresh();
        $d = $e->details;
        $this->assertSame('12 Jalan Ampang, Kuala Lumpur', $d->address);
        $this->assertSame('012-3456789', $d->emergency_phone);
        $this->assertSame('1999-05-05', $e->date_of_birth->format('Y-m-d'));
        $this->assertSame('1131125686', $d->bank_account);
        $this->assertSame('12345678', $d->epf_no);
        Storage::disk('local')->assertExists($d->form_path);
        $this->assertSame(250000, $e->previousJobs->first()->start_pay_sen);
        $this->assertSame('wm@mail.example', $e->references->first()->email);
        $this->assertSame('UM', $e->education->first()->school);
        $this->assertNotNull($e->onboarding->tasks()->where('key', 'form_signed')->value('done_at'));
        $this->assertTrue(AuditLog::where('action', 'Information Form Saved')->exists());
    }

    public function test_rows_start_with_one_and_can_be_added_or_removed(): void
    {
        $this->signInAs('Ellie');
        $e = $this->emp('Catherine');
        $page = Livewire::test(InformationForm::class, ['employee' => $e]);
        $this->assertCount(1, $page->get('edu'));
        $this->assertCount(1, $page->get('jobs'));
        $this->assertCount(1, $page->get('references'));
        $this->assertCount(0, $page->get('emergency_more'));
        $page->call('addEdu')->call('addJob')->call('addRef')->call('addContact');
        $this->assertCount(2, $page->get('edu'));
        $this->assertCount(2, $page->get('jobs'));
        $this->assertCount(2, $page->get('references'));
        $this->assertCount(1, $page->get('emergency_more'));
        $page->call('removeEdu', 0)->call('removeEdu', 0)->call('removeJob', 0);
        $this->assertCount(0, $page->get('edu'));
        $this->assertCount(1, $page->get('jobs'));
    }

    public function test_saves_many_rows_extra_contact_account_name_and_photo(): void
    {
        $this->signInAs('Ellie');
        $e = $this->emp('Catherine');
        $page = $this->fill(Livewire::test(InformationForm::class, ['employee' => $e]))->set('form', $this->scan())
            ->set('edu.0.school', 'SMK Bukit')->set('edu.0.kind', 'secondary')
            ->call('addEdu')->set('edu.1.school', 'UM')->set('edu.1.kind', 'college')
            ->set('bank_account_name', 'CATHERINE TAN MEI LING')
            ->call('addContact')->set('emergency_more.0.name', 'Tan Ah Kow')->set('emergency_more.0.phone', '0198765432')
            ->set('photo', UploadedFile::fake()->image('me.jpg', 200, 200));
        $page->call('save')->assertHasNoErrors();
        $e->refresh();
        $this->assertCount(2, $e->education);
        $this->assertSame('CATHERINE TAN MEI LING', $e->details->bank_account_name);
        $this->assertSame('Tan Ah Kow', $e->details->emergency_extra[0]['name']);
        $this->assertNotNull($e->photo_path);
        $this->get(route('people.photo', $e->code))->assertOk();
        $this->signInAs('Rex');
        $this->get(route('people.photo', $e->code))->assertOk();
    }

    public function test_bank_epf_tax_and_ic_numbers_are_encrypted_in_the_database(): void
    {
        $this->signInAs('Ellie');
        $e = $this->emp('Catherine');
        $this->fill(Livewire::test(InformationForm::class, ['employee' => $e]))->set('form', $this->scan())->call('save')->assertHasNoErrors();

        $row = (array) \DB::table('employee_details')->where('employee_id', $e->id)->first();
        foreach (['epf_no', 'tax_no', 'bank_account'] as $col) {
            $this->assertNotEmpty($row[$col]);
            $this->assertStringNotContainsString('1131125686', $row[$col]);
            $this->assertStringNotContainsString('12345678', $row[$col]);
        }
    }

    public function test_the_required_fields_the_signed_scan_and_formats_are_checked(): void
    {
        $this->signInAs('Ellie');
        $e = $this->emp('Catherine');

        Livewire::test(InformationForm::class, ['employee' => $e])->set('date_of_birth', '')->call('save')
            ->assertHasErrors(['address', 'date_of_birth', 'emergency_name', 'emergency_phone', 'epf_no', 'tax_no', 'bank_account', 'form']);

        $this->fill(Livewire::test(InformationForm::class, ['employee' => $e]), ['emergency_phone' => 'abc', 'bank_account' => '12ab', 'epf_no' => 'x', 'emergency_name' => 'Mei 3'])
            ->set('form', $this->scan())->call('save')->assertHasErrors(['emergency_phone', 'bank_account', 'epf_no', 'emergency_name']);

        $this->assertNull($e->fresh()->details);
    }

    public function test_epf_and_tax_can_be_marked_not_yet_registered(): void
    {
        $this->signInAs('Ellie');
        $e = $this->emp('Catherine');

        $this->fill(Livewire::test(InformationForm::class, ['employee' => $e]), ['epf_no' => '', 'tax_no' => ''])->set('epf_pending', true)->set('tax_pending', true)
            ->set('form', $this->scan())->call('save')->assertHasNoErrors();

        $d = $e->fresh()->details;
        $this->assertTrue($d->epf_pending);
        $this->assertNull($d->epf_no);
    }

    public function test_a_work_permit_needs_a_number_and_a_future_expiry_and_a_conviction_needs_an_explanation(): void
    {
        $this->signInAs('Ellie');
        $e = $this->emp('Catherine');

        $this->fill(Livewire::test(InformationForm::class, ['employee' => $e]))->set('form', $this->scan())->set('work_status', 'Work permit')->set('convicted', 'yes')
            ->call('save')->assertHasErrors(['permit_no', 'permit_expires_on', 'conviction_explanation']);
    }

    public function test_the_scan_must_be_a_pdf_or_image_and_is_not_needed_again_on_edit(): void
    {
        $this->signInAs('Ellie');
        $e = $this->emp('Catherine');

        $this->fill(Livewire::test(InformationForm::class, ['employee' => $e]))->set('form', UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload'))->call('save')->assertHasErrors('form');
        $this->fill(Livewire::test(InformationForm::class, ['employee' => $e]))->set('form', $this->scan())->call('save')->assertHasNoErrors();

        // editing later keeps the scan
        $path = $e->fresh()->details->form_path;
        Livewire::test(InformationForm::class, ['employee' => $e->fresh()])->set('address', '99 New Road')->call('save')->assertHasNoErrors();
        $this->assertSame($path, $e->fresh()->details->form_path);
        $this->assertSame('99 New Road', $e->fresh()->details->address);
        $this->assertTrue(AuditLog::where('action', 'Information Form Updated')->exists());
    }

    public function test_a_passport_holder_gets_their_birth_date_from_the_form(): void
    {
        $this->signInAs('Ellie');
        $e = $this->emp('Catherine');
        $e->update(['id_type' => 'passport', 'id_number' => 'TR1234567', 'date_of_birth' => null]);

        $this->fill(Livewire::test(InformationForm::class, ['employee' => $e->fresh()]), ['date_of_birth' => '1990-02-03'])->set('form', $this->scan())->call('save')->assertHasNoErrors();

        $this->assertSame('1990-02-03', $e->fresh()->date_of_birth->format('Y-m-d'));
    }

    public function test_the_application_tab_and_the_signed_form_download_follow_the_pay_access_rules(): void
    {
        $this->signInAs('Ellie');
        $e = $this->emp('Catherine');
        $this->fill(Livewire::test(InformationForm::class, ['employee' => $e]))->set('form', $this->scan())->call('save');

        Livewire::test(Show::class, ['employee' => $e])->call('setTab', 'app')->assertSee('12 Jalan Ampang')->assertSee('Maybank');
        $this->get(route('people.form', $e))->assertOk();
        $this->assertTrue(AuditLog::where('action', 'Signed Form Downloaded')->exists());

        $this->signInAs('Leon Ong');
        $this->get(route('people.form', $e))->assertOk();                       // the GM may read it
        $this->get(route('people.form', $this->emp('Ah Fa')))->assertForbidden();   // but not the CEO's

        $this->signInAs('Angie');                                               // a Head: no
        $this->get(route('people.form', $e))->assertForbidden();
        Livewire::test(Show::class, ['employee' => $e])->call('setTab', 'app')->assertDontSee('12 Jalan Ampang');
    }

    public function test_the_bank_account_is_masked_on_screen(): void
    {
        $this->signInAs('Ellie');
        $e = $this->emp('Catherine');
        $this->fill(Livewire::test(InformationForm::class, ['employee' => $e]))->set('form', $this->scan())->call('save');

        Livewire::test(Show::class, ['employee' => $e])->call('setTab', 'app')->assertDontSee('1131125686')->assertSee('5686');
    }

    public function test_hr_edits_contact_and_pay_on_the_same_form(): void
    {
        $this->signInAs('Ellie');
        $e = $this->emp('Catherine');
        $page = $this->fill(Livewire::test(InformationForm::class, ['employee' => $e]))->set('form', $this->scan())
            ->set('work_email', 'catherine@ln-worldwide.example')->set('salary', '3456.78')->set('phone', '0123456789');
        $page->call('save')->assertHasNoErrors();

        $e->refresh();
        $this->assertSame('catherine@ln-worldwide.example', $e->work_email);
        $this->assertSame(345678, $e->salary_sen);
        $this->assertSame('012-3456789', $e->phone);
        $this->assertSame('12 Jalan Ampang, Kuala Lumpur', $e->details->address);
        $this->assertTrue(AuditLog::where('action', 'Details Edited')->where('employee_id', $e->id)->exists());
    }
}
