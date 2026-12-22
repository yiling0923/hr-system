<?php

namespace Tests\Feature;

use App\Livewire\Announcements\Card;
use App\Livewire\Announcements\Index;
use App\Models\Announcement;
use App\Models\Department;
use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AnnouncementsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function as(string $email): Employee
    {
        $e = Employee::whereHas('user', fn ($q) => $q->where('email', $email))->firstOrFail();
        $this->actingAs($e->user);

        return $e;
    }

    public function test_hr_posts_and_staff_sees_it(): void
    {
        $this->as('ellie@ln-worldwide.example');
        Livewire::test(Index::class)->call('openNew')->set('title', 'Office closed')->set('body', 'Closed on Friday.')->call('save')->assertHasNoErrors();
        $a = Announcement::firstOrFail();
        $this->assertDatabaseHas('audit_logs', ['action' => 'Announcement Posted']);

        $this->as('rex@ln-worldwide.example');
        Livewire::test(Card::class)->assertSee('Office closed');
        Livewire::test(Index::class)->assertSee('Office closed')->assertDontSee('Mark As Read');
    }

    public function test_staff_cannot_post(): void
    {
        $this->as('rex@ln-worldwide.example');
        Livewire::test(Index::class)->call('openNew')->assertForbidden();
    }

    public function test_department_notice_only_for_that_department(): void
    {
        $rex = $this->as('rex@ln-worldwide.example');
        $other = Department::where('id', '!=', $rex->department_id)->where('code', '!=', 'EXEC')->firstOrFail();
        Announcement::create(['title' => 'Only Others', 'body' => 'x', 'department_id' => $other->id, 'created_by' => $rex->id]);
        Announcement::create(['title' => 'Mine Dept', 'body' => 'x', 'department_id' => $rex->department_id, 'created_by' => $rex->id]);
        Livewire::test(Card::class)->assertSee('Mine Dept')->assertDontSee('Only Others');
    }

    public function test_ended_and_removed_notices_hide(): void
    {
        $rex = $this->as('rex@ln-worldwide.example');
        Announcement::create(['title' => 'Old News', 'body' => 'x', 'show_until' => now()->subDay()->toDateString(), 'created_by' => $rex->id]);
        Announcement::create(['title' => 'Gone News', 'body' => 'x', 'removed_at' => now(), 'created_by' => $rex->id]);
        Livewire::test(Card::class)->assertDontSee('Old News')->assertDontSee('Gone News');

        $this->as('ellie@ln-worldwide.example');
        Livewire::test(Index::class)->assertSee('Old News')->assertSee('Ended')->assertDontSee('Gone News');
    }

    public function test_dashboard_loads_with_notice(): void
    {
        $hr = $this->as('ellie@ln-worldwide.example');
        Announcement::create(['title' => 'Dash Notice', 'body' => 'x', 'created_by' => $hr->id, 'important' => true]);
        $this->get(route('dashboard'))->assertOk()->assertSee('Dash Notice');
        $this->get('/announcements')->assertOk();
    }

    public function test_a_file_can_be_attached_and_opened_by_the_audience_only(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->as('ellie@ln-worldwide.example');
        Livewire::test(Index::class)->call('openNew')->set('title', 'New policy')->set('body', 'Please read the PDF.')
            ->set('file', \Illuminate\Http\UploadedFile::fake()->create('policy.pdf', 100, 'application/pdf'))->call('save')->assertHasNoErrors();
        $a = Announcement::firstOrFail();
        $this->assertSame('policy.pdf', $a->file_name);
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($a->file_path);

        $this->as('rex@ln-worldwide.example');
        $this->get(route('announcements.file', $a))->assertOk();
        Livewire::test(Card::class)->assertSee('policy.pdf');

        $other = Department::where('id', '!=', Employee::where('name', 'Rex')->first()->department_id)->where('code', '!=', 'EXEC')->firstOrFail();
        $a->update(['department_id' => $other->id]);
        $this->get(route('announcements.file', $a))->assertForbidden();
    }

    public function test_a_bad_file_type_is_refused(): void
    {
        $this->as('ellie@ln-worldwide.example');
        Livewire::test(Index::class)->call('openNew')->set('title', 'Bad file')->set('body', 'x')
            ->set('file', \Illuminate\Http\UploadedFile::fake()->create('run.exe', 10))->call('save')->assertHasErrors('file');
    }
}
