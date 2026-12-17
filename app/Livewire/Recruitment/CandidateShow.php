<?php

namespace App\Livewire\Recruitment;

use App\Enums\CandidateStage;
use App\Enums\Level;
use App\Models\Candidate;
use App\Models\Employee;
use App\Models\Interview;
use App\Models\InterviewScorecard;
use App\Rules\Money;
use App\Support\Audit;
use App\Support\Hiring;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Component;

/** One candidate: the pipeline, interviews and scorecards, rejecting, and the hire decision. */
class CandidateShow extends Component
{
    public Candidate $candidate;

    /** book | result | card | reject | hire | null */
    public ?string $modal = null;

    public ?int $interviewId = null;

    // book
    public string $bDate = '';

    public string $bTime = '10:00';

    public string $bMode = 'Online';

    public string $bLink = '';

    public string $bPlace = '';

    public array $bWho = [];

    // result
    public string $rResult = 'Passed';

    public string $rNote = '';

    // scorecard
    public string $cScore = '4';

    public string $cRec = 'Yes';

    public string $cNote = '';

    // reject
    public string $xReason = '';

    // hire
    public string $hKind = 'Probation';

    public string $hMonths = '3';

    public string $hStart = '';

    public string $hSalary = '';

    public string $hTeam = '';

    public function mount(Candidate $candidate): void
    {
        abort_unless(Auth::user()->employee->canViewCandidate($candidate), 403);
        $this->candidate = $candidate;
    }

    private function me(): Employee
    {
        return Auth::user()->employee;
    }

    private function manage(): bool
    {
        return $this->me()->canManageCandidate($this->candidate);
    }

    private function fresh(): Candidate
    {
        return $this->candidate = $this->candidate->fresh(['opening.department', 'interviews.interviewers', 'interviews.scorecards']);
    }

    public function close(): void
    {
        $this->modal = null;
        $this->resetValidation();
    }

    /** Round the next interview would be, or null when none can be booked now. */
    private function nextRound(): ?int
    {
        $c = $this->fresh();
        $ivs = $c->interviews;
        if (! $c->stage->isActive() || $c->stage === CandidateStage::HireDecision) {
            return null;
        }
        if ($ivs->isEmpty()) {
            return 1;
        }
        if ($ivs->count() === 1 && $ivs->first()->result === 'Passed') {
            return 2;
        }

        return null;
    }

    // ---- book an interview ----

    public function openBook(): void
    {
        abort_unless($this->manage() && $this->nextRound(), 403);
        $this->reset('bDate', 'bLink', 'bPlace', 'bWho');
        $this->bTime = '10:00';
        $this->bMode = 'Online';
        $this->bDate = today()->addDay()->format('Y-m-d');
        $opening = $this->candidate->opening;
        $this->bWho = array_filter([(string) $opening->manager_id]);
        $this->modal = 'book';
        $this->resetValidation();
    }

