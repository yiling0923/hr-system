<?php

namespace App\Livewire\Approvals;

use App\Models\Claim;
use App\Models\LeaveRequest;
use App\Support\Approvals;
use App\Support\Audit;
use App\Support\Claims;
use App\Support\Leave;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;

/** One inbox for everything waiting for me. Bulk approve or reject for leave, medical certificates and the manager and HR-check stages of claims. */
class Index extends Component
{
    use \App\Livewire\Concerns\LifecycleDecisions;

    public ?int $lcId = null;

    protected function lcSubject(): \App\Models\Employee
    {
        return \App\Models\Employee::findOrFail($this->lcId);
    }

    public function decideProbation(int $id, string $modal): void
    {
        $this->lcId = $id;
        $this->openLc($modal);
    }

    #[Url(except: '')]
    public string $kind = '';

    /** @var array<int, string> ticked item keys */
    public array $selected = [];

    public ?string $rejecting = null;   // 'bulk' or one item key

    public string $reason = '';

    private function me()
    {
        return Auth::user()->employee;
    }

    /** The ticked items that are still waiting for me and can be bulk-decided (anything else is dropped). */
    private function chosen(?array $keys = null)
    {
        $keys ??= $this->selected;

        return Approvals::for($this->me())->filter(fn ($i) => in_array($i['key'], $keys, true) && $i['bulk'])->values();
    }

    public function toggleAll(array $keys): void
    {
        $this->selected = count(array_diff($keys, $this->selected)) === 0 ? array_values(array_diff($this->selected, $keys)) : array_values(array_unique([...$this->selected, ...$keys]));
    }

    public function clear(): void
    {
        $this->selected = [];
    }

    /** Decide one item or all ticked ones. $mode is approve or reject. */
    private function decide(array $items, string $mode, string $reason = ''): array
    {
        $me = $this->me();
        $done = [];
        $failed = [];
        foreach ($items as $i) {
            [$type, $id] = explode(':', $i['key']);
            try {
                match (true) {
                    $type === 'leave' && $mode === 'approve' => Leave::approve(LeaveRequest::with('employee')->findOrFail($id), $me),
                    $type === 'leave' => Leave::reject(LeaveRequest::with('employee')->findOrFail($id), $me, $reason),
                    $type === 'mc' && $mode === 'approve' => Leave::verifyMc(LeaveRequest::with('employee')->findOrFail($id), $me),
                    $type === 'mc' => Leave::rejectMc(LeaveRequest::with('employee')->findOrFail($id), $me),
                    $type === 'claim' && $mode === 'reject' => Claims::reject($me, Claim::with('employee')->findOrFail($id), $reason),
                    $type === 'claim' => ($c = Claim::with('employee')->findOrFail($id)) && $i['step'] === 'Approve' ? Claims::approve($me, $c) : Claims::check($me, $c, number_format(Claims::suggestedSen($c) / 100, 2, '.', ''), false),
                    default => throw ValidationException::withMessages(['item' => 'This one is decided on its own page.']),
                };
                $done[] = $i;
            } catch (ValidationException $e) {
                $failed[] = $i['title'].': '.collect($e->errors())->flatten()->first();
            }
        }
        if (count($done) > 1) {
            Audit::record('Bulk '.($mode === 'approve' ? 'Approval' : 'Rejection'), 'BULK-'.strtoupper(bin2hex(random_bytes(3))), count($done).' items: '.collect($done)->map(fn ($i) => $i['title'])->join('; '), null, actor: $me);
        }

        return [$done, $failed];
    }

    private function report(array $done, array $failed, string $verb): void
    {
        $this->selected = [];
        $msg = count($done).' '.($verb).($failed ? ', '.count($failed).' could not be done: '.$failed[0] : '');
        $this->dispatch('toast', message: $msg, error: ! $done && $failed);
    }

    public function approveOne(string $key): void
    {
        [$d, $f] = $this->decide($this->chosen([$key])->all(), 'approve');
        $this->report($d, $f, 'approved');
    }

    public function bulkApprove(): void
    {
        [$d, $f] = $this->decide($this->chosen()->all(), 'approve');
        $this->report($d, $f, 'approved');
    }

    public function acknowledge(string $key): void
    {
        $me = $this->me();
        $item = Approvals::for($me)->firstWhere('key', $key);
        abort_unless($item && $item['kind'] === 'Leave Notice', 403);
        $r = LeaveRequest::with('employee')->findOrFail((int) explode(':', $key)[1]);
        $r->acknowledgedBy()->syncWithoutDetaching([$me->id => ['acknowledged_at' => now()]]);
        Audit::record('Leave Notice Acknowledged', $r->code, $r->employee->name.' on leave '.$r->from_on->format('j M y'), $r->employee);
        $this->dispatch('toast', message: 'Acknowledged');
    }

    public function askReject(string $which): void
    {
        $this->rejecting = $which;
        $this->reason = '';
        $this->resetValidation();
    }

    public function saveReject(): void
    {
        $this->resetValidation();
        $items = $this->rejecting === 'bulk' ? $this->chosen() : $this->chosen([$this->rejecting]);
        if ($items->contains(fn ($i) => $i['kind'] !== 'Medical Certificate') && mb_strlen(trim($this->reason)) < 3) {
            $this->addError('reason', 'Give a reason; the person will see it.');

            return;
        }
        [$d, $f] = $this->decide($items->all(), 'reject', $this->reason);
        $this->rejecting = null;
        $this->report($d, $f, 'rejected');
    }

    public function closeModals(): void
    {
        $this->rejecting = null;
        $this->resetValidation();
    }

    public function render()
    {
        $all = Approvals::for($this->me());
        $rows = $this->kind === '' ? $all : $all->where('group', $this->kind)->values();
        $groups = collect(['Leave', 'Hiring', 'Probation & Interns', 'Interviews', 'Claims', 'Payroll', 'Notices', 'Expiry'])->mapWithKeys(fn ($g) => [$g => $all->where('group', $g)->count()]);

        return view('livewire.approvals.index', ['all' => $all, 'rows' => $rows, 'kinds' => $groups, 'ticked' => $this->chosen()->count(), 'e' => $this->lcModal && $this->lcId ? \App\Models\Employee::find($this->lcId) : null, 'canDecideFor' => fn ($emp) => $emp && $this->me()->canDecideLifecycle($emp)]);
    }
}
