<?php

namespace App\Livewire\Payroll;

use App\Models\PayRun;
use App\Models\Setting;
use App\Support\Payroll;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Pay runs (HR, GM, CEO) and the payroll rates (HR edits, GM and CEO view). */
class Index extends Component
{
    #[Url(except: 'runs')]
    public string $tab = 'runs';

    public bool $prepareOpen = false;

    public string $month = '';

    /** @var array<string, string> */
    public array $rates = [];

    public function mount(): void
    {
        abort_unless(Auth::user()->employee->seesAll(), 403);
        $this->loadRates();
    }

    public function setTab(string $tab): void
    {
        $this->tab = $tab === 'rates' ? 'rates' : 'runs';
    }

    private function loadRates(): void
    {
        foreach (Payroll::RATE_KEYS as $k) {
            $v = Setting::int($k);
            $this->rates[$k] = (str_ends_with($k, '_bp') || str_ends_with($k, '_sen')) ? rtrim(rtrim(number_format($v / 100, 2, '.', ''), '0'), '.') : (string) $v;
        }
    }

    public function openPrepare(): void
    {
        abort_unless(Auth::user()->employee->isHr(), 403);
        $this->month = today()->format('Y-m');
        $this->resetValidation();
        $this->prepareOpen = true;
    }

    public function prepare()
    {
        $this->resetValidation();
        try {
            $run = Payroll::prepare(Auth::user()->employee, $this->month);
        } catch (ValidationException $e) {
            $this->addError('month', collect($e->errors())->flatten()->first());

            return;
        }

        return $this->redirectRoute('payroll.show', $run->month, navigate: false);
    }

    public function saveRates(): void
    {
        abort_unless(Auth::user()->employee->isHr(), 403);
        $this->resetValidation();
        try {
            Payroll::saveRates(Auth::user()->employee, $this->rates);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $msgs) {
                $this->addError('rates.'.$field, $msgs[0]);
            }

            return;
        }
        $this->loadRates();
        $this->dispatch('toast', message: 'Rates saved');
    }

    public function render()
    {
        $me = Auth::user()->employee;
        $runs = PayRun::withCount('lines')->orderByDesc('month')->get();

        return view('livewire.payroll.index', ['runs' => $runs, 'isHr' => $me->isHr(), 'labels' => [
            'epf_ee_bp' => 'EPF — Employee (%)', 'epf_er_bp' => 'EPF — Employer (%)', 'epf_er_high_bp' => 'EPF — Employer Above The Limit (%)', 'epf_high_above_sen' => 'Limit For The Lower Employer EPF (RM)',
            'epf_ee_60_bp' => 'EPF — Employee, Age 60+ (%)', 'epf_er_60_bp' => 'EPF — Employer, Age 60+ (%)', 'socso_ee_bp' => 'SOCSO — Employee (%)', 'socso_er_bp' => 'SOCSO — Employer (%)',
            'socso_er_60_bp' => 'SOCSO — Employer, Age 60+ (%)', 'eis_ee_bp' => 'EIS — Employee (%)', 'eis_er_bp' => 'EIS — Employer (%)', 'wage_ceiling_sen' => 'SOCSO And EIS Wage Ceiling (RM)',
            'intern_eis' => 'Interns Pay EIS',
        ]]);
    }
}
