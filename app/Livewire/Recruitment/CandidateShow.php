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
use Livewire\WithFileUploads;

/** One candidate: the pipeline, interviews and scorecards, rejecting, and the hire decision. */
class CandidateShow extends Component
{
    use WithFileUploads;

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

    public string $bSearch = '';

    // result
    public string $rResult = 'Passed';

    public string $rNote = '';

    // scorecard: a score for each point, and an optional level for each language
    /** @var array<string, string|int> */
    public array $cScores = [];

    /** @var array<string, string|int> */
    public array $cLang = [];

    public string $cNote = '';

    // invite more people to a meeting
    /** @var array<int, string> */
    public array $iWho = [];

    public string $iSearch = '';

    // reject
    public string $xReason = '';

    // hire
    public string $hKind = 'Probation';

    public string $hMonths = '3';

    public string $hStart = '';

    public string $hSalary = '';

    public string $hTeam = '';

    /** A team that does not exist yet, typed when "New Team" is chosen. */
    public string $hTeamNew = '';

    public string $hLevel = 'Junior 1';

    /** The same form makes an offer (true) or hires straight away (false). */
    public bool $hOffer = false;

    public string $hValid = '';

    public string $hNote = '';

    public string $dReason = '';

    // result: the scorecard is filled in the same step
    /** @var array<string, string|int> */
    public array $rScores = [];

    /** @var array<string, string|int> */
    public array $rLang = [];

    public string $rCard = '';

    // edit interview
    public string $eDate = '';

    public string $eTime = '';

    public string $eMode = 'Online';

    public string $eLink = '';

    public string $ePlace = '';

    // replace resume
    public $newResume = null;

