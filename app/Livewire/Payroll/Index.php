<?php

namespace App\Livewire\Payroll;

use App\Models\PayLine;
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
    use ViewsSlip;

    public bool $editOpen = false;

    public string $effective = '';

    #[Url(except: 'runs')]
    public string $tab = 'runs';

    public bool $prepareOpen = false;

    public string $month = '';

    /** @var array<string, string> */
    public array $rates = [];

    public function mount()
    {
        if (! Auth::user()->employee->seesAll()) {
            return $this->redirectRoute('payslips');   // staff have My Payslips in the menu
        }
        $this->tab = $this->tab === 'slips' ? 'runs' : $this->tab;
        $this->setTab($this->tab);
        $this->loadRates();
    }

    public function setTab(string $tab): void
    {
        $all = Auth::user()->employee->seesAll();
        $this->tab = match (true) {
            $tab === 'rates' && $all => 'rates',
            $tab === 'runs' && $all => 'runs',
            default => $all && $tab !== 'slips' ? 'runs' : 'slips',
        };
    }

    private function loadRates(): void
    {
        foreach (Payroll::RATE_KEYS as $k) {
            $v = Setting::int($k);
            $this->rates[$k] = (str_ends_with($k, '_bp') || str_ends_with($k, '_sen')) ? rtrim(rtrim(number_format($v / 100, 2, '.', ''), '0'), '.') : (string) $v;
        }
        $this->effective = Setting::get('rates_effective');
    }

    public function openEdit(): void
    {
        abort_unless(Auth::user()->employee->isHr(), 403);
        $this->loadRates();
        $this->resetValidation();
        $this->editOpen = true;
    }

    public function openPrepare(): void
    {
        abort_unless(Auth::user()->employee->isHr(), 403);
        $this->month = $this->monthOptions()[0][0] ?? '';
        $this->resetValidation();
        $this->prepareOpen = true;
    }

    /** The last four months that have no pay run yet. @return list<array{0: string, 1: string}> */
    public function monthOptions(): array
    {
        $have = PayRun::pluck('month')->all();
        $out = [];
        for ($i = 0; $i < 4; $i++) {
            $m = today()->startOfMonth()->subMonthsNoOverflow($i);
            if (! in_array($m->format('Y-m'), $have, true)) {
                $out[] = [$m->format('Y-m'), $m->format("M 'y").($i === 0 ? ' (current month)' : '')];
            }
        }

        return $out;
    }

    public function prepare()
    {
        $this->resetValidation();
        if (! $this->monthOptions()) {
            $this->prepareOpen = false;
            $this->dispatch('toast', message: 'All recent months already have a pay run', error: true);

            return;
        }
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
            Payroll::saveRates(Auth::user()->employee, $this->rates + ['rates_effective' => $this->effective]);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $msgs) {
                $this->addError($field === 'rates_effective' ? 'effective' : 'rates.'.$field, $msgs[0]);
            }

            return;
        }
        $this->loadRates();
        $this->editOpen = false;
        $this->dispatch('toast', message: 'Settings saved');
    }

    public function render()
    {
        $me = Auth::user()->employee;
        $all = $me->seesAll();
        $runs = $all ? PayRun::with('lines.employee', 'preparer')->orderByDesc('month')->get() : collect();
        $totals = $runs->mapWithKeys(function (PayRun $r) use ($me) {
            $v = $r->lines->filter(fn ($l) => Payroll::canSeeLine($me, $l));

            return [$r->id => ['n' => $v->count(), 'hidden' => $r->lines->count() - $v->count(), 'gross' => $v->sum('gross_sen'), 'net' => $v->sum('net_sen'), 'cost' => $v->sum(fn ($l) => $l->gross_sen + $l->employerSen())]];
        });
        $slips = PayLine::with('run')->where('employee_id', $me->id)->whereHas('run', fn ($r) => $r->where('status', 'Paid'))->get()->sortByDesc(fn ($l) => $l->run->month)->values();

        return view('livewire.payroll.index', ['runs' => $runs, 'totals' => $totals, 'lines' => $slips, 'seesAll' => $all, 'isHr' => $me->isHr(), 'slip' => $this->slipView(), 'monthOptions' => $this->prepareOpen ? $this->monthOptions() : [], 'labels' => [
            'epf_ee_bp' => 'EPF Employee (%)', 'epf_er_bp' => 'EPF Employer — Wages Up To The Limit (%)', 'epf_er_high_bp' => 'EPF Employer — Above The Limit (%)', 'epf_high_above_sen' => 'Wage Limit (RM)',
            'epf_ee_60_bp' => 'Employee % At Age 60+', 'epf_er_60_bp' => 'Employer % At Age 60+', 'socso_ee_bp' => 'SOCSO Employee (%)', 'socso_er_bp' => 'SOCSO Employer (%)',
            'socso_er_60_bp' => 'SOCSO Employer % At 60+', 'eis_ee_bp' => 'EIS Employee (%)', 'eis_er_bp' => 'EIS Employer (%)', 'wage_ceiling_sen' => 'SOCSO And EIS Wage Ceiling (RM)',
        ]]);
    }
}
