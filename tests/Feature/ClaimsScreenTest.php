<?php

namespace Tests\Feature;

use App\Livewire\Benefits\Index as BenefitsIndex;
use App\Livewire\Claims\Index;
use App\Models\Claim;
use App\Models\Employee;
use Database\Seeders\DemoCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Fixed "today": Wednesday 18 March 2026. */
class ClaimsScreenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-03-18 10:00:00');
        \Carbon\CarbonImmutable::setTestNow('2026-03-18 10:00:00');
        Storage::fake('local');
        $this->seed(DemoCompanySeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        \Carbon\CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_the_benefits_button_opens_the_new_claim_box_on_dental(): void
    {
        $this->signInAs('Rex');
        Livewire::withQueryParams(['new' => 'dental'])->test(Index::class)->assertSet('newOpen', true)->assertSet('nType', Claim::DENTAL);
        $this->get(route('claims', ['new' => 'dental']))->assertOk();
    }

    public function test_benefits_everyone_can_be_searched_and_filtered(): void
    {
        $this->signInAs('Ellie');
        $p = Livewire::test(BenefitsIndex::class)->call('setTab', 'everyone')->assertSee('Rex')->assertSee('Wilson Chia');
        $p->set('search', 'rex')->assertSee('Rex')->assertDontSee('Wilson Chia');
        $p->set('search', '')->set('dept', (string) Employee::where('name', 'Rex')->value('department_id'))->assertSee('Rex')->assertDontSee('Ah Fa');
        $p->set('dept', '')->set('confirmed', 'no')->assertDontSee('Ah Fa');
        $p->set('confirmed', '')->set('search', 'zzzz')->assertSee('No one matches');
    }

    public function test_the_whole_route_from_the_screens(): void
    {
        $this->signInAs('Rex');
        $this->get('/claims')->assertOk()->assertSee('New Claim');
        Livewire::test(Index::class)->call('openNew')->set('nAmount', '45.50')->set('nDescription', 'Taxi')->set('nReceipt', UploadedFile::fake()->create('r.pdf', 10, 'application/pdf'))->call('sendNew')->assertHasNoErrors();
        $c = Claim::first();
        $this->assertSame('Pending Manager', $c->status);
        $this->get(route('claims.receipt', $c))->assertOk()->assertHeader('content-disposition', 'inline; filename=r.pdf');

        $this->signInAs('Wilson Chia');                                   // a colleague: no access
        $this->get(route('claims.receipt', $c))->assertForbidden();

        $this->signInAs('Gan Siong Yi');
        $this->assertCount(1, Livewire::test(Index::class)->viewData('review'));
        Livewire::test(Index::class)->call('approve', $c->id);
        $this->assertSame('Pending HR Check', $c->fresh()->status);

        $this->signInAs('Ellie');
        Livewire::test(Index::class)->call('openCheck', $c->id)->assertSet('cApproved', '45.50')->call('saveCheck')->assertHasNoErrors();
        Livewire::test(Index::class)->call('openPay', $c->id)->call('savePay')->assertHasErrors('payRef')->set('payRef', 'TRX1')->call('savePay')->assertHasNoErrors();
        $this->assertSame('Paid', $c->fresh()->status);

        $this->signInAs('Rex');
        Livewire::test(Index::class)->assertSee('TRX1');
    }

    public function test_staff_cannot_use_review_actions(): void
    {
        $this->signInAs('Rex');
        Livewire::test(Index::class)->call('openNew')->set('nAmount', '5')->set('nDescription', 'x')->set('nReceipt', UploadedFile::fake()->create('r.pdf', 10))->call('sendNew');
        $c = Claim::first();
        Livewire::test(Index::class)->call('openCheck', $c->id)->assertForbidden();
        Livewire::test(Index::class)->call('openPay', $c->id)->assertForbidden();
        $this->assertFalse(Livewire::test(Index::class)->viewData('canAll'));
    }

    public function test_benefits_pages(): void
    {
        $this->signInAs('Rex');
        $this->get('/benefits')->assertOk()->assertSee('Benefits');
        Livewire::test(BenefitsIndex::class)->call('openVisit')->assertForbidden();
        $this->signInAs('Ellie');
        $rex = Employee::where('name', 'Rex')->first();
        Livewire::test(BenefitsIndex::class)->call('openVisit')->set('vEmployee', $rex->code)->set('vClinic', 'HealthMetrics')->set('vBill', '65')->call('saveVisit')->assertHasNoErrors();
        Livewire::test(BenefitsIndex::class)->call('setTab', 'everyone')->assertSee('Rex');
        Livewire::test(BenefitsIndex::class)->call('openLimits')->set('lPanel', '900')->call('saveLimits')->assertHasNoErrors();
        $this->assertDatabaseHas('audit_logs', ['action' => 'Benefit Limits Changed']);
    }
}
