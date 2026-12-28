<?php

namespace App\Livewire;

use App\Support\Audit;
use App\Support\PolicyText;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * A block of policy wording that everyone reads and only HR can change.
 * mode "list": numbered points; "titled": a heading and a note for each; "text": one note.
 */
class PolicyEditor extends Component
{
    public string $policyKey = '';

    public string $mode = 'list';

    public string $heading = '';

    /** @var list<array{t: ?string, x: string}> */
    public array $default = [];

    /** @var array<string, string> numbers that {name} placeholders turn into */
    public array $vars = [];

    public bool $editing = false;

    /** @var list<array{t: ?string, x: string}> */
    public array $draft = [];

    private function isHr(): bool
    {
        return (bool) Auth::user()?->employee?->isHr();
    }

    public function edit(): void
    {
        abort_unless($this->isHr(), 403);
        $this->draft = PolicyText::items($this->policyKey, $this->default);
        $this->resetValidation();
        $this->editing = true;
    }

    public function addItem(): void
    {
        abort_unless($this->isHr(), 403);
        $this->draft[] = ['t' => $this->mode === 'titled' ? '' : null, 'x' => ''];
    }

    public function removeItem(int $i): void
    {
        abort_unless($this->isHr(), 403);
        unset($this->draft[$i]);
        $this->draft = array_values($this->draft);
    }

    public function save(): void
    {
        abort_unless($this->isHr(), 403);
        $items = array_values(array_filter(array_map(fn ($d) => ['t' => $this->mode === 'titled' ? trim((string) ($d['t'] ?? '')) : null, 'x' => trim((string) ($d['x'] ?? ''))], $this->draft), fn ($d) => $d['x'] !== '' || ($d['t'] ?? '') !== ''));
        $this->validate([
            'draft.*.x' => ['nullable', 'string', 'max:700'],
            'draft.*.t' => ['nullable', 'string', 'max:90'],
        ], ['draft.*.x.max' => 'Keep each point under 700 characters.', 'draft.*.t.max' => 'Keep each heading under 90 characters.']);
        if ($items === []) {
            $this->addError('draft', 'Write at least one point, or use Restore Original Wording.');

            return;
        }
        PolicyText::save($this->policyKey, $items);
        Audit::record('Policy Wording Edited', $this->policyKey, 'Wording changed by '.Auth::user()->employee->name);
        $this->editing = false;
        $this->dispatch('toast', message: 'Wording saved');
    }

    public function restore(): void
    {
        abort_unless($this->isHr(), 403);
        PolicyText::reset($this->policyKey);
        Audit::record('Policy Wording Restored', $this->policyKey, 'Original wording restored by '.Auth::user()->employee->name);
        $this->editing = false;
        $this->dispatch('toast', message: 'Original wording restored');
    }

    public function cancel(): void
    {
        $this->editing = false;
    }

    public function render()
    {
        return view('livewire.policy-editor', ['items' => PolicyText::items($this->policyKey, $this->default), 'hr' => $this->isHr(), 'custom' => PolicyText::isCustom($this->policyKey)]);
    }
}
