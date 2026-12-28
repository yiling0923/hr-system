<?php

namespace App\Livewire\Claims;

use App\Models\Claim;
use App\Models\Employee;
use App\Support\Benefits;
use App\Support\Claims;
use Illuminate\Support\Facades\Auth;
use App\Models\Setting;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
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

    public string $payOn = '';

    public ?int $viewId = null;

    /** /claims?view=ID opens that claim's details straight away (used by the Approvals inbox). */
    #[Url(as: 'view', except: '')]
    public string $view = '';

    /** /claims?new=dental opens the New Claim box with Dental & Optical already chosen (used by the Benefits page). */
    #[Url(as: 'new', except: '')]
    public string $new = '';

    public function mount(): void
    {
        if ($this->new !== '') {
            $this->openNew();
            if ($this->new === 'dental') {
                $this->nType = Claim::DENTAL;
            }
            $this->new = '';
        }
        if ($this->view !== '' && ctype_digit($this->view)) {
            $this->viewId = $this->find((int) $this->view)->id;
        }
        $this->view = '';
    }

    // rules (HR)
    public bool $rulesOpen = false;

    public string $lPanel = '';

    public string $lDental = '';

    public string $lWindow = '';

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
        $this->tab = in_array($tab, ['my', 'review', 'all'], true) || ($tab === 'rules' && $this->me()->seesAll()) ? $tab : 'my';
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
            $this->validate(['nReceipt' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:10240']], ['nReceipt.mimes' => 'The receipt must be a PDF, JPG or PNG file.', 'nReceipt.max' => 'The receipt must be 10 MB or smaller.'], ['nReceipt' => 'receipt']);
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
        $this->payOn = today()->format('Y-m-d');
        $this->resetValidation();
    }

    public function savePay(): void
    {
        $this->resetValidation();
        try {
            Claims::pay($this->me(), $this->find($this->payId), $this->payRef, $this->payOn);
        } catch (ValidationException $e) {
            $this->addError(isset($e->errors()['paid_on']) ? 'payOn' : 'payRef', collect($e->errors())->flatten()->first());

            return;
        }
        $this->payId = null;
        $this->dispatch('toast', message: 'Marked as paid');
    }

    public function openView(int $id): void
    {
        $this->viewId = $this->find($id)->id;
    }

    public bool $editNotes = false;

    /** @var array<string, string> */
    public array $noteDraft = [];

    public const NOTE_DEFAULTS = [
        'receipt' => 'PDF or photo, up to 10 MB',
        'dental' => 'Pay and claim, for self only. Submit within {window} days of the receipt date and hand the original receipt to HR. The excess is borne by the employee.',
        'panel' => 'Paid directly to the clinic through the HealthMetrics App, so it is not a claim. HR records the visits. See the Benefits page.',
        'route' => "Heads of Department go to the GM, the GM to the CEO. The CEO's claims go straight to HR. If the claimant is in HR, the manager's approval is enough: there is no separate HR check, and HR pays it as usual.",
        'payment' => 'HR marks it paid with a payment reference. It is not added to the payslip.',
    ];

    public function editAllNotes(): void
    {
        abort_unless($this->me()->isHr(), 403);
        foreach (self::NOTE_DEFAULTS as $k => $d) {
            $this->noteDraft[$k] = \App\Support\PolicyText::items('claims.'.$k, [['t' => null, 'x' => $d]])[0]['x'];
        }
        $this->resetValidation();
        $this->editNotes = true;
    }

    public function cancelNotes(): void
    {
        $this->editNotes = false;
    }

    public function saveNotes(): void
    {
        abort_unless($this->me()->isHr(), 403);
        $this->validate(['noteDraft.*' => ['nullable', 'string', 'max:700']], ['noteDraft.*.max' => 'Keep each note under 700 characters.']);
        foreach (self::NOTE_DEFAULTS as $k => $d) {
            $x = trim((string) ($this->noteDraft[$k] ?? ''));
            if ($x === '' || $x === $d) {
                \App\Support\PolicyText::reset('claims.'.$k);
            } else {
                \App\Support\PolicyText::save('claims.'.$k, [['t' => null, 'x' => $x]]);
            }
        }
        \App\Support\Audit::record('Policy Wording Edited', 'claims.notes', 'Claim rule notes changed by '.$this->me()->name);
        $this->editNotes = false;
        $this->dispatch('toast', message: 'Notes saved');
    }

    public function openRules(): void
    {
        abort_unless($this->me()->isHr(), 403);
        $this->lPanel = number_format(Setting::int('panel_limit_sen') / 100, 2, '.', '');
        $this->lDental = number_format(Setting::int('dental_limit_sen') / 100, 2, '.', '');
        $this->lWindow = (string) Setting::int('claim_window_days');
        $this->resetValidation();
        $this->rulesOpen = true;
    }

    public function saveRules(): void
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
        $this->rulesOpen = false;
        $this->dispatch('toast', message: 'Limits saved');
    }

    /** HR: approved claims waiting for payment, as a bank transfer list. */
    public function exportBank(): ?StreamedResponse
    {
        abort_unless($this->me()->isHr(), 403);
        $rows = Claim::with('employee.details')->where('status', 'Awaiting Payment')->orderBy('id')->get();
        if ($rows->isEmpty()) {
            $this->dispatch('toast', message: 'No approved claims waiting for payment', error: true);

            return null;
        }
        \App\Support\Audit::record('Exported', 'Claims', 'Bank list, '.$rows->count().' claims');

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Claim', 'Employee ID', 'Name', 'Bank', 'Account No.', 'Amount', 'Type']);
            foreach ($rows as $c) {
                fputcsv($out, [$c->code, $c->employee->code, $c->employee->name, $c->employee->details?->bank, $c->employee->details?->bank_account, number_format(($c->approved_sen ?? $c->amount_sen) / 100, 2, '.', ''), $c->type]);
            }
            fclose($out);
        }, 'claims-to-pay.csv', ['Content-Type' => 'text/csv']);
    }

    public function closeModals(): void
    {
        $this->viewId = null;
        $this->rulesOpen = false;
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

        $yr = (int) today()->format('Y');
        $stats = [
            'myWaiting' => $mine->whereIn('status', ['Pending Manager', 'Pending HR Check'])->count(),
            'myUnpaid' => $mine->whereIn('status', ['Pending Manager', 'Pending HR Check', 'Awaiting Payment'])->sum(fn ($c) => $c->approved_sen ?? $c->amount_sen),
            'myPaidYear' => $mine->where('status', 'Paid')->filter(fn ($c) => $c->paid_at?->year === $yr)->sum(fn ($c) => $c->approved_sen ?? $c->amount_sen),
            'dentalLeft' => Benefits::dentalLeft($me), 'dentalLimit' => Benefits::limit($me, 'dental'),
            'allWaiting' => $all->whereIn('status', ['Pending Manager', 'Pending HR Check'])->count(),
            'toPayN' => $all->where('status', 'Awaiting Payment')->count(), 'toPay' => $all->where('status', 'Awaiting Payment')->sum(fn ($c) => $c->approved_sen ?? $c->amount_sen),
            'paidAll' => $all->where('status', 'Paid')->sum(fn ($c) => $c->approved_sen ?? $c->amount_sen),
            'rejected' => $all->where('status', 'Rejected')->count(),
        ];

        return view('livewire.claims.index', [
            'stats' => $stats, 'viewing' => $this->viewId ? Claim::with(['employee', 'managerBy', 'checkedBy', 'paidBy', 'rejectedBy'])->find($this->viewId) : null,
            'seesAll' => $me->seesAll(), 'isHr' => $me->isHr(), 'panelAll' => Setting::int('panel_limit_sen'), 'dentalAll' => Setting::int('dental_limit_sen'), 'window' => Setting::int('claim_window_days'),
            'me' => $me, 'noteDefaults' => self::NOTE_DEFAULTS, 'mine' => $mine, 'review' => $review, 'rows' => $rows, 'canAll' => $me->seesAll() || $me->isHead(),
            'types' => Claim::TYPES, 'statuses' => ['Pending Manager' => 'Pending Approval', 'Pending HR Check' => 'Pending HR Check', 'Awaiting Payment' => 'Approved — To Pay', 'Paid' => 'Paid', 'Rejected' => 'Rejected', 'Withdrawn' => 'Withdrawn'],
            'checking' => $this->checkId ? Claim::with('employee')->find($this->checkId) : null,
            'rejecting' => $this->rejectId ? Claim::with('employee')->find($this->rejectId) : null,
            'paying' => $this->payId ? Claim::with('employee')->find($this->payId) : null,
            'dentalNote' => $this->dentalNote(),
        ]);
    }
}
