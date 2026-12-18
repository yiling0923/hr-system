<?php

namespace App\Livewire\Payroll;

use App\Models\PayLine;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/** My payslips: only paid months, only mine. */
class Payslips extends Component
{
    use ViewsSlip;

    public function render()
    {
        $me = Auth::user()->employee;
        $lines = PayLine::with('run')->where('employee_id', $me->id)->whereHas('run', fn ($r) => $r->where('status', 'Paid'))->get()->sortByDesc(fn ($l) => $l->run->month)->values();

        return view('livewire.payroll.payslips', ['lines' => $lines, 'slip' => $this->slipView()]);
    }
}
