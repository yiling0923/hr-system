<?php

namespace Tests\Feature;

use App\Livewire\Announcements\Card;
use App\Livewire\Announcements\Index;
use App\Models\Announcement;
use App\Models\AnnouncementRead;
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

    public function test_hr_posts_and_staff_ticks_read(): void
    {
        $this->as('ellie@ln-worldwide.example');
        Livewire::test(Index::class)->call('openNew')->set('title', 'Office closed')->set('body', 'Closed on Friday.')->call('save')->assertHasNoErrors();
        $a = Announcement::firstOrFail();
        $this->assertDatabaseHas('audit_logs', ['action' => 'Announcement Posted']);

        $rex = $this->as('rex@ln-worldwide.example');
        Livewire::test(Card::class)->assertSee('Office closed')->call('markRead', $a->id);
        $this->assertTrue(AnnouncementRead::where(['announcement_id' => $a->id, 'employee_id' => $rex->id])->exists());
        Livewire::test(Index::class)->assertSee('Office closed')->assertSee('Read');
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
}
