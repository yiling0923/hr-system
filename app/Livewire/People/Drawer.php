<?php

namespace App\Livewire\People;

use App\Livewire\Concerns\LifecycleDecisions;
use App\Models\Document;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Support\Documents;
use App\Support\Leave;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

/** The side drawer opened by the eye icon (and the org chart, approvals, search): a quick look at one person with the next decision at hand. */
class Drawer extends Component
{
    use LifecycleDecisions;

    public ?string $code = null;

    public string $tab = 'ov';

    public bool $reveal = false;

    public bool $menu = false;

    protected function lcSubject(): Employee
    {
        return Employee::where('code', $this->code)->firstOrFail();
    }

    #[On('peek')]
    public function peek(string $code, string $tab = 'ov'): void
    {
        $this->code = $code;
        $this->tab = in_array($tab, ['ov', 'act', 'lv', 'doc'], true) ? $tab : 'ov';
        $this->reveal = false;
        $this->menu = false;
        $this->lcModal = null;
    }

    public function close(): void
    {
        $this->code = null;
        $this->menu = false;
        $this->lcModal = null;
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['ov', 'act', 'lv', 'doc'], true) ? $tab : 'ov';
        $this->menu = false;
    }

    public function toggleReveal(): void
    {
        $this->reveal = ! $this->reveal;
    }

    public function toggleMenu(): void
    {
        $this->menu = ! $this->menu;
    }

    public function render()
    {
        $e = $this->code ? Employee::with('department', 'manager')->where('code', $this->code)->first() : null;
        if (! $e) {
            return view('livewire.people.drawer', ['e' => null]);
        }
        $me = Auth::user()->employee;
        $full = $me->canView($e);
        $sensitive = $full && $me->canSeeSensitive($e);

        return view('livewire.people.drawer', [
            'e' => $e, 'me' => $me, 'full' => $full, 'sensitive' => $sensitive,
            'canDecide' => $me->canDecideLifecycle($e),
            'adm' => $me->seesAll() && ! $me->is($e),
            'canPromote' => $me->canPromote($e) && $e->status->value === 'Active' && \App\Support\Lifecycle::promotionOptions($e->level) !== [],
            'canExit' => $me->canStartExit($e) && ! in_array($e->status->value, ['Exiting', 'Exited'], true),
            'sameName' => $full ? $e->sameNameAs() : collect(),
            'recent' => $full ? $e->history()->orderByDesc('effective_on')->orderByDesc('id')->limit($this->tab === 'act' ? 100 : 3)->get() : collect(),
            'leaves' => $full && $this->tab === 'lv' ? LeaveRequest::where('employee_id', $e->id)->orderByDesc('from_on')->limit(30)->get() : collect(),
            'balances' => $full && $this->tab === 'lv' ? ['Annual' => Leave::left($e, 'Annual'), 'Sick' => Leave::left($e, 'Sick'), 'Other' => Leave::left($e, 'Other')] : [],
            'docs' => $full && $this->tab === 'doc' && Documents::canView($me, $e) ? Document::where('employee_id', $e->id)->orderByDesc('id')->get() : collect(),
            'canDocs' => $full && Documents::canView($me, $e),
            'tenure' => $e->joined_on ? $e->joined_on->diffForHumans(today(), ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2]) : null,
        ]);
    }
}
