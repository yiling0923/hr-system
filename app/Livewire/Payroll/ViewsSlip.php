<?php

namespace App\Livewire\Payroll;

use App\Models\PayLine;
use App\Support\Payroll;
use App\Support\Payslip;
use Illuminate\Support\Facades\Auth;

/** The payslip preview window (on screen, same figures as the PDF). */
trait ViewsSlip
{
    public ?int $slipId = null;

    public function viewSlip(int $id): void
    {
        $line = PayLine::with('run')->findOrFail($id);
        abort_unless(Payroll::canSeePayslip(Auth::user()->employee, $line), 403);
        $this->slipId = $line->id;
    }

    public function closeSlip(): void
    {
        $this->slipId = null;
    }

    /** @return array{line: PayLine, d: array}|null */
    protected function slipView(): ?array
    {
        if (! $this->slipId) {
            return null;
        }
        $line = PayLine::with('run', 'employee')->find($this->slipId);
        if (! $line || ! Payroll::canSeePayslip(Auth::user()->employee, $line)) {
            return null;
        }

        return ['line' => $line, 'd' => Payslip::data($line)];
    }
}
