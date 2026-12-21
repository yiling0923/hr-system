<?php

namespace App\Livewire\People;

use App\Enums\EmploymentStatus;
use App\Enums\Level;
use App\Models\AuditLog;
use App\Models\Employee;
use Illuminate\Support\Facades\Auth;
use App\Support\Lifecycle;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;

/** One person's profile. */
class Show extends Component
{
    use \App\Livewire\Concerns\LifecycleDecisions;

    public bool $menu = false;

    protected function lcSubject(): Employee
    {
        return $this->employee;
    }

    protected function lcDone(): void
    {
        $this->employee->refresh();
    }

    public function toggleMenu(): void
    {
        $this->menu = ! $this->menu;
    }

    public Employee $employee;

    #[Url(except: 'ov')]
    public string $tab = 'ov';

    public function mount(Employee $employee): void
    {
        abort_unless(Auth::user()->employee->canView($employee), 403, 'You can only open your own profile.');
        $this->employee = $employee;
    }

    /** promote | exit | null */
    public ?string $modal = null;

    public string $newLevel = '';

    public string $promoMonths = '3';

    public string $exitReason = 'Resignation';

    public string $exitDay = '';

    public string $promoSalary = '';

    public function openPromote(): void
    {
        $me = Auth::user()->employee;
        abort_unless($me->canPromote($this->employee) && $this->employee->status === EmploymentStatus::Active, 403);
        $opts = Lifecycle::promotionOptions($this->employee->level);
        abort_unless($opts, 403);
        $this->newLevel = end($opts)->value;
        $this->promoMonths = '3';
        $this->promoSalary = $me->seesAll() && $me->canSeeSensitive($this->employee) ? number_format($this->employee->salary_sen / 100, 2, '.', '') : '';
        $this->modal = 'promote';
        $this->resetValidation();
    }

    public function savePromote(): void
    {
        $me = Auth::user()->employee;
        abort_unless($me->canPromote($this->employee), 403);
        $this->validate(['newLevel' => ['required', 'in:'.implode(',', array_map(fn ($l) => $l->value, Lifecycle::promotionOptions($this->employee->level)))], 'promoMonths' => ['required', 'in:2,3']], [], ['newLevel' => 'new level', 'promoMonths' => 'probation length']);
        try {
            Lifecycle::promote($this->employee, Level::from($this->newLevel), (int) $this->promoMonths, $me, $this->promoSalary);
        } catch (ValidationException $e) {
            $this->addError('newLevel', collect($e->errors())->flatten()->first());

            return;
        }
        $this->modal = null;
        $this->employee->refresh();
        $this->dispatch('toast', message: $this->employee->name.' promoted — probation started');
    }

    public function openExit(): void
    {
        abort_unless(Auth::user()->employee->canStartExit($this->employee), 403);
        $this->exitReason = $this->employee->status === EmploymentStatus::Intern ? 'Internship ended' : 'Resignation';
        $this->exitDay = today()->addDays(14)->format('Y-m-d');
        $this->modal = 'exit';
        $this->resetValidation();
    }

    public function saveExit(): void
    {
        $me = Auth::user()->employee;
        abort_unless($me->canStartExit($this->employee), 403);
        $this->validate(['exitReason' => ['required', 'in:'.implode(',', \App\Models\EmployeeExit::REASONS)], 'exitDay' => ['required', 'date_format:Y-m-d', 'after_or_equal:today']], [], ['exitReason' => 'reason', 'exitDay' => 'last working day']);
        try {
            Lifecycle::startExit($this->employee, $this->exitReason, $this->exitDay, $me);
        } catch (ValidationException $e) {
            $this->addError('exitReason', collect($e->errors())->flatten()->first());

            return;
        }
        session()->flash('status', 'Exit checklist created');
        $this->redirectRoute('onboarding', ['tab' => 'exit', 'focus' => $this->employee->code]);
    }

    public function cancelExit(): void
    {
        $me = Auth::user()->employee;
        abort_unless($me->canStartExit($this->employee), 403);
        try {
            Lifecycle::cancelExit($this->employee, $me);
        } catch (ValidationException) {
            return;
        }
        $this->employee->refresh();
        $this->dispatch('toast', message: 'Exit cancelled');
    }

    public function inviteLogin(): void
    {
        try {
            \App\Support\Accounts::invite(Auth::user()->employee, $this->employee);
        } catch (ValidationException $e) {
            $this->dispatch('toast', message: $e->errors()['invite'][0], error: true);

            return;
        }
        $this->dispatch('toast', message: 'Login link sent to '.$this->employee->work_email);
    }

    public function closeModal(): void
    {
        $this->modal = null;
        $this->resetValidation();
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['ov', 'hist', 'lv', 'doc', 'app', 'au'], true) ? $tab : 'ov';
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
            'leaves' => $this->tab === 'lv' ? \App\Models\LeaveRequest::where('employee_id', $e->id)->orderByDesc('from_on')->get() : collect(),
            'docs' => $this->tab === 'doc' && \App\Support\Documents::canView($me, $e) ? \App\Models\Document::with('uploader')->where('employee_id', $e->id)->orderByDesc('id')->get() : collect(),
            'canDocs' => \App\Support\Documents::canView($me, $e),
            'steps' => \App\Support\Lifecycle::steps($e),
            'canInvite' => \App\Support\Accounts::canInvite($me, $e),
            'canPromote' => $me->canPromote($e) && $e->status === EmploymentStatus::Active && Lifecycle::promotionOptions($e->level) !== [],
            'promoOptions' => $this->modal === 'promote' ? Lifecycle::promotionOptions($e->level) : [],
            'canExit' => $me->canStartExit($e) && ! in_array($e->status, [EmploymentStatus::Exiting, EmploymentStatus::Exited], true),
            'canCancelExit' => $me->canStartExit($e) && $e->status === EmploymentStatus::Exiting && $e->exit?->status === 'Open',
            'canForm' => $me->canFillInformationForm(),
            'detail' => $this->tab === 'app' && $me->canSeeSensitive($e) ? $e->load(['details', 'education', 'previousJobs', 'references'])->details : null,
            'canApp' => $me->canSeeSensitive($e) && $me->seesAll(),
            'canDecide' => $me->canDecideLifecycle($e),
            'sameName' => $e->sameNameAs(),
            'blankForm' => \App\Models\DocumentTemplate::where('slug', 'employee-information-form')->exists(),
            'period' => $e->period_end && in_array($e->status->value, ['Intern', 'Probation', 'Promotion probation'], true),
        ]);
    }
}
