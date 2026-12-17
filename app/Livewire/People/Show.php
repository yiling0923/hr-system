<?php

namespace App\Livewire\People;

use App\Models\AuditLog;
use App\Models\Employee;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;

/** One person's profile. */
class Show extends Component
{
    public Employee $employee;

    #[Url(except: 'ov')]
    public string $tab = 'ov';

    public function mount(Employee $employee): void
    {
        abort_unless(Auth::user()->employee->canView($employee), 403, 'You can only open your own profile.');
        $this->employee = $employee;
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['ov', 'hist', 'au'], true) ? $tab : 'ov';
    }

    public function render()
    {
        $me = Auth::user()->employee;
        $e = $this->employee->load('department', 'manager', 'reports.department');

        // the audit tab: HR, GM, CEO and the person themselves
        $canAudit = $me->seesAll() || $me->is($e);

        return view('livewire.people.show', [
            'me' => $me,
            'e' => $e,
            'sensitive' => $me->canSeeSensitive($e),
            'editMode' => $me->editMode($e),
            'history' => $this->tab === 'hist' ? $e->history()->orderByDesc('effective_on')->orderByDesc('id')->get() : collect(),
            'audit' => $this->tab === 'au' && $canAudit ? AuditLog::where('employee_id', $e->id)->orderByDesc('id')->limit(200)->get() : collect(),
            'canAudit' => $canAudit,
            'period' => $e->period_end && in_array($e->status->value, ['Intern', 'Probation', 'Promotion probation'], true),
        ]);
    }
}
