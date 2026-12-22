<?php

namespace App\Livewire\Benefits;

use App\Models\Employee;
use App\Models\PanelVisit;
use App\Models\Setting;
use App\Support\Benefits;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/** Medical benefits: my balances and panel visits, everyone's balances (HR, GM, CEO), the policy and the limits (HR changes them). */
class Index extends Component
{
    use WithFileUploads;

    #[Url(except: 'my')]
    public string $tab = 'my';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $dept = '';

    #[Url(except: '')]
    public string $confirmed = '';

    #[Url(as: 'person', except: '')]
    public string $person = '';

    // record a visit (HR)
    public bool $visitOpen = false;

    public string $vEmployee = '';

    public string $vDate = '';

    public string $vClinic = '';

    public string $vKind = 'Basic Consultation';

    public string $vBill = '';

    public string $vNote = '';

    public $vLetter = null;

    // void a visit (HR)
    public ?int $voidId = null;

    public string $voidReason = '';

    // limits (HR)
    public bool $limitsOpen = false;

    public string $lPanel = '';

    public string $lDental = '';

    public string $lWindow = '';

    private function me(): Employee
    {
        return Auth::user()->employee;
    }

    public function setTab(string $tab): void
    {
        $this->search = '';
        $this->tab = in_array($tab, ['everyone', 'visits'], true) && $this->me()->seesAll() ? $tab : ($tab === 'policy' ? 'policy' : 'my');
    }

    public function openVisit(): void
    {
        abort_unless($this->me()->isHr(), 403);
        $this->reset('vEmployee', 'vClinic', 'vBill', 'vNote', 'vLetter');
        $this->vKind = 'Basic Consultation';
        $this->vDate = today()->format('Y-m-d');
        $this->resetValidation();
        $this->visitOpen = true;
    }

