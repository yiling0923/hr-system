<?php

namespace App\Livewire\People;

use App\Livewire\Concerns\EditsEmployeeDetails;
use App\Models\Employee;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/** Edit details: a full page. A Head (or the GM editing the CEO) edits work e-mail, phone and team only; the CEO and GM edit everything. HR edits everything on the Employee Information Form page (see InformationForm). */
class Edit extends Component
{
    use EditsEmployeeDetails;

    public Employee $employee;

    public string $mode = 'limited';

    public string $nationality = 'Malaysian';

    public string $date_of_birth = '';

    public function mount(Employee $employee)
    {
        $me = Auth::user()->employee;
        $mode = $me->editMode($employee);
        abort_unless($mode, 403, 'You cannot edit this person.');
        if ($me->canFillInformationForm()) {
            return $this->redirectRoute('people.information', ['employee' => $employee->code]);   // HR: one page for everything, like the mockup
        }

        $this->employee = $employee;
        $this->mode = $mode;
        $this->loadContact($employee, $mode === 'full');
    }

    private function full(): bool
    {
        return $this->mode === 'full';
    }

    public function save()
    {
        $me = Auth::user()->employee;
        abort_unless($me->editMode($this->employee) === $this->mode, 403);
        $this->tidyContact();
        $this->validate($this->contactRules($this->full()), $this->contactMessages());

        $changed = $this->applyContact($this->employee, $me, $this->full());
        session()->flash('status', $changed ? 'Details saved' : 'Nothing changed');

        return $this->redirectRoute('people.show', ['employee' => $this->employee->code]);
    }

    public function render()
    {
        return view('livewire.people.edit', ['e' => $this->employee, 'full' => $this->full(), 'canForm' => false, 'blankForm' => \App\Models\DocumentTemplate::where('slug', 'employee-information-form')->exists()]);
    }
}
