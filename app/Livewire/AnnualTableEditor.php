<?php

namespace App\Livewire;

use App\Models\Setting;
use App\Support\Audit;
use App\Support\Leave;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/** The annual leave days table on the Leave Policy page: everyone reads it, only HR changes it. */
class AnnualTableEditor extends Component
{
    public bool $editing = false;

    /** @var array<string, array<int, string>> */
    public array $draft = [];

    private function isHr(): bool
    {
        return (bool) Auth::user()?->employee?->isHr();
    }

    public function edit(): void
    {
        abort_unless($this->isHr(), 403);
        $this->draft = array_map(fn ($row) => array_map(fn ($v) => rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.'), $row), Leave::annualTable());
        $this->resetValidation();
        $this->editing = true;
    }

    public function save(): void
    {
        abort_unless($this->isHr(), 403);
        $rules = [];
        foreach (array_keys(Leave::ANNUAL) as $b) {
            foreach ([0, 1, 2] as $i) {
                $rules["draft.$b.$i"] = ['required', 'numeric', 'min:0', 'max:60'];
            }
        }
        $this->validate($rules, ['*.required' => 'Fill in every box.', '*.numeric' => 'Use numbers only.', '*.min' => 'Use 0 or more.', '*.max' => 'Use 60 or less.']);
        $before = Leave::annualTable();
        $new = array_map(fn ($row) => array_map(fn ($v) => (float) $v, array_values($row)), $this->draft);
        Setting::put('leave.annual_table', json_encode($new));
        Audit::record('Leave Policy Table Edited', 'annual-days', 'Annual leave days changed by '.Auth::user()->employee->name, null, $before, Leave::annualTable());
        $this->editing = false;
        $this->dispatch('toast', message: 'Table saved');
    }

    public function restore(): void
    {
        abort_unless($this->isHr(), 403);
        Setting::whereKey('leave.annual_table')->delete();
        Audit::record('Leave Policy Table Restored', 'annual-days', 'Original table restored by '.Auth::user()->employee->name);
        $this->editing = false;
        $this->dispatch('toast', message: 'Original table restored');
    }

    public function cancel(): void
    {
        $this->editing = false;
    }

    public function render()
    {
        return view('livewire.annual-table-editor', ['table' => Leave::annualTable(), 'hr' => $this->isHr(), 'custom' => Setting::whereKey('leave.annual_table')->exists()]);
    }
}
