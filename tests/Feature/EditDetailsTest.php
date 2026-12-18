<?php

namespace Tests\Feature;

use App\Livewire\People\Edit;
use App\Models\AuditLog;
use App\Models\Employee;
use Database\Seeders\DemoCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EditDetailsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCompanySeeder::class);
    }

    private function emp(string $name): Employee
    {
        return Employee::where('name', $name)->firstOrFail();
    }

    public function test_who_may_open_the_edit_page(): void
    {
        $rex = $this->emp('Rex');

        $this->signInAs('Ellie');
        $this->get(route('people.edit', $rex))->assertRedirect(route('people.information', $rex));   // HR edits everything on the one full form
        $this->signInAs('Ah Fa');
        $this->get(route('people.edit', $rex))->assertOk();
        $this->signInAs('Gan Siong Yi');
        $this->get(route('people.edit', $rex))->assertOk();                          // limited
        $this->get(route('people.edit', $this->emp('Syndy')))->assertForbidden();   // other department
        $this->get(route('people.edit', $this->emp('Gan Siong Yi')))->assertForbidden(); // not themselves
        $this->signInAs('Rex');
        $this->get(route('people.edit', $rex))->assertForbidden();
    }

    public function test_a_full_editor_saves_tidied_values_and_the_change_is_audited(): void
    {
        $this->signInAs('Ah Fa');
        $rex = $this->emp('Rex');

        Livewire::test(Edit::class, ['employee' => $rex])
            ->set('phone', '0123456789')->set('personal_email', 'REX@Mail.Example')->set('team', 'Alpha')
            ->call('save')->assertHasNoErrors()->assertRedirect(route('people.show', $rex));

        $rex->refresh();
        $this->assertSame('012-3456789', $rex->phone);
        $this->assertSame('rex@mail.example', $rex->personal_email);
        $log = AuditLog::where('action', 'Details Edited')->first();
        $this->assertSame($rex->id, $log->employee_id);
        $this->assertStringContainsString('Phone', $log->detail);
        $this->assertTrue($rex->history()->where('kind', 'edit')->exists());
    }

    public function test_bad_values_are_refused_and_nothing_is_saved(): void
    {
        $this->signInAs('Ah Fa');
        $rex = $this->emp('Rex');
        $phone = $rex->phone;

        Livewire::test(Edit::class, ['employee' => $rex])
            ->set('name', 'Rex 3')->set('phone', 'abc')->set('personal_email', 'not-an-email')->set('id_number', 'ewfwef')->set('salary', 'e2332')
            ->call('save')->assertHasErrors(['name', 'phone', 'personal_email', 'id_number', 'salary']);

        $this->assertSame($phone, $rex->fresh()->phone);
        $this->assertSame(0, AuditLog::where('action', 'Details Edited')->count());
    }

    public function test_ic_numbers_are_checked_and_formatted(): void
    {
        $this->signInAs('Ah Fa');
        $page = Livewire::test(Edit::class, ['employee' => $this->emp('Rex')]);

        foreach (['900230145566', '901301145566', '900101005566', '12345', '991399145566'] as $bad) {
            $page->set('id_number', $bad)->call('save')->assertHasErrors('id_number');
        }
        $page->set('id_number', '910909105566')->call('save')->assertHasNoErrors();
        $this->assertSame('910909-10-5566', $this->emp('Rex')->id_number);
    }

    public function test_a_duplicate_ic_number_is_refused_with_the_owners_name(): void
    {
        $this->signInAs('Ah Fa');

        Livewire::test(Edit::class, ['employee' => $this->emp('Chris')])
            ->set('id_number', '930328-02-3325')->call('save')
            ->assertHasErrors('id_number')->assertSee('already belongs to Rex');
    }

    public function test_a_passport_holder_needs_a_valid_passport_and_a_date_of_birth(): void
    {
        $this->signInAs('Ah Fa');
        $chris = $this->emp('Chris');
        $page = Livewire::test(Edit::class, ['employee' => $chris])->set('id_type', 'passport')->set('nationality', 'Japanese');

        $page->set('id_number', '12-ab')->set('date_of_birth', '1990-05-05')->call('save')->assertHasErrors('id_number');
        $page->set('id_number', 'tr 1234567')->set('date_of_birth', '')->call('save')->assertHasErrors('date_of_birth');
        $page->set('date_of_birth', '1990-05-05')->call('save')->assertHasNoErrors();

        $chris->refresh();
        $this->assertSame('passport', $chris->id_type);
        $this->assertSame('TR1234567', $chris->id_number);
        $this->assertSame('1990-05-05', $chris->date_of_birth->format('Y-m-d'));
        $this->assertSame('Japanese', $chris->nationality);
    }

    public function test_the_birth_date_is_filled_in_from_the_ic_when_left_blank(): void
    {
        $this->signInAs('Ah Fa');
        $chris = $this->emp('Chris');

        Livewire::test(Edit::class, ['employee' => $chris])->set('id_number', '910909105566')->set('date_of_birth', '')->call('save')->assertHasNoErrors();

        $this->assertSame('1991-09-09', $chris->fresh()->date_of_birth->format('Y-m-d'));
    }

    public function test_salary_is_saved_in_sen_and_the_audit_line_does_not_carry_the_amount(): void
    {
        $this->signInAs('Ah Fa');
        $rex = $this->emp('Rex');

        Livewire::test(Edit::class, ['employee' => $rex])->set('salary', '5234.50')->call('save')->assertHasNoErrors();

        $this->assertSame(523450, $rex->fresh()->salary_sen);
        $log = AuditLog::where('action', 'Details Edited')->first();
        $this->assertStringNotContainsString('5234', json_encode($log->toArray()));
        $this->assertTrue($rex->history()->where('kind', 'salary')->where('text', 'like', '%5,234.50%')->exists());
    }

    public function test_a_head_can_change_only_work_email_phone_and_team(): void
    {
        $this->signInAs('Gan Siong Yi');
        $rex = $this->emp('Rex');
        $salary = $rex->salary_sen;
        $name = $rex->name;

        Livewire::test(Edit::class, ['employee' => $rex])
            ->set('phone', '017-9193609')->set('team', 'Alpha')
            ->set('salary', '1.00')->set('name', 'Hacked')->set('id_number', '910909105566')   // ignored: not allowed in limited mode
            ->call('save')->assertHasNoErrors();

        $rex->refresh();
        $this->assertSame('017-9193609', $rex->phone);
        $this->assertSame('Alpha', $rex->team);
        $this->assertSame($salary, $rex->salary_sen);
        $this->assertSame($name, $rex->name);
        $this->assertSame('930328-02-3325', $rex->id_number);
    }

    public function test_the_gm_edits_the_ceo_in_limited_mode_only(): void
    {
        $this->signInAs('Leon Ong');
        $ceo = $this->emp('Ah Fa');

        $page = Livewire::test(Edit::class, ['employee' => $ceo]);
        $this->assertSame('limited', $page->get('mode'));
        $page->set('phone', '012-1112222')->set('salary', '1.00')->call('save')->assertHasNoErrors();

        $this->assertSame('012-1112222', $ceo->fresh()->phone);
        $this->assertSame(3010000, $ceo->fresh()->salary_sen);
    }

    public function test_work_email_must_be_unique(): void
    {
        $this->signInAs('Ah Fa');

        Livewire::test(Edit::class, ['employee' => $this->emp('Chris')])
            ->set('work_email', $this->emp('Rex')->work_email)->call('save')->assertHasErrors('work_email');
    }

    public function test_saving_with_no_changes_says_so_and_writes_nothing(): void
    {
        $this->signInAs('Ah Fa');

        Livewire::test(Edit::class, ['employee' => $this->emp('Rex')])->call('save')->assertHasNoErrors();

        $this->assertSame(0, AuditLog::where('action', 'Details Edited')->count());
    }
}
