<?php

namespace Tests\Feature;

use App\Livewire\Documents\Index;
use App\Livewire\Documents\Person;
use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Models\Employee;
use Database\Seeders\DemoCompanySeeder;
use Database\Seeders\TemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class DocumentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed([DemoCompanySeeder::class, TemplateSeeder::class]);
    }

    private function emp(string $n): Employee
    {
        return Employee::where('name', $n)->firstOrFail();
    }

    public function test_only_hr_adds_and_files_are_only_added(): void
    {
        $rex = $this->emp('Rex');
        $this->signInAs('Rex');
        Livewire::test(Person::class, ['employee' => $rex])->call('openUpload')->assertForbidden();

        $this->signInAs('Ellie');
        Livewire::test(Person::class, ['employee' => $rex])->call('openUpload')->set('title', 'Contract 2026')->call('save')->assertHasErrors('file')
            ->set('file', UploadedFile::fake()->create('c.pdf', 20, 'application/pdf'))->set('expires', now()->addDays(20)->format('Y-m-d'))->call('save')->assertHasNoErrors();
        $d = Document::first();
        $this->assertSame('Contract 2026', $d->title);
        $this->assertSame('soon', $d->expiry());
        $this->assertDatabaseHas('audit_logs', ['action' => 'Document Added']);
        $this->get(route('documents.file', $d))->assertOk();
    }

    public function test_who_can_see_whose_documents(): void
    {
        $rex = $this->emp('Rex');
        $this->signInAs('Ellie');
        Livewire::test(Person::class, ['employee' => $rex])->call('openUpload')->set('title', 'ID')->set('type', 'ID Copy')->set('file', UploadedFile::fake()->create('i.pdf', 5))->call('save');
        $doc = Document::first();

        $this->signInAs('Rex');
        $this->get(route('documents.file', $doc))->assertOk();                          // their own
        $this->signInAs('Wilson Chia');
        $this->get(route('documents.file', $doc))->assertForbidden();                   // a colleague
        $this->get(route('documents.person', $rex))->assertForbidden();
        $this->signInAs('Gan Siong Yi');
        $this->get(route('documents.person', $rex))->assertOk();                        // the Head of the same department
        $this->signInAs('Leon Ong');
        $this->get(route('documents.person', $this->emp('Ah Fa')))->assertForbidden();  // the GM never sees the CEO's
        $this->signInAs('Rex');
        $this->assertCount(1, Livewire::test(Index::class)->viewData('rows'));
    }

    public function test_templates(): void
    {
        $this->signInAs('Rex');
        $this->get(route('templates.download', 'employee-information-form'))->assertForbidden();
        $this->signInAs('Gan Siong Yi');                                                // a Head may download
        $res = $this->get(route('templates.download', 'employee-information-form'))->assertOk();

        $this->signInAs('Gan Siong Yi');
        Livewire::test(Index::class, [])->set('tab', 'templates')->call('openTemplate')->assertForbidden();

        $this->signInAs('Ellie');
        $t = DocumentTemplate::where('slug', 'offer-letter')->first();
        Livewire::test(Index::class)->set('tab', 'templates')->call('openTemplate', $t->id)->call('saveTemplate')->assertHasErrors('tFile')
            ->set('tFile', UploadedFile::fake()->create('offer.pdf', 10, 'application/pdf'))->set('tNote', 'New wording')->call('saveTemplate')->assertHasNoErrors();
        $this->assertSame(2, $t->versions()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'Template Replaced']);
        $this->get(route('templates.download', ['offer-letter', 1]))->assertOk();       // old versions are kept
        Livewire::test(Index::class)->set('tab', 'templates')->call('openTemplate')->set('tName', 'Warning Letter')->set('tFile', UploadedFile::fake()->create('w.pdf', 5))->call('saveTemplate')->assertHasNoErrors();
        $this->assertDatabaseHas('document_templates', ['name' => 'Warning Letter']);
    }

    public function test_the_blank_form_is_a_real_pdf(): void
    {
        $pdf = \App\Support\TemplatePdfs::employeeForm();
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('Employee Information Form', $pdf);
    }
}
