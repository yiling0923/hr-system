<?php

namespace Tests\Feature;

use App\Livewire\Approvals\Index as ApprovalsIndex;
use App\Livewire\People\Drawer;
use App\Livewire\People\Index;
use App\Livewire\Search;
use App\Models\Employee;
use App\Support\Nav;
use Database\Seeders\DemoCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ShellAndDrawerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCompanySeeder::class);
    }

    public function test_the_drawer_opens_for_a_person_and_hides_pay_from_those_who_may_not_see_it(): void
    {
        $this->signInAs('Ellie');
        Livewire::test(Drawer::class)->dispatch('peek', code: 'LN-011')->assertSee('LN-011')->assertSee('Overview')->assertSee('••••••')->call('toggleReveal')->assertDontSee('••••••');

        $this->signInAs('Rex');
        Livewire::test(Drawer::class)->dispatch('peek', code: 'LN-001')->assertSee('Limited view')->assertDontSee('Salary');
    }

    public function test_the_drawer_can_convert_an_intern_from_the_side(): void
    {
        $hr = $this->signInAs('Ellie');
        $intern = Employee::where('status', 'Intern')->first();
        Livewire::test(Drawer::class)->dispatch('peek', code: $intern->code)->call('openLc', 'convert')->assertSee('Convert To Probation')->call('convertIt');
        $this->assertSame('Probation', $intern->fresh()->status->value);
    }

    public function test_search_ignores_spaces_and_hyphens_and_the_palette_finds_people_and_pages(): void
    {
        $this->signInAs('Ellie');
        $this->assertContains('Rex', Livewire::test(Index::class)->set('search', 'ln 011')->viewData('rows')->pluck('name')->all());
        $this->assertContains('Rex', Livewire::test(Index::class)->set('search', 'LN011')->viewData('rows')->pluck('name')->all());

        Livewire::test(Search::class)->call('show')->assertSee('Quick Actions')->set('q', 'rex')->assertSee('LN-011')->set('q', 'approv')->assertSee('Approvals');
    }

    public function test_bulk_extend_probation_from_the_people_list(): void
    {
        $this->signInAs('Ellie');
        $p = Employee::where('status', 'Probation')->first();
        $end = $p->period_end;
        Livewire::test(Index::class)->set('selected', [(string) $p->id])->call('openExtend')->set('extMonths', '2')->set('extReason', 'Needs more time')->call('applyExtend');
        $this->assertTrue($p->fresh()->period_end->gt($end));
    }

    public function test_sidebar_badges_and_approval_chips(): void
    {
        $me = $this->signInAs('Ellie');
        $b = Nav::badges($me);
        $this->assertArrayHasKey('approvals', $b);
        Livewire::test(ApprovalsIndex::class)->assertSee('All')->assertSee('Probation &amp; Interns', false)->assertSee('Needs');
    }
}
