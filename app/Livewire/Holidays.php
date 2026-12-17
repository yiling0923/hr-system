<?php

namespace App\Livewire;

use App\Models\PublicHoliday;
use App\Support\Audit;
use App\Support\WorkCalendar;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Public holidays: everyone sees them, HR, GM and CEO manage them. Weekends and holidays are not counted as leave. */
class Holidays extends Component
{
    #[Url(except: '')]
    public string $year = '';

    public bool $form = false;

    public ?int $editingId = null;

    public string $date = '';

    public string $name = '';

    private function canManage(): bool
    {
        return Auth::user()->employee->canManageHolidays();
    }

    public function mount(): void
    {
        $this->year = $this->year !== '' ? $this->year : (string) today()->year;
    }

    public function create(): void
    {
        abort_unless($this->canManage(), 403);
        $this->reset('editingId', 'date', 'name');
        $this->resetValidation();
        $this->form = true;
    }

    public function edit(int $id): void
    {
        abort_unless($this->canManage(), 403);
        $h = PublicHoliday::findOrFail($id);
        $this->editingId = $h->id;
        $this->date = $h->date->format('Y-m-d');
        $this->name = $h->name;
        $this->resetValidation();
        $this->form = true;
    }

    public function save(): void
    {
        abort_unless($this->canManage(), 403);
        $this->name = trim($this->name);
        $this->validate([
            'date' => ['required', 'date_format:Y-m-d', Rule::unique('public_holidays', 'date')->ignore($this->editingId)],
            'name' => ['required', 'string', 'min:2', 'max:80'],
        ], ['date.unique' => 'There is already a holiday on this date.'], ['date' => 'date', 'name' => 'holiday name']);

        if ($this->editingId) {
            $h = PublicHoliday::findOrFail($this->editingId);
            $h->update(['date' => $this->date, 'name' => $this->name]);
            Audit::record('Holiday Edited', $this->name, $h->date->format('j M Y'));
        } else {
            $h = PublicHoliday::create(['date' => $this->date, 'name' => $this->name]);
            Audit::record('Holiday Added', $this->name, $h->date->format('j M Y'));
        }
        WorkCalendar::forget();
        $this->form = false;
        $this->year = (string) $h->date->year;
        $this->dispatch('toast', message: 'Holiday saved');
    }

    public function remove(int $id): void
    {
        abort_unless($this->canManage(), 403);
        $h = PublicHoliday::findOrFail($id);
        Audit::record('Holiday Removed', $h->name, $h->date->format('j M Y'));
        $h->delete();
        WorkCalendar::forget();
        $this->dispatch('toast', message: 'Holiday removed');
    }

    public function render()
    {
        $years = PublicHoliday::query()->pluck('date')->map(fn ($d) => (int) substr((string) $d, 0, 4))->push((int) today()->year)->unique()->sort()->values();

        return view('livewire.holidays', [
            'rows' => PublicHoliday::whereYear('date', (int) $this->year)->orderBy('date')->get(),
            'years' => $years,
            'canManage' => $this->canManage(),
        ]);
    }
}