    public function saveBook(): void
    {
        abort_unless($this->manage(), 403);
        $round = $this->nextRound();
        abort_unless($round, 403);
        $this->validate([
            'bDate' => ['required', 'date_format:Y-m-d'],
            'bTime' => ['required', 'date_format:H:i'],
            'bMode' => ['required', 'in:Online,In person'],
            'bLink' => ['nullable', 'url', 'max:250'],
            'bPlace' => ['nullable', 'string', 'max:150'],
            'bWho' => ['required', 'array', 'min:1', 'max:6'],
            'bWho.*' => ['exists:employees,id'],
        ], ['bWho.required' => 'Choose at least one interviewer.', 'bWho.min' => 'Choose at least one interviewer.', 'bLink.url' => 'Enter a full link, starting with https://'], ['bDate' => 'date', 'bTime' => 'time']);

        $at = \Carbon\CarbonImmutable::createFromFormat('Y-m-d H:i', $this->bDate.' '.$this->bTime);
        if ($at->isPast()) {
            $this->addError('bDate', 'The interview must be in the future.');

            return;
        }

        DB::transaction(function () use ($round, $at) {
            $max = Interview::pluck('code')->map(fn ($c) => (int) preg_replace('/\D/', '', $c))->max() ?? 0;
            $iv = Interview::create(['code' => 'IV-'.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT), 'candidate_id' => $this->candidate->id, 'round' => $round, 'starts_at' => $at,
                'mode' => $this->bMode, 'link' => $this->bLink ?: null, 'place' => $this->bPlace ?: null, 'booked_by' => $this->me()->id]);
            $iv->interviewers()->sync(array_map('intval', $this->bWho));
            $this->candidate->update(['stage' => $round === 1 ? CandidateStage::Interview1 : CandidateStage::Interview2]);
            Audit::record('Interview Booked', $this->candidate->code, "{$this->candidate->name}: round {$round}, ".$at->format('j M y H:i').", {$this->bMode}; interviewers: ".Employee::whereIn('id', $this->bWho)->pluck('name')->implode(', '));
        });
        $this->close();
        $this->fresh();
        $this->dispatch('toast', message: "Interview round {$round} booked");
    }

    // ---- scorecard (each interviewer, once) ----

    public function openCard(int $interviewId): void
    {
        $iv = $this->interview($interviewId);
        abort_unless($iv->interviewers->contains('id', $this->me()->id) && ! $iv->result && ! $iv->scorecards->contains('employee_id', $this->me()->id), 403);
        $this->interviewId = $iv->id;
        $this->cScore = '4';
        $this->cRec = 'Yes';
        $this->cNote = '';
        $this->modal = 'card';
        $this->resetValidation();
    }

    public function saveCard(): void
    {
        $iv = $this->interview($this->interviewId);
        abort_unless($iv->interviewers->contains('id', $this->me()->id) && ! $iv->result && ! $iv->scorecards->contains('employee_id', $this->me()->id), 403);
        $this->validate([
            'cScore' => ['required', 'integer', 'between:1,5'],
            'cRec' => ['required', Rule::in(InterviewScorecard::RECOMMENDATIONS)],
            'cNote' => ['nullable', 'string', 'max:1000'],
        ], [], ['cScore' => 'score', 'cRec' => 'recommendation', 'cNote' => 'comment']);
        InterviewScorecard::create(['interview_id' => $iv->id, 'employee_id' => $this->me()->id, 'score' => (int) $this->cScore, 'recommendation' => $this->cRec, 'comment' => trim($this->cNote) ?: null]);
        Audit::record('Scorecard Submitted', $this->candidate->code, "{$this->candidate->name}, round {$iv->round}: {$this->cScore}/5, {$this->cRec}");
        $this->close();
        $this->fresh();
        $this->dispatch('toast', message: 'Scorecard saved');
    }

    // ---- record the result of an interview ----

    public function openResult(int $interviewId): void
    {
        abort_unless($this->manage() && ! $this->interview($interviewId)->result, 403);
        $this->interviewId = $interviewId;
        $this->rResult = 'Passed';
        $this->rNote = '';
        $this->modal = 'result';
        $this->resetValidation();
    }

    public function saveResult(): void
    {
        abort_unless($this->manage(), 403);
        $iv = $this->interview($this->interviewId);
        abort_if($iv->result, 403);
        $this->validate(['rResult' => ['required', 'in:Passed,Rejected'], 'rNote' => [$this->rResult === 'Rejected' ? 'required' : 'nullable', 'string', 'max:200']], ['rNote.required' => 'Give a reason for rejecting.'], ['rNote' => 'reason']);

        DB::transaction(function () use ($iv) {
            $iv->update(['result' => $this->rResult, 'result_by' => $this->me()->id, 'result_at' => now()]);
            if ($this->rResult === 'Rejected') {
                $reason = "Rejected after interview round {$iv->round}: ".trim($this->rNote);
                $this->candidate->update(['stage' => CandidateStage::Rejected, 'reject_reason' => $reason]);
                Audit::record('Candidate Rejected', $this->candidate->code, "{$this->candidate->name}. {$reason}");
            } else {
                Audit::record('Interview Result', $this->candidate->code, "{$this->candidate->name}: round {$iv->round} passed");
            }
        });
        $this->close();
        $this->fresh();
        $this->dispatch('toast', message: $this->rResult === 'Passed' ? 'Interview marked as passed' : 'Candidate rejected');
    }

    /** After a passed interview: move on to the hire decision (the second interview is optional). */
    public function toHireDecision(): void
    {
        abort_unless($this->manage(), 403);
        $c = $this->fresh();
        abort_unless(in_array($c->stage, [CandidateStage::Interview1, CandidateStage::Interview2], true) && $c->interviews->contains('result', 'Passed'), 403);
        $c->update(['stage' => CandidateStage::HireDecision]);
        Audit::record('Moved To Hire Decision', $c->code, $c->name);
        $this->fresh();
        $this->dispatch('toast', message: 'Ready for the hire decision');
    }

    // ---- reject ----

    public function openReject(): void
    {
        abort_unless($this->manage() && $this->fresh()->stage->isActive(), 403);
        $this->xReason = '';
        $this->modal = 'reject';
        $this->resetValidation();
    }

    public function saveReject(): void
    {
        abort_unless($this->manage() && $this->fresh()->stage->isActive(), 403);
        $this->validate(['xReason' => ['required', 'string', 'min:3', 'max:200']], [], ['xReason' => 'reason']);
        $this->candidate->update(['stage' => CandidateStage::Rejected, 'reject_reason' => trim($this->xReason)]);
        Audit::record('Candidate Rejected', $this->candidate->code, "{$this->candidate->name}. Reason: ".trim($this->xReason));
        $this->close();
        $this->fresh();
        $this->dispatch('toast', message: 'Candidate rejected');
    }

    // ---- the hire decision ----

    public function openHire(): void
    {
        abort_unless($this->manage() && $this->fresh()->stage === CandidateStage::HireDecision, 403);
        $this->hKind = 'Probation';
        $this->hMonths = '3';
        $this->hStart = today()->addDays(14)->format('Y-m-d');
        $this->hSalary = $this->candidate->expected_salary_sen ? number_format($this->candidate->expected_salary_sen / 100, 2, '.', '') : '';
        $this->hTeam = '';
        $this->modal = 'hire';
        $this->resetValidation();
    }

    public function saveHire()
    {
        abort_unless($this->manage() && $this->fresh()->stage === CandidateStage::HireDecision, 403);
        $this->validate([
            'hKind' => ['required', 'in:Probation,Intern'],
            'hMonths' => [$this->hKind === 'Intern' ? 'required' : 'nullable', 'in:3,6'],
            'hStart' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'hSalary' => ['required', new Money, fn ($a, $v, $fail) => (float) $v > 0 ?: $fail('Enter the monthly salary.')],
            'hTeam' => ['nullable', 'string', 'max:60'],
        ], ['hStart.after_or_equal' => 'The start date cannot be in the past.'], ['hKind' => 'type', 'hMonths' => 'internship length', 'hStart' => 'start date', 'hSalary' => 'salary']);

        $emp = Hiring::hire($this->candidate, [
            'kind' => $this->hKind, 'intern_months' => $this->hKind === 'Intern' ? (int) $this->hMonths : null,
            'start_on' => $this->hStart, 'salary_sen' => (int) round(((float) $this->hSalary) * 100), 'team' => trim($this->hTeam) ?: null,
        ], $this->me());

        session()->flash('status', "{$emp->name} hired as {$emp->code}. Onboarding started.");

        return $this->redirectRoute('onboarding', ['focus' => $emp->code]);
    }

    private function interview(?int $id): Interview
    {
        return Interview::with(['interviewers', 'scorecards'])->where('candidate_id', $this->candidate->id)->findOrFail($id);
    }

    public function render()
    {
        $me = $this->me();
        $c = $this->fresh();
        $manage = $me->canManageCandidate($c);
        $ivs = $c->interviews;
        $steps = [CandidateStage::Applied, CandidateStage::Interview1, CandidateStage::Interview2, CandidateStage::HireDecision, CandidateStage::Hired];
        $order = array_flip(array_map(fn ($s) => $s->value, $steps));
        $cur = $c->stage === CandidateStage::Rejected ? ($ivs->isEmpty() ? 0 : ($ivs->count() > 1 ? 2 : 1)) : ($order[$c->stage->value] ?? 0);

        return view('livewire.recruitment.candidate-show', [
            'me' => $me, 'c' => $c, 'manage' => $manage, 'ivs' => $ivs, 'steps' => $steps, 'cur' => $cur, 'order' => $order,
            'nextRound' => $manage ? $this->nextRound() : null,
            'canToHire' => $manage && in_array($c->stage, [CandidateStage::Interview1, CandidateStage::Interview2], true) && $ivs->contains('result', 'Passed'),
            'people' => $this->modal === 'book' ? Employee::active()->orderBy('name')->get()->filter(fn ($e) => $e->is_hr || $e->level->rank() <= Level::Senior1->rank())->values() : collect(),
            'recs' => InterviewScorecard::RECOMMENDATIONS,
            'cardIv' => in_array($this->modal, ['card', 'result'], true) && $this->interviewId ? $ivs->firstWhere('id', $this->interviewId) : null,
        ]);
    }
}
