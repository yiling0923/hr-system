<?php

namespace App\Livewire\Recruitment;

use App\Enums\CandidateStage;
use App\Models\Candidate;
use App\Models\Employee;
use App\Models\JobOpening;
use App\Rules\MalaysianPhone;
use App\Rules\Money;
use App\Rules\PersonName;
use App\Support\Audit;
use App\Support\IdNumber;
use App\Support\Phone;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;

/** Add or edit a candidate: a full page. Screening details only; the full employee form comes after the hire. */
class CandidateForm extends Component
{
    use WithFileUploads;

    public ?Candidate $candidate = null;

    public string $job_opening_id = '';

    public string $name = '';

    public string $id_type = 'ic';

    public string $id_number = '';

    public string $nationality = 'Malaysian';

    public string $phone = '';

    public string $email = '';

    public string $source = 'Referral';

    /** Who referred the candidate (an employee id), when the source is Referral. */
    public string $referred_by = '';

    public string $notice_period = '1 month';

    public string $expected = '';

    public $resume = null;

    public const SOURCES = ['Referral', 'Job board', 'Walk-in', 'Agency', 'Other'];

    public const NOTICE = ['Immediate', '1 week', '2 weeks', '1 month', '2 months', '3 months', 'Other'];

    public function mount(?Candidate $candidate = null): void
    {
        $me = Auth::user()->employee;
        if ($candidate?->exists) {
            abort_unless($me->canManageCandidate($candidate), 403);
            $this->candidate = $candidate;
            $this->job_opening_id = (string) $candidate->job_opening_id;
            $this->name = $candidate->name;
            $this->id_type = $candidate->id_type;
            $this->id_number = (string) $candidate->id_number;
            $this->nationality = $candidate->nationality;
            $this->phone = (string) $candidate->phone;
            $this->email = $candidate->email;
            $this->source = $candidate->source;
            $this->referred_by = (string) ($candidate->referred_by ?? '');
            $this->notice_period = (string) $candidate->notice_period;
            $this->expected = $candidate->expected_salary_sen ? number_format($candidate->expected_salary_sen / 100, 2, '.', '') : '';
        } else {
            abort_unless($me->canRecruit(), 403);
            $first = $this->openings()->first();
            abort_unless($first, 403, 'There are no open positions yet.');
            $this->job_opening_id = (string) $first->id;
        }
    }

    private function openings()
    {
        $me = Auth::user()->employee;

        return JobOpening::with('department')->where('status', JobOpening::OPEN)
            ->when(! $me->seesAll(), fn ($q) => $q->where('department_id', $me->department_id))->orderBy('title')->get();
    }

    private function tidy(): void
    {
        $this->name = trim(preg_replace('/\s+/', ' ', $this->name));
        $this->email = strtolower(trim($this->email));
        if ($this->phone !== '' && ($p = Phone::normalise($this->phone))) {
            $this->phone = $p;
        }
        $id = trim($this->id_number);
        if ($id !== '') {
            $this->id_number = $this->id_type === 'passport'
                ? (IdNumber::validPassport($id) ? IdNumber::formatPassport($id) : $id)
                : (IdNumber::validIc($id) ? IdNumber::formatIc($id) : $id);
        }
    }

    public function save()
    {
        $me = Auth::user()->employee;
        $isNew = ! $this->candidate;
        $this->tidy();

        $this->validate([
            'job_opening_id' => [$isNew ? 'required' : 'nullable', fn ($a, $v, $fail) => ! $isNew || $this->openings()->contains('id', (int) $v) ?: $fail('Choose an open position.')],
            'name' => ['required', new PersonName],
            'id_type' => ['required', 'in:ic,passport'],
            'id_number' => ['required', 'string', fn ($a, $v, $fail) => $this->checkId((string) $v, $fail)],
            'nationality' => ['required', 'string', 'max:60'],
            'phone' => ['nullable', new MalaysianPhone],
            'email' => ['required', 'email:filter', 'max:150', Rule::unique('candidates', 'email')->ignore($this->candidate?->id)],
            'source' => ['required', Rule::in(self::SOURCES)],
            'referred_by' => [$this->source === 'Referral' ? 'required' : 'nullable', Rule::exists('employees', 'id')],
            'notice_period' => ['required', Rule::in(self::NOTICE)],
            'expected' => ['nullable', new Money],
            'resume' => [$isNew ? 'required' : 'nullable', 'file', 'mimes:pdf,doc,docx', 'max:10240'],
        ], [
            'email.unique' => 'This e-mail already belongs to another candidate.',
            'resume.required' => 'Please attach a resume.',
            'resume.mimes' => 'The resume must be a PDF or Word file.',
            'resume.max' => 'The resume must be 10 MB or smaller.',
        ], ['id_number' => $this->id_type === 'passport' ? 'passport number' : 'IC number']);

        $data = [
            'name' => $this->name, 'email' => $this->email, 'phone' => $this->phone ?: null, 'id_type' => $this->id_type, 'id_number' => $this->id_number,
            'nationality' => trim($this->nationality), 'source' => $this->source, 'referred_by' => $this->source === 'Referral' ? (int) $this->referred_by : null, 'notice_period' => $this->notice_period,
            'expected_salary_sen' => $this->expected === '' ? 0 : (int) round(((float) $this->expected) * 100),
        ];

        if ($isNew) {
            $max = Candidate::pluck('code')->map(fn ($c) => (int) preg_replace('/\D/', '', $c))->max() ?? 0;
            $c = new Candidate($data + ['code' => 'CAN-'.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT), 'job_opening_id' => (int) $this->job_opening_id,
                'stage' => CandidateStage::Applied, 'applied_on' => today(), 'created_by' => $me->id]);
            $this->storeResume($c);
            $c->save();
            Audit::record('Candidate Added', $c->code, "{$c->name} for {$c->opening->title}; ".($c->id_type === 'passport' ? 'passport ' : 'IC ').IdNumber::mask($c->id_number).'; resume '.$c->resume_name);
            session()->flash('status', "Candidate {$c->code} added");

            return $this->redirectRoute('recruitment');
        }

