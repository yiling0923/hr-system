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
    use ViewsSlip;

    /** submit | approve: the confirm window that is open */
    public string $confirm = '';

    public bool $cannotPayOpen = false;

    public bool $bankWarnOpen = false;

    public string $eOtherDesc = '';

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
        $this->run(fn ($r) => Payroll::refresh($this->me(), $r), 'Recalculated');
    }

    public function ask(string $what): void
    {
        abort_unless(in_array($what, ['submit', 'approve'], true), 404);
        $this->confirm = $what;
    }

    public function submit(): void
    {
        $this->confirm = '';
        try {
            $warn = Payroll::submit($this->me(), $this->fresh());
        } catch (ValidationException $e) {
            $this->dispatch('toast', message: collect($e->errors())->flatten()->first(), error: true);

            return;
        }
        $this->dispatch('toast', message: 'Sent to the GM / CEO for approval'.($warn ? '. '.count($warn).' details are still missing' : ''));
    }

    public function approve(): void
    {
        $this->confirm = '';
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
        if (Payroll::withoutBank($this->fresh())->isNotEmpty() && $this->run->status === 'Approved') {
            $this->cannotPayOpen = true;

            return;
        }
        $this->paidOpen = true;
    }

    public function savePaid(): void
    {
        if ($this->run(fn ($r) => Payroll::markPaid($this->me(), $r, $this->paidNote), 'Paid — payslips released')) {
            $this->paidOpen = false;
        }
    }

    /** Bank file: warn first when some people have no bank details and would be left out. */
    public function bank(bool $force = false): void
    {
        abort_unless($this->me()->isHr() && in_array($this->fresh()->status, ['Approved', 'Paid'], true), 403);
        $miss = Payroll::withoutBank($this->run);
        if ($miss->isNotEmpty() && ! $force) {
            $this->bankWarnOpen = true;

            return;
        }
        $this->bankWarnOpen = false;
        $this->dispatch('toast', message: $miss->isNotEmpty() ? 'Bank file exported · '.$miss->count().' left out (no bank details)' : 'Bank file exported');
        $this->js("window.location.href = '".route('payroll.bank', $this->run)."'");
    }

    public function statutory(): void
    {
        abort_unless($this->me()->isHr() && in_array($this->fresh()->status, ['Approved', 'Paid'], true), 403);
        $this->dispatch('toast', message: 'Statutory summary exported');
        $this->js("window.location.href = '".route('payroll.statutory', $this->run)."'");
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
        $this->eOtherDesc = (string) $l->other_desc;
        $this->resetValidation();
    }

    public function saveEdit(): void
    {
        $this->resetValidation();
        try {
            Payroll::adjust($this->me(), PayLine::where('pay_run_id', $this->run->id)->findOrFail($this->editId), $this->eAllowance, $this->eBonus, $this->eOther, $this->ePcb, $this->eNote, $this->eOtherDesc);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $msgs) {
                $this->addError(['allowance' => 'eAllowance', 'bonus' => 'eBonus', 'other' => 'eOther', 'pcb' => 'ePcb', 'note' => 'eNote', 'otherDesc' => 'eOtherDesc'][$field] ?? 'eNote', $msgs[0]);
            }

            return;
        }
        $this->editId = null;
        $this->dispatch('toast', message: 'Pay line saved');
    }

    public function closeModals(): void
    {
        $this->editId = null;
        $this->backOpen = $this->paidOpen = $this->cannotPayOpen = $this->bankWarnOpen = false;
        $this->confirm = '';
        $this->resetValidation();
    }

    public function render()
    {
        $me = $this->me();
        $run = $this->fresh();
        $all = $run->lines()->with('employee.department', 'employee.details')->get()->sortBy(fn ($l) => $l->employee->code)->values();
        $lines = $all->filter(fn (PayLine $l) => Payroll::canSeeLine($me, $l))->values();   // the GM never sees the CEO's line, and the totals leave it out
        $hiddenLines = $all->reject(fn (PayLine $l) => Payroll::canSeeLine($me, $l))->values();

        return view('livewire.payroll.show', [
            'run' => $run, 'lines' => $lines, 'isHr' => $me->isHr(), 'canApprove' => Payroll::canApprove($me, $run),
            'hidden' => $hiddenLines->count(), 'all' => $all, 'visibleIds' => $lines->pluck('id')->all(),
            'tot' => ['gross' => $lines->sum('gross_sen'), 'ded' => $lines->sum(fn ($l) => $l->deductionsSen() - $l->other_deduction_sen), 'net' => $lines->sum('net_sen'), 'er' => $lines->sum(fn ($l) => $l->gross_sen + $l->employerSen())],
            'noBankNames' => Payroll::withoutBank($run)->pluck('name'),
            'events' => $run->events()->get(), 'slip' => $this->slipView(),
            'missing' => $lines->mapWithKeys(fn ($l) => [$l->id => Payroll::missing($l->employee)]),
            'editing' => $this->editId ? PayLine::with('employee')->find($this->editId) : null,
        ]);
    }
}
