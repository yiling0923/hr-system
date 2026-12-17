<?php

namespace App\Livewire\Payroll;

use App\Models\PayLine;
use App\Models\PayRun;
use App\Support\Payroll;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/** One pay run: the people, the figures, and the steps (prepare, submit, approve, pay). */
class Show extends Component
{
    public PayRun $run;

    public ?int $editId = null;

    public string $eAllowance = '';

    public string $eBonus = '';

    public string $eOther = '';

    public string $ePcb = '';

    public string $eNote = '';

    public bool $backOpen = false;

    public string $backNote = '';

    public bool $paidOpen = false;

    public string $paidNote = '';

    public function mount(PayRun $run): void
    {
        abort_unless(Auth::user()->employee->seesAll(), 403);
        $this->run = $run;
    }

    private function me()
    {
        return Auth::user()->employee;
    }

    private function fresh(): PayRun
    {
        return $this->run = PayRun::findOrFail($this->run->id);
    }

    private function run(callable $fn, string $toast): bool
    {
        try {
            $fn($this->fresh());
        } catch (ValidationException $e) {
            $this->dispatch('toast', message: collect($e->errors())->flatten()->first(), error: true);

            return false;
        }
        $this->dispatch('toast', message: $toast);

        return true;
    }

    public function refreshRun(): void
    {
        $this->run(fn ($r) => Payroll::refresh($this->me(), $r), 'Leave, attendance and salary pulled again');
    }

    public function submit(): void
    {
        try {
            $warn = Payroll::submit($this->me(), $this->fresh());
        } catch (ValidationException $e) {
            $this->dispatch('toast', message: collect($e->errors())->flatten()->first(), error: true);

            return;
        }
        $this->dispatch('toast', message: $warn ? 'Submitted. '.count($warn).' details are still missing' : 'Submitted for approval');
    }

    public function approve(): void
    {
        $this->run(fn ($r) => Payroll::approve($this->me(), $r), 'Pay run approved');
    }

    public function openBack(): void
    {
        abort_unless(Payroll::canApprove($this->me(), $this->fresh()), 403);
        $this->backNote = '';
        $this->resetValidation();
        $this->backOpen = true;
    }

    public function saveBack(): void
    {
        $this->resetValidation();
        try {
            Payroll::sendBack($this->me(), $this->fresh(), $this->backNote);
        } catch (ValidationException $e) {
            $this->addError('backNote', collect($e->errors())->flatten()->first());

            return;
        }
        $this->backOpen = false;
        $this->dispatch('toast', message: 'Sent back to HR');
    }

    public function openPaid(): void
    {
        abort_unless($this->me()->isHr(), 403);
        $this->paidNote = '';
        $this->paidOpen = true;
    }

    public function savePaid(): void
    {
        if ($this->run(fn ($r) => Payroll::markPaid($this->me(), $r, $this->paidNote), 'Marked as paid and locked')) {
            $this->paidOpen = false;
        }
    }

    public function openEdit(int $id): void
    {
        abort_unless($this->me()->isHr(), 403);
        $l = PayLine::where('pay_run_id', $this->run->id)->findOrFail($id);
        $f = fn (int $s) => $s ? number_format($s / 100, 2, '.', '') : '';
        $this->editId = $l->id;
        $this->eAllowance = $f($l->allowance_sen);
        $this->eBonus = $f($l->bonus_sen);
        $this->eOther = $f($l->other_deduction_sen);
        $this->ePcb = $l->pcb_overridden ? number_format($l->pcb_sen / 100, 2, '.', '') : '';
        $this->eNote = (string) $l->adjust_note;
        $this->resetValidation();
    }

    public function saveEdit(): void
    {
        $this->resetValidation();
        try {
            Payroll::adjust($this->me(), PayLine::where('pay_run_id', $this->run->id)->findOrFail($this->editId), $this->eAllowance, $this->eBonus, $this->eOther, $this->ePcb, $this->eNote);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $msgs) {
                $this->addError(['allowance' => 'eAllowance', 'bonus' => 'eBonus', 'other' => 'eOther', 'pcb' => 'ePcb', 'note' => 'eNote'][$field] ?? 'eNote', $msgs[0]);
            }

            return;
        }
        $this->editId = null;
        $this->dispatch('toast', message: 'Pay line updated');
    }

    public function closeModals(): void
    {
        $this->editId = null;
        $this->backOpen = $this->paidOpen = false;
        $this->resetValidation();
    }

    public function render()
    {
        $me = $this->me();
        $run = $this->fresh();
        $all = $run->lines()->with('employee.department', 'employee.details')->get()->sortBy(fn ($l) => $l->employee->code)->values();
        $lines = $all->filter(fn (PayLine $l) => Payroll::canSeeLine($me, $l))->values();   // the GM never sees the CEO's line, and the totals leave it out

        return view('livewire.payroll.show', [
            'run' => $run, 'lines' => $lines, 'isHr' => $me->isHr(), 'canApprove' => Payroll::canApprove($me, $run),
            'hidden' => $all->count() - $lines->count(),
            'tot' => ['gross' => $lines->sum('gross_sen'), 'ded' => $lines->sum(fn ($l) => $l->deductionsSen()), 'net' => $lines->sum('net_sen'), 'er' => $lines->sum(fn ($l) => $l->employerSen())],
            'missing' => $lines->mapWithKeys(fn ($l) => [$l->id => Payroll::missing($l->employee)]),
            'editing' => $this->editId ? PayLine::with('employee')->find($this->editId) : null,
        ]);
    }
}