        $c = $this->candidate;
        $labels = ['name' => 'name', 'email' => 'e-mail', 'phone' => 'phone', 'id_type' => 'ID type', 'id_number' => 'ID number', 'nationality' => 'nationality', 'source' => 'source', 'referred_by' => 'referral', 'notice_period' => 'notice period', 'expected_salary_sen' => 'expected salary'];
        $changed = [];
        foreach ($data as $f => $v) {
            if ((string) $c->{$f} !== (string) $v) {
                $changed[] = $labels[$f];
            }
        }
        $c->fill($data);
        if ($this->resume) {
            $old = $c->resume_path;
            $this->storeResume($c);
            $changed[] = 'resume replaced ('.$c->resume_name.')';
            if ($old) {
                Storage::disk('local')->delete($old);
            }
        }
        if (! $changed) {
            session()->flash('status', 'Nothing changed');

            return $this->redirectRoute('candidates.show', ['candidate' => $c->code]);
        }
        $c->save();
        Audit::record('Candidate Edited', $c->code, $c->name.': '.implode(', ', $changed).' updated');
        session()->flash('status', 'Candidate updated');

        return $this->redirectRoute('candidates.show', ['candidate' => $c->code]);
    }

    private function storeResume(Candidate $c): void
    {
        if (! $this->resume) {
            return;
        }
        $ext = strtolower($this->resume->getClientOriginalExtension() ?: 'pdf');
        $c->resume_name = mb_substr(preg_replace('/[^A-Za-z0-9._ \-]/', '', $this->resume->getClientOriginalName()), 0, 120) ?: 'resume.'.$ext;
        $c->resume_path = $this->resume->storeAs('resumes', bin2hex(random_bytes(12)).'.'.$ext, 'local');
    }

    private function checkId(string $v, \Closure $fail): void
    {
        if ($this->id_type === 'passport') {
            if (! IdNumber::validPassport($v)) {
                $fail('Enter a valid passport number: 6 to 12 letters and numbers, no symbols.');

                return;
            }
        } elseif (! IdNumber::validIc($v)) {
            $fail('Enter a valid IC number: 12 digits with a real birth date, e.g. 900101-14-5566.');

            return;
        }
        $hash = hash_hmac('sha256', Employee::normaliseId($v), config('app.key'));
        $cand = Candidate::where('id_number_hash', $hash)->when($this->candidate, fn ($q) => $q->where('id', '!=', $this->candidate->id))->first();
        if ($cand) {
            $fail("This number already belongs to candidate {$cand->name} ({$cand->code}).");

            return;
        }
        if ($emp = Employee::where('id_number_hash', $hash)->first()) {
            $fail("This number already belongs to {$emp->name} ({$emp->code}), who works here.");
        }
    }

    public function render()
    {
        $similar = collect();
        $n = mb_strtolower(preg_replace('/\s+/', ' ', trim($this->name)));
        if ($n !== '' && mb_strlen($n) >= 3) {
            $same = fn ($name) => ($m = mb_strtolower($name)) === $n || str_contains($m, $n) || str_contains($n, $m);
            $similar = Candidate::where('id', '!=', $this->candidate?->id ?? 0)->get(['name', 'code'])->filter(fn ($c) => $same($c->name))->map(fn ($c) => "candidate {$c->name} ({$c->code})")
                ->concat(Employee::get(['name', 'code'])->filter(fn ($e) => $same($e->name))->map(fn ($e) => "employee {$e->name} ({$e->code})"))->take(3)->values();
        }

        return view('livewire.recruitment.candidate-form', [
            'similar' => $this->candidate ? collect() : $similar,
            'isNew' => ! $this->candidate,
            'openings' => $this->candidate ? collect() : $this->openings(),
            'sources' => self::SOURCES,
            'referrers' => $this->source === 'Referral' ? Employee::active()->orderBy('name')->get(['id', 'name', 'code']) : collect(),
            'notices' => self::NOTICE,
        ]);
    }
}
