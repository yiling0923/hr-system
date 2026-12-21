<?php

namespace App\Livewire\Recruitment;

use App\Enums\CandidateStage;
use App\Enums\Level;
use App\Models\Candidate;
use App\Models\Department;
use App\Models\Employee;
use App\Models\JobOpening;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Recruitment: candidates and job openings. */
class Index extends Component
{
    #[Url(except: 'candidates')]
    public string $tab = 'candidates';

    #[Url(except: 'active')]
    public string $view = 'active';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $opening = '';

    #[Url(except: '')]
    public string $stage = '';

    #[Url(except: '')]
    public string $source = '';

    #[Url(except: '')]
    public string $dept = '';

    #[Url(except: 'list')]
    public string $layout = 'list';

    /** Candidate shown in the quick-view drawer. */
    public ?int $peek = null;

    public string $peekTab = 'ov';

    /** @var array<int, string> */
    public array $selected = [];

    // bulk reject
    public bool $bulkRejecting = false;

    public string $bulkReason = '';

    // new-opening form
    public bool $openingForm = false;

    public string $oTitle = '';

    public string $oDept = '';

    public string $oLevel = 'Junior 1';

    public string $oHeadcount = '1';

    public string $oManager = '';

    // reject-opening form
    public ?int $rejectingOpening = null;

    public string $rejectNote = '';

    public function mount(): void
    {
        abort_unless(Auth::user()->employee->canRecruit(), 403);
    }

    private function me(): Employee
    {
        return Auth::user()->employee;
    }

