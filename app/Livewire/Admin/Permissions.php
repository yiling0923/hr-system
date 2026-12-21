<?php

namespace App\Livewire\Admin;

use App\Support\Audit;
use App\Support\Permissions as Rules;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/** Who may do the main things. Switch roles on or off for each rule; the fixed protections are listed at the bottom. */
class Permissions extends Component
{
    /** @var array<string, array<int, string>> rule => roles that may do it */
    public array $rules = [];

    public function mount(): void
    {
        abort_unless(Auth::user()->employee->canOpenAdmin(), 403);
        $this->rules = $this->toState(Rules::current());
    }

    /** Livewire reads dots in a key as nesting, so the page uses underscores. */
    private function toState(array $rules): array
    {
        $out = [];
        foreach ($rules as $k => $v) {
            $out[str_replace('.', '_', $k)] = array_values($v);
        }

        return $out;
    }

    private function fromState(): array
    {
        $out = [];
        foreach (array_keys(Rules::RULES) as $k) {
            $out[$k] = array_values((array) ($this->rules[str_replace('.', '_', $k)] ?? []));
        }

        return $out;
    }

    public function save(): void
    {
        abort_unless(Auth::user()->employee->canOpenAdmin(), 403);
        $before = Rules::current();
        Rules::save($this->fromState());
        $after = Rules::current();
        $lines = [];
        foreach (Rules::RULES as $key => [$label]) {
            if (($before[$key] ?? []) != ($after[$key] ?? [])) {
                $lines[] = $label.': '.(implode(', ', array_map(fn ($r) => Rules::ROLES[$r], $after[$key])) ?: 'nobody');
            }
        }
        if ($lines) {
            Audit::record('Permissions Changed', 'Permissions', implode('. ', $lines), null, $before, $after);
        }
        $this->rules = $this->toState($after);
        $this->dispatch('toast', message: $lines ? 'Permissions saved' : 'Nothing changed');
    }

    public function resetDefaults(): void
    {
        abort_unless(Auth::user()->employee->canOpenAdmin(), 403);
        $this->rules = $this->toState(Rules::defaults());
        $this->save();
    }

    public function render()
    {
        return view('livewire.admin.permissions', ['defs' => Rules::RULES, 'roles' => Rules::ROLES, 'locked' => Rules::LOCKED]);
    }
}
