<?php

namespace App\Livewire\Concerns;

use App\Enums\Level;
use App\Models\Employee;
use App\Support\Lifecycle;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** Probation and internship decisions (confirm, extend, not passed, convert, end) from a profile or the side drawer. The using class says who the decision is about. */
trait LifecycleDecisions
{
    public ?string $lcModal = null;   // confirm | extend | notpassed | convert | endintern

    public string $lcMonths = '1';

    public string $lcReason = '';

    public string $lcLastDay = '';

    public string $lcLevel = 'Junior 1';

    public string $lcSalary = '';

    abstract protected function lcSubject(): Employee;

    public function openLc(string $modal): void
    {
        $e = $this->lcSubject();
        abort_unless(Auth::user()->employee->canDecideLifecycle($e), 403);
        $this->resetValidation();
        $this->lcMonths = '1';
        $this->lcReason = '';
        $this->lcLastDay = today()->addDays(14)->format('Y-m-d');
        $this->lcLevel = 'Junior 1';
        $me = Auth::user()->employee;
        $this->lcSalary = $me->seesAll() && $me->canSeeSensitive($e) ? number_format($e->salary_sen / 100, 2, '.', '') : '';
        $this->lcModal = $modal;
    }

    public function closeLc(): void
    {
        $this->lcModal = null;
        $this->resetValidation();
    }

    private function runLc(callable $fn, string $toast): void
    {
        $e = $this->lcSubject();
        $me = Auth::user()->employee;
        abort_unless($me->canDecideLifecycle($e), 403);
        try {
            $fn($e, $me);
        } catch (ValidationException $ex) {
            $this->addError('lcReason', collect($ex->errors())->flatten()->first());

            return;
        }
        $this->lcModal = null;
        $this->lcDone();
        $this->dispatch('toast', message: $toast);
    }

    protected function lcDone(): void
    {
    }

    public function confirmIt(): void
    {
        $this->runLc(fn ($e, $me) => Lifecycle::confirm($e, $me, $this->lcSalary), 'Confirmed');
    }

    public function extendIt(): void
    {
        $this->validate(['lcMonths' => ['required', 'in:1,2,3'], 'lcReason' => ['required', 'string', 'min:3', 'max:200']], [], ['lcMonths' => 'length', 'lcReason' => 'reason']);
        $this->runLc(fn ($e, $me) => Lifecycle::extend($e, (int) $this->lcMonths, trim($this->lcReason), $me), 'Probation extended');
    }

    public function notPassedIt(): void
    {
        $this->validate(['lcLastDay' => ['required', 'date_format:Y-m-d', 'after_or_equal:today']], [], ['lcLastDay' => 'last working day']);
        $this->runLc(fn ($e, $me) => Lifecycle::notPassed($e, $this->lcLastDay, $me), 'Decision recorded');
    }

    public function convertIt(): void
    {
        $this->validate(['lcLevel' => ['required', 'in:Junior 1,Junior 2']]);
        $this->runLc(fn ($e, $me) => Lifecycle::convertIntern($e, Level::from($this->lcLevel), $me, null, $this->lcSalary), 'Converted to probation');
    }

    public function endInternIt(): void
    {
        $this->validate(['lcLastDay' => ['required', 'date_format:Y-m-d', 'after_or_equal:today']], [], ['lcLastDay' => 'last working day']);
        $this->runLc(fn ($e, $me) => Lifecycle::endInternship($e, $this->lcLastDay, $me), 'Exit started');
    }
}