    public function setTab(string $tab): void
    {
        $this->tab = $tab === 'openings' ? 'openings' : 'candidates';
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'opening', 'stage', 'source', 'dept');
    }

    public function setLayout(string $l): void
    {
        $this->layout = $l === 'board' ? 'board' : 'list';
    }

    public function peekCandidate(int $id): void
    {
        abort_unless(Auth::user()->employee->canViewCandidate(Candidate::findOrFail($id)), 403);
        $this->peek = $id;
        $this->peekTab = 'ov';
    }

    public function closePeek(): void
    {
        $this->peek = null;
    }

    /** Candidates the person may bulk-act on: ones they manage that are still in the pipeline. */
    private function bulkable(): \Illuminate\Support\Collection
    {
        $me = $this->me();

        return Candidate::with('opening')->whereIn('id', array_map('intval', $this->selected))->get()
            ->filter(fn (Candidate $c) => $c->stage->isActive() && $me->canManageCandidate($c))->values();
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    public function openBulkReject(): void
    {
        if ($this->bulkable()->isEmpty()) {
            $this->dispatch('toast', message: 'Select candidates first', error: true);

            return;
        }
        $this->bulkReason = '';
        $this->resetValidation();
        $this->bulkRejecting = true;
    }

    public function bulkReject(): void
    {
        $this->validate(['bulkReason' => ['required', 'string', 'min:3', 'max:200']], [], ['bulkReason' => 'reason']);
        $cs = $this->bulkable();
        foreach ($cs as $c) {
            $c->update(['stage' => CandidateStage::Rejected, 'reject_reason' => trim($this->bulkReason)]);
            Audit::record('Candidate Rejected', $c->code, "{$c->name}. Reason: ".trim($this->bulkReason).' (bulk)');
        }
        $this->selected = [];
        $this->bulkRejecting = false;
        $this->dispatch('toast', message: 'Rejected '.$cs->count().' candidates');
    }

    public function exportCsv()
    {
        $me = $this->me();
        $cs = Candidate::with('opening')->whereIn('id', array_map('intval', $this->selected))->get()->filter(fn (Candidate $c) => $me->canViewCandidate($c));
        if ($cs->isEmpty()) {
            $this->dispatch('toast', message: 'Nothing selected', error: true);

            return null;
        }
        Audit::record('Exported', 'candidates.csv', $cs->count().' rows exported');

        return response()->streamDownload(function () use ($cs, $me) {
            $o = fopen('php://output', 'w');
            fputcsv($o, ['ID', 'Name', 'IC number', 'Email', 'Opening', 'Source', 'Stage', 'Applied']);
            foreach ($cs as $c) {
                fputcsv($o, [$c->code, $c->name, $me->canManageCandidate($c) ? $c->id_number : \App\Support\IdNumber::mask($c->id_number), $c->email, $c->opening->title, $c->source, $c->stage->value, $c->applied_on->format('Y-m-d')]);
            }
            fclose($o);
        }, 'candidates.csv', ['Content-Type' => 'text/csv']);
    }

    /** Candidates this person manages (HR, GM, CEO: all; a Head: their department's openings) plus candidates they interview. */
    private function candidatesQuery(): Builder
    {
        $me = $this->me();
        $q = Candidate::with(['opening.department', 'interviews']);
        if (! $me->seesAll()) {
            $q->where(fn ($w) => $w->whereHas('opening', fn ($o) => $o->where('department_id', $me->department_id))
                ->orWhereHas('interviews.interviewers', fn ($i) => $i->where('employees.id', $me->id)));
        }

        return $q;
    }

    // ---- openings ----

    public function newOpening(): void
    {
        $me = $this->me();
        abort_unless($me->canRaiseOpening(), 403);
        $this->reset('oTitle', 'oLevel', 'oHeadcount', 'oManager');
        $this->oDept = $me->isHr() ? '' : (string) $me->department_id;
        $this->oManager = $this->defaultReportsTo($this->oDept);
        $this->oLevel = 'Junior 1';
        $this->oHeadcount = '1';
        $this->resetValidation();
        $this->openingForm = true;
    }

    /** Who a new hire in a department reports to: its Head of Department, else the GM. */
    /** Who a new hire can report to: senior people of the chosen department (and the GM when it has no Head). */
    private function reportsToChoices(): \Illuminate\Support\Collection
    {
        if ($this->oDept === '') {
            return collect();
        }
        $dept = Department::find($this->oDept);
        $senior = fn ($e) => $e->level->rank() <= Level::Senior1->rank();
        $list = Employee::active()->where('department_id', $this->oDept)->orderBy('name')->get()->filter($senior);
        if ($dept && ! $dept->head_employee_id) {
            $list = $list->concat(Employee::active()->where('level', Level::Gm->value)->get());
        }

        return $list->unique('id')->values();
    }

    private function defaultReportsTo(string $deptId): string
    {
        if ($deptId === '') {
            return '';
        }
        $head = Department::find($deptId)?->head_employee_id;

        return (string) ($head ?: Employee::where('level', Level::Gm->value)->value('id') ?: '');
    }

    public function updatedODept(): void
    {
        $this->oManager = $this->defaultReportsTo($this->oDept);
    }

    public function saveOpening(): void
    {
        $me = $this->me();
        $this->validate([
            'oTitle' => ['required', 'string', 'min:3', 'max:80'],
            'oDept' => ['required', 'exists:departments,id'],
            'oLevel' => ['required', 'in:'.implode(',', array_map(fn ($l) => $l->value, [Level::Head, Level::Senior2, Level::Senior1, Level::Junior2, Level::Junior1, Level::Intern]))],
            'oHeadcount' => ['required', 'integer', 'between:1,20'],
            'oManager' => ['nullable', 'exists:employees,id'],
        ], [], ['oTitle' => 'job title', 'oDept' => 'department', 'oLevel' => 'level', 'oHeadcount' => 'headcount']);
        abort_unless($me->canRaiseOpening((int) $this->oDept), 403);

        $dept = Department::find($this->oDept);
        $manager = $this->oManager ? Employee::find($this->oManager) : ($dept->head ?? Employee::where('level', Level::Gm->value)->first());
        $max = JobOpening::pluck('code')->map(fn ($c) => (int) preg_replace('/\D/', '', $c))->max() ?? 0;
        $o = JobOpening::create([
            'code' => 'JOB-'.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT), 'title' => trim($this->oTitle), 'department_id' => $dept->id,
            'level' => $this->oLevel, 'headcount' => (int) $this->oHeadcount, 'manager_id' => $manager?->id, 'status' => JobOpening::PENDING, 'requested_by' => $me->id,
        ]);
        Audit::record('Opening Requested', $o->code, "{$o->title} in {$dept->name}, {$o->headcount} headcount, waiting for the GM or CEO");
        $this->openingForm = false;
        $this->tab = 'openings';
        $this->dispatch('toast', message: "Opening {$o->code} sent for approval");
    }

    public function approveOpening(int $id): void
    {
        abort_unless($this->me()->canDecideOpening(), 403);
        $o = JobOpening::findOrFail($id);
        if ($o->status !== JobOpening::PENDING) {
            return;
        }
        $o->update(['status' => JobOpening::OPEN, 'decided_by' => $this->me()->id, 'decided_at' => now()]);
        Audit::record('Opening Approved', $o->code, $o->title);
        $this->dispatch('toast', message: "{$o->code} is open for candidates");
    }

    public function askRejectOpening(int $id): void
    {
        abort_unless($this->me()->canDecideOpening(), 403);
        $this->rejectingOpening = $id;
        $this->rejectNote = '';
        $this->resetValidation();
    }

    public function rejectOpening(): void
    {
        abort_unless($this->me()->canDecideOpening(), 403);
        $this->validate(['rejectNote' => ['required', 'string', 'min:3', 'max:200']], [], ['rejectNote' => 'reason']);
        $o = JobOpening::findOrFail($this->rejectingOpening);
        if ($o->status === JobOpening::PENDING) {
            $o->update(['status' => JobOpening::REJECTED, 'decided_by' => $this->me()->id, 'decided_at' => now(), 'decision_note' => trim($this->rejectNote)]);
            Audit::record('Opening Rejected', $o->code, $o->title.'. Reason: '.trim($this->rejectNote));
        }
        $this->rejectingOpening = null;
        $this->dispatch('toast', message: "{$o->code} rejected");
    }

    public function closeOpening(int $id): void
    {
        $me = $this->me();
        $o = JobOpening::findOrFail($id);
        abort_unless($me->seesAll() || ($me->isHead() && $o->department_id === $me->department_id), 403);
        if (in_array($o->status, [JobOpening::OPEN, JobOpening::PENDING], true)) {
            $o->update(['status' => JobOpening::CLOSED]);
            Audit::record('Opening Closed', $o->code, $o->title);
            $this->dispatch('toast', message: "{$o->code} closed");
        }
    }

    public function render()
    {
        $me = $this->me();
        $all = $this->candidatesQuery()->get();

        $searching = trim($this->search) !== '' || $this->stage !== '';
        $rows = $all->filter(fn (Candidate $c) => $searching ? true : match ($this->view) {
            'active' => $c->stage->isActive(), 'hired' => $c->stage === CandidateStage::Hired, 'rejected' => $c->stage === CandidateStage::Rejected, default => true,
        })
            ->when($this->dept, fn ($r) => $r->filter(fn ($c) => (string) $c->opening->department_id === $this->dept))
            ->when($this->opening, fn ($r) => $r->where('job_opening_id', (int) $this->opening))
            ->when($this->stage, fn ($r) => $r->filter(fn ($c) => $c->stage->value === $this->stage))
            ->when($this->source, fn ($r) => $r->where('source', $this->source))
            ->when(trim($this->search) !== '', function ($r) use ($me) {
                $t = mb_strtolower(trim($this->search));

                return $r->filter(fn (Candidate $c) => str_contains(mb_strtolower($c->name.' '.$c->code.' '.$c->opening->title.' '.$c->email), $t)
                    || ($me->canManageCandidate($c) && $c->id_number_hash === hash_hmac('sha256', Employee::normaliseId(trim($this->search)), config('app.key'))));
            })
            ->sortByDesc(fn ($c) => $c->applied_on->format('Y-m-d').$c->code)->values();

        $openings = JobOpening::with(['department', 'manager', 'requester'])->withCount('candidates')
            ->when(! $me->seesAll(), fn ($q) => $q->where('department_id', $me->department_id))
            ->orderByRaw("case status when 'Pending approval' then 0 when 'Open' then 1 else 2 end")->orderByDesc('id')->get();

        $boardStages = $searching || $this->view === 'all' ? CandidateStage::cases()
            : match ($this->view) { 'hired' => [CandidateStage::Hired], 'rejected' => [CandidateStage::Rejected], default => array_values(array_filter(CandidateStage::cases(), fn ($s) => $s->isActive())) };
        $bulkIds = $rows->filter(fn ($c) => $c->stage->isActive() && $me->canManageCandidate($c))->pluck('id')->map(fn ($i) => (string) $i)->all();

        return view('livewire.recruitment.index', [
            'me' => $me, 'searching' => $searching, 'boardStages' => $boardStages, 'bulkIds' => $bulkIds,
            'peekCand' => ($pc = $this->peek ? Candidate::with(['opening.department', 'interviews.interviewers', 'interviews.scorecards.employee', 'employee'])->find($this->peek) : null) && $me->canViewCandidate($pc) ? $pc : null,
            'rows' => $rows,
            'counts' => ['active' => $all->filter(fn ($c) => $c->stage->isActive())->count(), 'hired' => $all->where('stage', CandidateStage::Hired)->count(), 'rejected' => $all->where('stage', CandidateStage::Rejected)->count(), 'all' => $all->count()],
            'tiles' => [
                'Candidates' => $all->count(),
                'Interviewed' => $all->filter(fn ($c) => $c->interviews->isNotEmpty())->count(),
                'At Hire Decision' => $all->where('stage', CandidateStage::HireDecision)->count(),
                'Hired' => $all->where('stage', CandidateStage::Hired)->count(),
            ],
            'openOpenings' => $openings->where('status', JobOpening::OPEN),
            'openings' => $openings,
            'stages' => CandidateStage::cases(),
            'sources' => ['Referral', 'Job board', 'Walk-in', 'Agency', 'Other'],
            'departments' => $me->seesAll() ? Department::where('code', '!=', 'EXEC')->orderBy('name')->get() : Department::whereKey($me->department_id)->get(),
            'managers' => $this->reportsToChoices(),
            'levels' => [Level::Head, Level::Senior2, Level::Senior1, Level::Junior2, Level::Junior1, Level::Intern],
            'filtered' => $this->search !== '' || $this->opening !== '' || $this->stage !== '' || $this->source !== '' || $this->dept !== '',
            'canRaise' => $me->canRaiseOpening(),
            'canAdd' => $openings->where('status', JobOpening::OPEN)->isNotEmpty(),
        ]);
    }
}
