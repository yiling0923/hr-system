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
}
