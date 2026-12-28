<?php

namespace Tests\Feature;

use App\Livewire\PolicyEditor;
use App\Models\Employee;
use App\Support\PolicyText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PolicyEditorTest extends TestCase
{
    use RefreshDatabase;

    private function as(string $email): void
    {
        $this->seed();
        $this->actingAs(Employee::whereHas('user', fn ($q) => $q->where('email', $email))->firstOrFail()->user);
    }

    private array $default = [['t' => null, 'x' => 'Original **rule** for {limit}.']];

    public function test_hr_can_change_the_wording_and_restore_it(): void
    {
        $this->as('ellie@ln-worldwide.example');
        $c = Livewire::test(PolicyEditor::class, ['policyKey' => 'test.rules', 'mode' => 'list', 'heading' => 'Rules', 'default' => $this->default, 'vars' => ['limit' => 'RM500']]);
        $c->assertSee('Original')->assertSee('RM500');
        $c->call('edit')->set('draft.0.x', 'New wording for **everyone**')->call('save')->assertHasNoErrors();
        $c->assertSee('New wording')->assertDontSee('Original');
        $this->assertDatabaseHas('audit_logs', ['action' => 'Policy Wording Edited']);
        $c->call('edit')->call('restore');
        $c->assertSee('Original');
        $this->assertFalse(PolicyText::isCustom('test.rules'));
    }

    public function test_staff_cannot_edit_the_wording(): void
    {
        $this->as('rex@ln-worldwide.example');
        Livewire::test(PolicyEditor::class, ['policyKey' => 'test.rules', 'mode' => 'list', 'heading' => 'Rules', 'default' => $this->default])
            ->assertDontSee('Edit Wording')->call('edit')->assertForbidden();
    }

    public function test_html_in_the_wording_is_not_run(): void
    {
        $this->assertSame('&lt;script&gt;alert(1)&lt;/script&gt; <b>ok</b>', PolicyText::html('<script>alert(1)</script> **ok**'));
    }

    public function test_hr_can_change_the_annual_leave_table_and_balances_follow(): void
    {
        $this->as('ellie@ln-worldwide.example');
        $rex = Employee::where('name', 'Rex')->first();
        $before = \App\Support\Leave::entitlement($rex, 'Annual', (int) today()->format('Y'));
        $c = \Livewire\Livewire::test(\App\Livewire\AnnualTableEditor::class)->call('edit');
        $band = \App\Support\Leave::band($rex);
        $c->set("draft.$band.0", '30')->set("draft.$band.1", '30')->set("draft.$band.2", '30')->call('save')->assertHasNoErrors();
        $this->assertSame(30.0, \App\Support\Leave::entitlement($rex, 'Annual', (int) today()->format('Y')));
        $this->assertNotSame($before, 30.0);
        $c->call('edit')->set("draft.$band.0", 'abc')->call('save')->assertHasErrors();
        $c->call('restore');
        $this->assertSame($before, \App\Support\Leave::entitlement($rex, 'Annual', (int) today()->format('Y')));
    }

    public function test_staff_cannot_change_the_annual_leave_table(): void
    {
        $this->as('rex@ln-worldwide.example');
        \Livewire\Livewire::test(\App\Livewire\AnnualTableEditor::class)->call('edit')->assertForbidden();
    }

    public function test_hr_edits_all_claim_notes_in_one_go(): void
    {
        $this->as('ellie@ln-worldwide.example');
        $c = \Livewire\Livewire::test(\App\Livewire\Claims\Index::class)->set('tab', 'rules')->call('editAllNotes');
        $c->set('noteDraft.receipt', 'Receipts must be clear')->set('noteDraft.payment', 'Paid on the 5th')->call('saveNotes')->assertHasNoErrors();
        $c->assertSee('Receipts must be clear')->assertSee('Paid on the 5th');
        $this->assertDatabaseHas('audit_logs', ['action' => 'Policy Wording Edited', 'target' => 'claims.notes']);
        $c->call('editAllNotes')->set('noteDraft.receipt', 'PDF or photo, up to 10 MB')->call('saveNotes');
        $this->assertFalse(\App\Support\PolicyText::isCustom('claims.receipt'));
    }

    public function test_staff_cannot_edit_claim_notes(): void
    {
        $this->as('rex@ln-worldwide.example');
        \Livewire\Livewire::test(\App\Livewire\Claims\Index::class)->call('editAllNotes')->assertForbidden();
    }
}