    public function saveVisit(): void
    {
        abort_unless($this->me()->isHr(), 403);
        $this->resetValidation();
        if ($this->vLetter) {
            $this->validate(['vLetter' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120']], ['vLetter.mimes' => 'The letter must be a PDF, JPG or PNG file.', 'vLetter.max' => 'The letter must be 5 MB or smaller.'], ['vLetter' => 'letter']);
        }
        $e = Employee::visibleTo($this->me())->active()->where('code', $this->vEmployee)->first();
        try {
            if (! $e) {
                throw ValidationException::withMessages(['employee' => 'Choose the employee.']);
            }
            Benefits::recordVisit($this->me(), $e, ['kind' => $this->vKind, 'date' => $this->vDate, 'clinic' => $this->vClinic, 'bill' => $this->vBill, 'note' => $this->vNote], $this->vLetter);
        } catch (ValidationException $ex) {
            foreach ($ex->errors() as $field => $msgs) {
                $this->addError(['employee' => 'vEmployee', 'kind' => 'vKind', 'date' => 'vDate', 'clinic' => 'vClinic', 'bill' => 'vBill', 'letter' => 'vLetter'][$field] ?? 'vBill', $msgs[0]);
            }

            return;
        }
        $this->visitOpen = false;
        $this->person = $e->code;
        $this->tab = 'my';
        $this->dispatch('toast', message: 'Panel visit recorded');
    }

    public function openVoid(int $id): void
    {
        abort_unless($this->me()->isHr(), 403);
        $this->voidId = $id;
        $this->voidReason = '';
        $this->resetValidation();
    }

    public function saveVoid(): void
    {
        $this->resetValidation();
        try {
            Benefits::voidVisit($this->me(), PanelVisit::findOrFail($this->voidId), $this->voidReason);
        } catch (ValidationException $e) {
            $this->addError('voidReason', collect($e->errors())->flatten()->first());

            return;
        }
        $this->voidId = null;
        $this->dispatch('toast', message: 'Visit voided');
    }

    public function openLimits(): void
    {
        abort_unless($this->me()->isHr(), 403);
        $this->lPanel = number_format(Setting::int('panel_limit_sen') / 100, 2, '.', '');
        $this->lDental = number_format(Setting::int('dental_limit_sen') / 100, 2, '.', '');
        $this->lWindow = (string) Setting::int('claim_window_days');
        $this->resetValidation();
        $this->limitsOpen = true;
    }

    public function saveLimits(): void
    {
        $this->resetValidation();
        try {
            Benefits::saveSettings($this->me(), ['panel' => $this->lPanel, 'dental' => $this->lDental, 'window' => $this->lWindow]);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $msgs) {
                $this->addError(['panel' => 'lPanel', 'dental' => 'lDental', 'window' => 'lWindow'][$field] ?? 'lPanel', $msgs[0]);
            }

            return;
        }
        $this->limitsOpen = false;
        $this->dispatch('toast', message: 'Limits saved');
    }

    public function closeModals(): void
    {
        $this->visitOpen = $this->limitsOpen = false;
        $this->voidId = null;
        $this->resetValidation();
    }

    private function figures(Employee $e): array
    {
        return [
            'eligible' => Benefits::eligible($e),
            'panelLimit' => Benefits::limit($e, 'panel'), 'panelUsed' => Benefits::panelUsed($e), 'panelLeft' => Benefits::panelLeft($e),
            'dentalLimit' => Benefits::limit($e, 'dental'), 'dentalUsed' => Benefits::dentalUsed($e), 'dentalLeft' => Benefits::dentalLeft($e),
        ];
    }

    public function render()
    {
        $me = $this->me();
        $subject = $me;
        if ($this->person !== '' && ($p = Employee::where('code', $this->person)->first()) && $me->seesAll()) {
            $subject = $p;
        }
        $everyone = collect();
        if ($this->tab === 'everyone' && $me->seesAll()) {
            $q = mb_strtolower(trim($this->search));
            $everyone = Employee::visibleTo($me)->active()->with('department')->orderBy('code')->get()
                ->filter(fn (Employee $e) => $q === '' || str_contains(mb_strtolower($e->name.' '.$e->code), $q))
                ->filter(fn (Employee $e) => $this->dept === '' || (string) $e->department_id === $this->dept)
                ->map(fn (Employee $e) => ['e' => $e] + $this->figures($e))
                ->filter(fn (array $r) => $this->confirmed === '' || ($this->confirmed === 'yes') === (bool) $r['eligible'])->values();
        }

        $year = (int) today()->format('Y');
        $allVisits = collect();
        $visitStats = null;
        if ($this->tab === 'visits' && $me->seesAll()) {
            $q = mb_strtolower(trim($this->search));
            $year_ = PanelVisit::with('employee', 'recorder')->whereYear('visit_on', $year)->orderByDesc('visit_on')->orderByDesc('id')->get();
            $live = $year_->where('voided', false);
            $visitStats = ['n' => $live->count(), 'bills' => $live->sum('bill_sen'), 'company' => $live->sum('company_pays_sen'), 'employee' => $live->sum('employee_pays_sen')];
            $allVisits = $year_->filter(fn ($v) => $q === '' || str_contains(mb_strtolower($v->employee->name.' '.$v->clinic.' '.$v->kind.' '.$v->employee->code), $q))->values();
        }
        $myExcess = (int) PanelVisit::where('employee_id', $subject->id)->where('voided', false)->whereYear('visit_on', $year)->sum('employee_pays_sen');

        return view('livewire.benefits.index', [
            'allVisits' => $allVisits, 'visitStats' => $visitStats, 'year' => $year, 'myExcess' => $myExcess,
            'me' => $me, 'subject' => $subject, 'f' => $this->figures($subject), 'everyone' => $everyone, 'departments' => \App\Models\Department::orderBy('name')->get(), 'isHr' => $me->isHr(), 'seesAll' => $me->seesAll(),
            'visits' => PanelVisit::with('recorder')->where('employee_id', $subject->id)->whereYear('visit_on', $year)->orderByDesc('visit_on')->orderByDesc('id')->get(),
            'claims' => \App\Models\Claim::where('employee_id', $subject->id)->where('type', \App\Models\Claim::DENTAL)->orderByDesc('receipt_on')->get(),
            'kinds' => PanelVisit::KINDS, 'window' => Setting::int('claim_window_days'),
            'eligibleList' => $me->isHr() ? Employee::visibleTo($me)->active()->orderBy('name')->get()->filter(fn ($e) => Benefits::eligible($e)) : collect(),
            'voiding' => $this->voidId ? PanelVisit::with('employee')->find($this->voidId) : null,
            'panelAll' => Setting::int('panel_limit_sen'), 'dentalAll' => Setting::int('dental_limit_sen'),
        ]);
    }
}