    // the "..." menu
    public bool $menu = false;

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
        return $this->candidate = $this->candidate->fresh(['opening.department', 'interviews.interviewers', 'interviews.scorecards.employee']);
    }

    public function close(): void
    {
        $this->modal = null;
        $this->menu = false;
        $this->resetValidation();
    }

    /** Round the next interview would be, or null when none can be booked now. */
    private function nextRound(): ?int
    {
        $c = $this->fresh();
        $ivs = $c->interviews;
        if (! $c->stage->isActive()) {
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
        $this->reset('bDate', 'bLink', 'bPlace', 'bWho', 'bSearch');
        $this->bTime = '10:00';
        $this->bMode = 'Online';
        $this->bDate = today()->addDay()->format('Y-m-d');
        $opening = $this->candidate->opening;
        $this->bWho = array_filter([(string) $opening->manager_id]);
        $this->modal = 'book';
        $this->resetValidation();
    }

    public function removeInterviewer(string $id): void
    {
        $this->bWho = array_values(array_filter($this->bWho, fn ($x) => (string) $x !== $id));
    }

    /** Who can interview: the opening's department (Senior 1 and above), plus whoever the opening reports to. */
    private function bookChoices()
    {
        $o = $this->candidate->opening;

        return Employee::active()->orderBy('name')->get()
            ->filter(fn ($e) => $e->id === (int) $o->manager_id || ($e->department_id === $o->department_id && $e->level->rank() <= Level::Senior1->rank()))->values();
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

        $allowed = $this->bookChoices()->pluck('id')->map(fn ($i) => (string) $i)->all();
        if (array_diff(array_map('strval', $this->bWho), $allowed)) {
            $this->addError('bWho', 'Choose interviewers from the '.$this->candidate->opening->department->name.' department.');

            return;
        }

        $at = \Carbon\CarbonImmutable::createFromFormat('Y-m-d H:i', $this->bDate.' '.$this->bTime);
        if ($at->isPast()) {
            $this->addError('bDate', 'The interview must be in the future.');

            return;
        }
        if ($this->bMode === 'Online' && trim($this->bLink) === '') {
            $this->addError('bLink', 'Add the meeting link, or switch to In person.');

            return;
        }

        DB::transaction(function () use ($round, $at) {
            $max = Interview::pluck('code')->map(fn ($c) => (int) preg_replace('/\D/', '', $c))->max() ?? 0;
            $iv = Interview::create(['code' => 'IV-'.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT), 'candidate_id' => $this->candidate->id, 'round' => $round, 'starts_at' => $at,
                'mode' => $this->bMode, 'link' => $this->bMode === 'Online' ? ($this->bLink ?: null) : null, 'place' => $this->bMode === 'Online' ? null : ($this->bPlace ?: null), 'booked_by' => $this->me()->id]);
            $iv->interviewers()->sync(array_map('intval', $this->bWho));
            $this->candidate->update(['stage' => $round === 1 ? CandidateStage::Interview1 : CandidateStage::Interview2]);
            Audit::record('Interview Booked', $this->candidate->code, "{$this->candidate->name}: round {$round}, ".$at->format('j M y H:i').", {$this->bMode}; interviewers: ".Employee::whereIn('id', $this->bWho)->pluck('name')->implode(', '));
        });
        $this->close();
        $this->fresh();
        $this->dispatch('toast', message: "Interview round {$round} booked");
    }

    // ---- scorecard (each interviewer, once) ----

    private function blankScores(): array
    {
        return array_fill_keys(array_keys(InterviewScorecard::CRITERIA), '4');
    }

    private function blankLang(): array
    {
        return array_fill_keys(InterviewScorecard::LANGUAGES, '');
    }

    /** Rules for the scores and languages of a scorecard form ($p is the property: cScores or rScores). */
    private function scoreRules(string $scores, string $lang): array
    {
        $rules = [];
        foreach (array_keys(InterviewScorecard::CRITERIA) as $k) {
            $rules["{$scores}.{$k}"] = ['required', 'integer', 'between:1,5'];
        }
        foreach (InterviewScorecard::LANGUAGES as $l) {
            $rules["{$lang}.{$l}"] = ['nullable', 'integer', 'between:1,5'];
        }

        return $rules;
    }

    /** The overall score is the average of the scores, rounded. */
    private function overall(array $scores): int
    {
        $v = array_map('intval', array_intersect_key($scores, InterviewScorecard::CRITERIA));

        return (int) max(1, min(5, round(array_sum($v) / max(1, count($v)))));
    }

    private function cleanLang(array $lang): array
    {
        $out = [];
        foreach (InterviewScorecard::LANGUAGES as $l) {
            if (($lang[$l] ?? '') !== '' && $lang[$l] !== null) {
                $out[$l] = (int) $lang[$l];
            }
        }

        return $out;
    }

    private function cleanScores(array $scores): array
    {
        $out = [];
        foreach (array_keys(InterviewScorecard::CRITERIA) as $k) {
            $out[$k] = (int) ($scores[$k] ?? 4);
        }

        return $out;
    }

    public function openCard(int $interviewId): void
    {
        $iv = $this->interview($interviewId);
        abort_unless($iv->interviewers->contains('id', $this->me()->id) && ! $iv->result && ! $iv->scorecards->contains('employee_id', $this->me()->id), 403);
        $this->interviewId = $iv->id;
        $this->cScores = $this->blankScores();
        $this->cLang = $this->blankLang();
        $this->cNote = '';
        $this->modal = 'card';
        $this->resetValidation();
    }

    public function saveCard(): void
    {
        $iv = $this->interview($this->interviewId);
        abort_unless($iv->interviewers->contains('id', $this->me()->id) && ! $iv->result && ! $iv->scorecards->contains('employee_id', $this->me()->id), 403);
        $this->validate($this->scoreRules('cScores', 'cLang') + ['cNote' => ['nullable', 'string', 'max:2000']], [], ['cNote' => 'notes']);
        $scores = $this->cleanScores($this->cScores);
        $overall = $this->overall($scores);
        InterviewScorecard::create(['interview_id' => $iv->id, 'employee_id' => $this->me()->id, 'score' => $overall, 'scores' => $scores, 'languages' => $this->cleanLang($this->cLang), 'comment' => trim($this->cNote) ?: null]);
        Audit::record('Scorecard Submitted', $this->candidate->code, "{$this->candidate->name}, round {$iv->round}: {$overall}/5");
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
        $this->rScores = $this->blankScores();
        $this->rLang = $this->blankLang();
        $this->rCard = '';
        $this->modal = 'result';
        $this->resetValidation();
    }

    public function saveResult(): void
    {
        abort_unless($this->manage(), 403);
        $iv = $this->interview($this->interviewId);
        abort_if($iv->result, 403);
        $this->validate([
            'rResult' => ['required', 'in:Passed,Rejected'],
            'rNote' => [$this->rResult === 'Rejected' ? 'required' : 'nullable', 'string', 'max:200'],
            'rCard' => ['nullable', 'string', 'max:2000'],
        ] + $this->scoreRules('rScores', 'rLang'), ['rNote.required' => 'Give a reason for rejecting.'], ['rNote' => 'reason', 'rCard' => 'notes']);
        $scores = $this->cleanScores($this->rScores);
        $overall = $this->overall($scores);

        DB::transaction(function () use ($iv, $scores, $overall) {
            $me = $this->me();
            if (! $iv->scorecards()->where('employee_id', $me->id)->exists()) {
                InterviewScorecard::create(['interview_id' => $iv->id, 'employee_id' => $me->id, 'score' => $overall, 'scores' => $scores, 'languages' => $this->cleanLang($this->rLang), 'comment' => trim($this->rCard) ?: null]);
            }
            $iv->update(['result' => $this->rResult, 'result_by' => $me->id, 'result_at' => now()]);
            if ($this->rResult === 'Rejected') {
                $reason = "Rejected after interview round {$iv->round}: ".trim($this->rNote);
                $this->candidate->update(['stage' => CandidateStage::Rejected, 'reject_reason' => $reason]);
                Audit::record('Candidate Rejected', $this->candidate->code, "{$this->candidate->name}. {$reason}");
            } else {
                $this->candidate->update(['stage' => CandidateStage::Reviewing]);
                Audit::record('Interview Result', $this->candidate->code, "{$this->candidate->name}: round {$iv->round} passed, {$overall}/5. Now reviewing.");
            }
        });
        $this->close();
        $this->fresh();
        $this->dispatch('toast', message: $this->rResult === 'Passed' ? 'Result saved. Now reviewing' : 'Candidate rejected');
    }

    /** After a passed interview: move on to the hire decision (the second interview is optional). */
    public function toHireDecision(): void
    {
        abort_unless($this->manage(), 403);
        $c = $this->fresh();
        abort_unless(in_array($c->stage, [CandidateStage::Interview1, CandidateStage::Interview2, CandidateStage::Reviewing], true) && $c->interviews->contains('result', 'Passed'), 403);
        $c->update(['stage' => CandidateStage::HireDecision]);
        Audit::record('Moved To Hire Decision', $c->code, $c->name);
        $this->fresh();
        $this->dispatch('toast', message: 'Ready for the hire decision');
    }

    // ---- invite more people to a meeting ----

    public function openInvite(int $interviewId): void
    {
        $iv = $this->interview($interviewId);
        abort_unless($this->manage() && ! $iv->result, 403);
        $this->interviewId = $iv->id;
        // only the opening's department; the Head of Department is ticked already (unless already invited)
        $head = $this->candidate->opening->department->head_employee_id;
        $this->iSearch = '';
        $this->iWho = $head && ! $iv->interviewers->contains('id', $head) ? [(string) $head] : [];
        $this->modal = 'invite';
        $this->resetValidation();
    }

    public function removeInvitee(string $id): void
    {
        $this->iWho = array_values(array_filter($this->iWho, fn ($x) => (string) $x !== $id));
    }

    public function saveInvite(): void
    {
        abort_unless($this->manage(), 403);
        $iv = $this->interview($this->interviewId);
        abort_if($iv->result, 403);
        $this->validate(['iWho' => ['required', 'array', 'min:1', 'max:6'], 'iWho.*' => ['exists:employees,id']], ['iWho.required' => 'Choose at least one person to invite.', 'iWho.min' => 'Choose at least one person to invite.'], []);
        $ids = Employee::active()->where('department_id', $this->candidate->opening->department_id)->whereIn('id', array_map('intval', $this->iWho))->pluck('id')->all();
        if (! $ids) {
            $this->addError('iWho', 'You can invite people from '.$this->candidate->opening->department->name.' only.');

            return;
        }
        $iv->interviewers()->syncWithoutDetaching($ids);
        Audit::record('Interview Invite', $this->candidate->code, "{$this->candidate->name}, round {$iv->round}: invited ".Employee::whereIn('id', $ids)->pluck('name')->implode(', '));
        $this->close();
        $this->fresh();
        $this->dispatch('toast', message: 'Invited to the interview');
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

    public function openHire(string $kind = 'Probation'): void
    {
        abort_unless($this->manage() && $this->fresh()->stage === CandidateStage::HireDecision, 403);
        // the type of hire follows the opening: an Intern opening hires an intern, any other opening hires on probation
        $this->hOffer = false;
        $this->hKind = $this->candidate->opening->level === 'Intern' ? 'Intern' : 'Probation';
        $this->hMonths = '3';
        $this->hLevel = in_array($this->candidate->opening->level, self::HIRE_LEVELS, true) ? $this->candidate->opening->level : 'Junior 1';
        $this->hStart = today()->addDays(14)->format('Y-m-d');
        $this->hSalary = $this->candidate->expected_salary_sen ? number_format($this->candidate->expected_salary_sen / 100, 2, '.', '') : '';
        $this->hTeam = '';
        $this->hTeamNew = '';
        $this->modal = 'hire';
        $this->resetValidation();
    }

    public const HIRE_LEVELS = ['Junior 1', 'Junior 2', 'Senior 1', 'Senior 2'];

    public function updatedHKind(): void
    {
        $this->hMonths = '3';
    }

    /** Check the hire / offer form and return what it holds. */
    private function checkedHireData(): array
    {
        $this->hKind = $this->candidate->opening->level === 'Intern' ? 'Intern' : 'Probation';
        $this->validate([
            'hKind' => ['required', 'in:Probation,Intern'],
            'hMonths' => ['required', $this->hKind === 'Intern' ? 'in:3,6' : 'in:1,2,3,4,5,6'],
            'hLevel' => [$this->hKind === 'Intern' ? 'nullable' : 'required', 'in:'.implode(',', self::HIRE_LEVELS)],
            'hStart' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'hSalary' => ['required', new Money, fn ($a, $v, $fail) => (float) $v > 0 ?: $fail('Enter the monthly salary.')],
            'hTeam' => ['nullable', 'string', 'max:60'],
            'hTeamNew' => [$this->hTeam === '__new' ? 'required' : 'nullable', 'string', 'max:60'],
            'hValid' => [$this->hOffer ? 'required' : 'nullable', 'date_format:Y-m-d', 'after_or_equal:today', fn ($a, $v, $fail) => ! $this->hOffer || ! $v || $v <= $this->hStart ?: $fail('The offer must end on or before the start date.')],
            'hNote' => ['nullable', 'string', 'max:500'],
        ], ['hStart.after_or_equal' => 'The start date cannot be in the past.', 'hValid.after_or_equal' => 'The offer cannot end in the past.'], ['hKind' => 'type', 'hMonths' => 'period', 'hLevel' => 'level', 'hStart' => 'start date', 'hSalary' => 'salary', 'hTeamNew' => 'team name', 'hValid' => 'offer end date']);

        return [
            'kind' => $this->hKind, 'months' => (int) $this->hMonths, 'level' => $this->hKind === 'Intern' ? null : $this->hLevel,
            'start_on' => $this->hStart, 'salary_sen' => (int) round(((float) $this->hSalary) * 100), 'team' => (trim($this->hTeam === '__new' ? $this->hTeamNew : $this->hTeam)) ?: null,
        ];
    }

    public function saveHire()
    {
        abort_unless($this->manage() && $this->fresh()->stage === CandidateStage::HireDecision, 403);
        if ($this->hOffer) {
            return $this->saveOffer();
        }
        $emp = Hiring::hire($this->candidate, $this->checkedHireData(), $this->me());

        return $this->afterHire($emp);
    }

    /** Employee created: e-mail the information form link and go to Onboarding. */
    private function afterHire(Employee $emp)
    {
        $sent = '';
        try {
            \App\Support\FormLinks::send($this->me(), $emp, null, true);
            $sent = " The information form link was e-mailed to {$emp->personal_email}.";
        } catch (\Throwable $e) {
            report($e);
            $sent = ' The information form link could not be sent: send it from Onboarding.';
        }
        session()->flash('status', "{$emp->name} hired as {$emp->code}. Onboarding started.".$sent);

        return $this->redirectRoute('onboarding', ['focus' => $emp->code, 'new' => 1]);
    }

    /** Make a fresh private link without e-mailing it, and hand it to the browser to copy. */
    public function copyFormLink(int $employeeId): void
    {
        $me = Auth::user()->employee;
        abort_unless($me->canFillInformationForm(), 403);
        $emp = \App\Models\Employee::findOrFail($employeeId);
        try {
            $s = \App\Support\FormLinks::send($me, $emp, null, false, false);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->dispatch('toast', message: $e->errors()['form'][0], error: true);

            return;
        }
        $this->dispatch('copy-link', url: $s->url);
    }

    public function resendForm(): void
    {
        abort_unless($this->me()->canFillInformationForm() && $this->candidate->employee, 403);
        try {
            \App\Support\FormLinks::send($this->me(), $this->candidate->employee);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->dispatch('toast', message: $e->errors()['form'][0], error: true);

            return;
        }
        $this->dispatch('toast', message: 'Link sent to '.$this->candidate->employee->personal_email);
    }

    // ---- the offer ----

    /** Open the form to make a written offer (the same fields as hiring, plus how long the offer stands). */
    public function openOffer(): void
    {
        $this->openHire();
        $this->hOffer = true;
        $this->hValid = today()->addDays(7)->format('Y-m-d');
        $this->hNote = '';
    }

    /** The Make Offer button: go to the hire decision (if not there yet) and open the offer form. */
    public function openOfferNow(): void
    {
        $this->openHireNow();
        $this->hOffer = true;
        $this->hValid = today()->addDays(7)->format('Y-m-d');
        $this->hNote = '';
    }

    private function saveOffer()
    {
        $d = $this->checkedHireData();
        $c = $this->candidate;
        $offer = \App\Models\JobOffer::create([
            'candidate_id' => $c->id, 'kind' => $d['kind'], 'months' => $d['months'], 'level' => $d['level'], 'start_on' => $d['start_on'], 'salary_sen' => $d['salary_sen'],
            'team' => $d['team'], 'valid_until' => $this->hValid, 'note' => trim($this->hNote) ?: null, 'status' => 'Sent', 'sent_by' => $this->me()->id, 'sent_at' => now(),
        ]);
        $c->update(['stage' => CandidateStage::Offer]);
        Audit::record('Offer Sent', $c->code, "{$c->name}: {$d['kind']}".($d['level'] ? ", {$d['level']}" : '').", RM{$offer->rm()}, starts ".$offer->start_on->format('j M y').', valid until '.$offer->valid_until->format('j M y'));
        $mailed = $this->mailOffer($offer);
        $this->close();
        $this->fresh();
        $this->dispatch('toast', message: $mailed ? "Offer sent to {$c->email}" : 'Offer saved. The e-mail could not be sent: download the letter and send it yourself.', error: ! $mailed);
    }

    private function mailOffer(\App\Models\JobOffer $offer): bool
    {
        try {
            \Illuminate\Support\Facades\Notification::route('mail', $this->candidate->email)->notify(new \App\Notifications\OfferLetter($offer));

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    private function activeOffer(): \App\Models\JobOffer
    {
        abort_unless($this->manage() && $this->fresh()->stage === CandidateStage::Offer, 403);

        return \App\Models\JobOffer::where('candidate_id', $this->candidate->id)->where('status', 'Sent')->latest('id')->firstOrFail();
    }

    public function resendOffer(): void
    {
        $offer = $this->activeOffer();
        $ok = $this->mailOffer($offer);
        $this->dispatch('toast', message: $ok ? 'Offer e-mailed again' : 'The e-mail could not be sent', error: ! $ok);
    }

    /** The candidate said yes: hire them with what the offer said. */
    public function acceptOffer()
    {
        $offer = $this->activeOffer();
        $start = $offer->start_on->lt(today()) ? today()->format('Y-m-d') : $offer->start_on->format('Y-m-d');
        $emp = Hiring::hire($this->candidate, ['kind' => $offer->kind, 'months' => $offer->months, 'level' => $offer->level, 'start_on' => $start, 'salary_sen' => $offer->salary_sen, 'team' => $offer->team], $this->me());
        Audit::record('Offer Accepted', $this->candidate->code, $this->candidate->name, $emp);

        return $this->afterHire($emp);
    }

    public function askDecline(): void
    {
        $this->activeOffer();
        $this->dReason = '';
        $this->modal = 'decline';
        $this->resetValidation();
    }

    public function declineOffer(): void
    {
        $offer = $this->activeOffer();
        $this->validate(['dReason' => ['required', 'string', 'min:3', 'max:200']], [], ['dReason' => 'reason']);
        $reason = trim($this->dReason);
        $offer->update(['status' => 'Declined', 'responded_at' => now(), 'response_note' => $reason]);
        $this->candidate->update(['stage' => CandidateStage::Rejected, 'reject_reason' => 'Offer declined: '.$reason]);
        Audit::record('Offer Declined', $this->candidate->code, "{$this->candidate->name}. Reason: {$reason}");
        $this->close();
        $this->fresh();
        $this->dispatch('toast', message: 'Offer marked as declined');
    }

    /** Take the offer back: the candidate returns to the hire decision. */
    public function withdrawOffer(): void
    {
        $offer = $this->activeOffer();
        $offer->update(['status' => 'Withdrawn', 'responded_at' => now()]);
        $this->candidate->update(['stage' => CandidateStage::HireDecision]);
        Audit::record('Offer Withdrawn', $this->candidate->code, $this->candidate->name);
        $this->close();
        $this->fresh();
        $this->dispatch('toast', message: 'Offer withdrawn');
    }

    /** The Hire button: go to the hire decision (if not there yet) and open the hire form straight away. */
    public function openHireNow(): void
    {
        abort_unless($this->manage(), 403);
        $c = $this->fresh();
        abort_unless(in_array($c->stage, [CandidateStage::Interview1, CandidateStage::Interview2, CandidateStage::Reviewing, CandidateStage::HireDecision], true) && $c->interviews->contains('result', 'Passed'), 403);
        if ($c->stage !== CandidateStage::HireDecision) {
            $c->update(['stage' => CandidateStage::HireDecision]);
            Audit::record('Moved To Hire Decision', $c->code, $c->name);
            $this->fresh();
        }
        $this->openHire();
    }

    // ---- edit / reschedule an interview ----

    public function openEditIv(int $interviewId): void
    {
        $iv = $this->interview($interviewId);
        abort_unless($this->manage() && ! $iv->result, 403);
        $this->interviewId = $iv->id;
        $this->eDate = $iv->starts_at->format('Y-m-d');
        $this->eTime = $iv->starts_at->format('H:i');
        $this->eMode = $iv->mode;
        $this->eLink = (string) $iv->link;
        $this->ePlace = (string) $iv->place;
        $this->modal = 'editiv';
        $this->resetValidation();
    }

    public function saveEditIv(): void
    {
        abort_unless($this->manage(), 403);
        $iv = $this->interview($this->interviewId);
        abort_if($iv->result, 403);
        $this->validate([
            'eDate' => ['required', 'date_format:Y-m-d'], 'eTime' => ['required', 'date_format:H:i'], 'eMode' => ['required', 'in:Online,In person'],
            'eLink' => ['nullable', 'url', 'max:250'], 'ePlace' => ['nullable', 'string', 'max:150'],
        ], ['eLink.url' => 'Enter a full link, starting with https://'], ['eDate' => 'date', 'eTime' => 'time', 'eLink' => 'meeting link', 'ePlace' => 'location']);
        if ($this->eMode === 'Online' && trim($this->eLink) === '') {
            $this->addError('eLink', 'Add the meeting link, or switch to In person.');

            return;
        }
        $at = \Carbon\CarbonImmutable::createFromFormat('Y-m-d H:i', $this->eDate.' '.$this->eTime);
        $ch = [];
        if (! $at->equalTo($iv->starts_at)) {
            $ch[] = 'rescheduled '.$iv->starts_at->format('j M y H:i').' to '.$at->format('j M y H:i');
        }
        if ($this->eMode !== $iv->mode) {
            $ch[] = "mode {$iv->mode} to {$this->eMode}";
        }
        $link = $this->eMode === 'Online' ? trim($this->eLink) : '';
        $place = $this->eMode === 'Online' ? '' : trim($this->ePlace);
        if ($link !== (string) $iv->link) {
            $ch[] = $link ? 'meeting link updated' : 'meeting link removed';
        }
        if ($place !== (string) $iv->place) {
            $ch[] = 'location updated';
        }
        if (! $ch) {
            $this->close();
            $this->dispatch('toast', message: 'Nothing changed');

            return;
        }
        $iv->update(['starts_at' => $at, 'mode' => $this->eMode, 'link' => $link ?: null, 'place' => $place ?: null]);
        Audit::record('Interview Updated', $this->candidate->code, "{$this->candidate->name}, round {$iv->round}: ".implode('; ', $ch));
        $this->close();
        $this->fresh();
        $this->dispatch('toast', message: 'Interview updated');
    }

    // ---- replace the resume ----

    public function openResume(): void
    {
        abort_unless($this->manage(), 403);
        $this->menu = false;
        $this->newResume = null;
        $this->modal = 'resume';
        $this->resetValidation();
    }

    public function saveResume(): void
    {
        abort_unless($this->manage(), 403);
        $this->validate(['newResume' => ['required', 'file', 'mimes:pdf,doc,docx', 'max:10240']], ['newResume.required' => 'Please attach a file.', 'newResume.mimes' => 'The resume must be a PDF or Word file.', 'newResume.max' => 'The resume must be 10 MB or smaller.'], ['newResume' => 'resume']);
        $c = $this->candidate;
        $old = $c->resume_path;
        $was = $c->resume_name;
        $ext = strtolower($this->newResume->getClientOriginalExtension() ?: 'pdf');
        $c->resume_name = mb_substr(preg_replace('/[^A-Za-z0-9._ \-]/', '', $this->newResume->getClientOriginalName()), 0, 120) ?: 'resume.'.$ext;
        $c->resume_path = $this->newResume->storeAs('resumes', bin2hex(random_bytes(12)).'.'.$ext, 'local');
        $c->save();
        if ($old) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($old);
        }
        Audit::record('Resume Replaced', $c->code, "{$c->name}: {$was} replaced by {$c->resume_name}");
        $this->newResume = null;
        $this->close();
        $this->fresh();
        $this->dispatch('toast', message: 'Resume updated');
    }

    public function toggleMenu(): void
    {
        $this->menu = ! $this->menu;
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
        $iv1 = $ivs->firstWhere('round', 1);
        $iv2 = $ivs->firstWhere('round', 2);
        $rej = $c->stage === CandidateStage::Rejected;
        $ivTxt = function ($v) {
            if ($v->result) {
                return $v->starts_at->format('j M y').' · '.$v->result;
            }

            return $v->starts_at->format('j M y').' · '.($v->starts_at->copy()->addHour()->isPast() ? 'Interview Done' : 'Scheduled');
        };
        // the steps: a second interview only appears once it has been booked
        $list = [['applied', 'Applied', $c->applied_on->format('j M y')], ['i1', $iv2 ? 'Interview 1' : 'Interview', $iv1 ? $ivTxt($iv1) : 'Not booked']];
        if ($iv2) {
            $list[] = ['i2', 'Interview 2', $ivTxt($iv2)];
        }
        $reviewDone = in_array($c->stage, [CandidateStage::HireDecision, CandidateStage::Offer, CandidateStage::Hired], true);
        $list[] = ['review', 'Reviewing', $reviewDone ? 'Reviewed' : ($c->stage === CandidateStage::Reviewing ? 'Review the result' : 'After the interview')];
        $list[] = ['hire', 'Hire Decision', in_array($c->stage, [CandidateStage::Hired, CandidateStage::Offer], true) ? 'Decided' : ($c->stage === CandidateStage::HireDecision ? 'Decide next step' : 'Pending')];
        $offerRow = $c->offer;
        $list[] = ['offer', 'Offer', match (true) {
            $c->stage === CandidateStage::Offer => 'Waiting for the reply',
            $offerRow?->status === 'Accepted' => 'Accepted',
            $offerRow?->status === 'Declined' => 'Declined',
            $c->stage === CandidateStage::Hired => 'No offer letter',
            default => 'Not yet',
        }];
        $list[] = ['hired', 'Hired', $c->employee ? $c->employee->code : 'Not yet'];
        $keys = array_column($list, 0);
        $curKey = match (true) {
            $c->stage === CandidateStage::Applied => 'applied',
            $c->stage === CandidateStage::Interview1 => 'i1',
            $c->stage === CandidateStage::Interview2 => 'i2',
            $c->stage === CandidateStage::Reviewing => 'review',
            $c->stage === CandidateStage::HireDecision => 'hire',
            $c->stage === CandidateStage::Offer => 'offer',
            $c->stage === CandidateStage::Hired => 'hired',
            $ivs->isEmpty() => 'applied',
            $ivs->last()->result === 'Rejected' => 'i'.min(2, $ivs->last()->round),
            default => 'review',
        };
        $cur = array_search($curKey, $keys, true);
        $cur = $cur === false ? 0 : $cur;
        $steps = array_map(fn ($row, $i) => ['label' => $row[1], 'sub' => $rej && $i === $cur ? 'Rejected' : $row[2], 'cls' => $rej ? ($i < $cur ? 'd' : ($i === $cur ? 'x' : '')) : ($c->stage === CandidateStage::Hired || $i < $cur ? 'd' : ($i === $cur ? 'c' : ''))], $list, array_keys($list));

        return view('livewire.recruitment.candidate-show', [
            'me' => $me, 'c' => $c, 'manage' => $manage, 'ivs' => $ivs, 'offer' => $c->offer, 'steps' => $steps, 'cur' => $cur, 'hireLevels' => self::HIRE_LEVELS,
            'nextRound' => $manage ? $this->nextRound() : null,
            'canToHire' => $manage && in_array($c->stage, [CandidateStage::Interview1, CandidateStage::Interview2, CandidateStage::Reviewing, CandidateStage::HireDecision], true) && $ivs->contains('result', 'Passed'),
            'people' => $this->modal === 'invite' ? Employee::active()->where('department_id', $c->opening->department_id)->orderByRaw('id = '.(int) ($c->opening->department->head_employee_id ?: 0).' desc')->orderBy('name')->get() : ($this->modal === 'book' ? $this->bookChoices() : collect()),
            'deptTeams' => $this->modal === 'hire' ? \App\Models\Employee::active()->where('department_id', $c->opening->department_id)->whereNotNull('team')->where('team', '!=', '')->distinct()->orderBy('team')->pluck('team') : collect(),
            'criteria' => InterviewScorecard::CRITERIA, 'languages' => InterviewScorecard::LANGUAGES,
            'cardIv' => in_array($this->modal, ['card', 'result', 'editiv', 'invite'], true) && $this->interviewId ? $ivs->firstWhere('id', $this->interviewId) : null,
        ]);
    }
}
