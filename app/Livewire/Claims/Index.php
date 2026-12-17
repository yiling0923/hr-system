<?php

namespace App\Livewire\Claims;

use App\Models\Claim;
use App\Models\Employee;
use App\Support\Benefits;
use App\Support\Claims;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/** Claims: my claims, claims waiting for me (approve, check, pay) and everyone's claims in scope. */
class Index extends Component
{
    use WithFileUploads;

    #[Url(except: 'my')]
    public string $tab = 'my';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $type = '';

    #[Url(except: '')]
    public string $status = '';

    // new claim
    public bool $newOpen = false;

    public string $nType = 'Travel & Transport';

    public string $nAmount = '';

    public string $nDate = '';

    public string $nDescription = '';

    public $nReceipt = null;

    // HR check / reject / pay
    public ?int $checkId = null;

    public string $cApproved = '';

    public bool $cOriginal = false;

    public string $cNote = '';

    public ?int $rejectId = null;

    public string $rejectReason = '';

    public ?int $payId = null;

    public string $payRef = '';

    private function me(): Employee
    {
        return Auth::user()->employee;
    }

    private function find(int $id): Claim
    {
        $c = Claim::with('employee')->findOrFail($id);
        abort_unless(Claims::canSee($this->me(), $c), 403);

        return $c;
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['my', 'review', 'all'], true) ? $tab : 'my';
    }

    // ---- new claim ----

    public function openNew(): void
    {
        $this->reset('nAmount', 'nDescription', 'nReceipt');
        $this->nType = 'Travel & Transport';
        $this->nDate = today()->format('Y-m-d');
        $this->resetValidation();
        $this->newOpen = true;
    }

    public function sendNew(): void
    {
        $this->resetValidation();
        if ($this->nReceipt) {
            $this->validate(['nReceipt' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120']], ['nReceipt.mimes' => 'The receipt must be a PDF, JPG or PNG file.', 'nReceipt.max' => 'The receipt must be 5 MB or smaller.'], ['nReceipt' => 'receipt']);
        }
        try {
            $c = Claims::submit($this->me(), ['type' => $this->nType, 'amount' => $this->nAmount, 'date' => $this->nDate, 'description' => $this->nDescription], $this->nReceipt);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $msgs) {
                $this->addError(['type' => 'nType', 'amount' => 'nAmount', 'date' => 'nDate', 'description' => 'nDescription', 'receipt' => 'nReceipt'][$field] ?? 'nAmount', $msgs[0]);
            }

            return;
        }
        $this->newOpen = false;
        $this->tab = 'my';
        $this->dispatch('toast', message: $c->status === 'Pending HR Check' ? 'Claim sent to HR' : 'Claim sent to your manager');
    }

    /** Words under the form for Dental & Optical: balance and the last day to send. */
    public function dentalNote(): ?string
    {
        if ($this->nType !== Claim::DENTAL) {
            return null;
        }
        $me = $this->me();
        if (! Benefits::eligible($me)) {
            return 'Dental and optical is for confirmed employees only.';
        }
        $left = Benefits::dentalLeft($me);
        $txt = 'RM'.number_format($left / 100, 2).' left of RM'.number_format(Benefits::limit($me, 'dental') / 100, 2).' this year. The company pays up to the balance; any excess is yours.';
        try {
            $txt .= ' Send it by '.Benefits::claimWindowEnd(Benefits::date($this->nDate, 'date'))->format('j M y').' (the receipt date plus the claim window).';
        } catch (ValidationException) {
        }

        return $txt;
    }

    // ---- the steps ----

    private function run(callable $fn, string $toast): bool
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            $this->dispatch('toast', message: collect($e->errors())->flatten()->first(), error: true);

            return false;
        }
        $this->dispatch('toast', message: $toast);

        return true;
    }

    public function approve(int $id): void
    {
        $this->run(fn () => Claims::approve($this->me(), $this->find($id)), 'Claim approved, now with HR');
    }

    public function withdraw(int $id): void
    {
        $this->run(fn () => Claims::withdraw($this->me(), $this->find($id)), 'Claim withdrawn');
    }

    public function openCheck(int $id): void
    {
        $c = $this->find($id);
        abort_unless(Claims::canCheck($this->me(), $c), 403);
        $this->checkId = $c->id;
        $this->cApproved = number_format(Claims::suggestedSen($c) / 100, 2, '.', '');
        $this->cOriginal = false;
        $this->cNote = '';
        $this->resetValidation();
    }

    public function saveCheck(): void
    {
        $this->resetValidation();
        try {
            Claims::check($this->me(), $this->find($this->checkId), $this->cApproved, $this->cOriginal, $this->cNote);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $msgs) {
                $this->addError(['approved' => 'cApproved', 'original' => 'cOriginal', 'note' => 'cNote'][$field] ?? 'cApproved', $msgs[0]);
            }

            return;
        }
        $this->checkId = null;
        $this->dispatch('toast', message: 'Claim checked, ready to pay');
    }

    public function openReject(int $id): void
    {
        abort_unless(Claims::canReject($this->me(), $this->find($id)), 403);
        $this->rejectId = $id;
        $this->rejectReason = '';
        $this->resetValidation();
    }

    public function saveReject(): void
    {
        $this->resetValidation();
        try {
            Claims::reject($this->me(), $this->find($this->rejectId), $this->rejectReason);
        } catch (ValidationException $e) {
            $this->addError('rejectReason', collect($e->errors())->flatten()->first());

            return;
        }
        $this->rejectId = null;
        $this->dispatch('toast', message: 'Claim rejected');
    }

    public function openPay(int $id): void
    {
        abort_unless(Claims::canPay($this->me(), $this->find($id)), 403);
        $this->payId = $id;
        $this->payRef = '';
        $this->resetValidation();
    }

    public function savePay(): void
    {
        $this->resetValidation();
        try {
            Claims::pay($this->me(), $this->find($this->payId), $this->payRef);
        } catch (ValidationException $e) {
            $this->addError('payRef', collect($e->errors())->flatten()->first());

            return;
        }
        $this->payId = null;
        $this->dispatch('toast', message: 'Marked as paid');
    }

    public function closeModals(): void
    {
        $this->newOpen = false;
        $this->checkId = $this->rejectId = $this->payId = null;
        $this->resetValidation();
    }

    public function render()
    {
        $me = $this->me();
        $with = ['employee.department'];
        $mine = Claim::with($with)->where('employee_id', $me->id)->orderByDesc('id')->get();

        $scopeIds = Employee::visibleTo($me)->pluck('id');
        $all = Claim::with($with)->whereIn('employee_id', $scopeIds)->orderByDesc('id')->get();
        // claims waiting for me can sit outside my normal scope (a manager's report is always in it; HR/GM/CEO see all)
        $review = Claim::with($with)->whereIn('status', ['Pending Manager', 'Pending HR Check', 'Awaiting Payment'])->orderBy('id')->get()
            ->filter(fn (Claim $c) => Claims::waitingFor($me, $c) !== null)->values();

        $q = mb_strtolower(trim($this->search));
        $rows = $all->filter(fn (Claim $c) => ($this->type === '' || $c->type === $this->type) && ($this->status === '' || $c->status === $this->status)
            && ($q === '' || str_contains(mb_strtolower($c->code.' '.$c->employee->name.' '.$c->description), $q)))->values();

        return view('livewire.claims.index', [
            'me' => $me, 'mine' => $mine, 'review' => $review, 'rows' => $rows, 'canAll' => $me->seesAll() || $me->isHead(),
            'types' => Claim::TYPES, 'statuses' => ['Pending Manager', 'Pending HR Check', 'Awaiting Payment', 'Paid', 'Rejected', 'Withdrawn'],
            'checking' => $this->checkId ? Claim::with('employee')->find($this->checkId) : null,
            'rejecting' => $this->rejectId ? Claim::with('employee')->find($this->rejectId) : null,
            'paying' => $this->payId ? Claim::with('employee')->find($this->payId) : null,
            'dentalNote' => $this->dentalNote(),
        ]);
    }
}
