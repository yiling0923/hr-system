<?php

namespace App\Livewire\People;

use App\Models\Employee;
use App\Models\EmployeeDetail;
use App\Models\EmployeeEducation;
use App\Models\EmployeePreviousJob;
use App\Models\EmployeeReference;
use App\Rules\MalaysianPhone;
use App\Rules\Money;
use App\Rules\PersonName;
use App\Support\Audit;
use App\Support\Phone;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * The employee information form (sections I to IX). HR keys it in from the signed paper form and attaches the scan.
 * Saving ticks "form sent" and "form signed" on the onboarding checklist.
 */
class InformationForm extends Component
{
    use WithFileUploads;

    public Employee $employee;

    // I. personal
    public string $address = '';

    public string $nationality = 'Malaysian';

    public string $date_of_birth = '';

    public string $marital_status = 'Single';

    public string $spouse_works = 'no';

    public string $children = '0';

    public string $available_on = '';

    public string $employment_desired = 'Full-time';

    // II. eligibility
    public string $work_status = 'Citizen';

    public string $permit_no = '';

    public string $permit_expires_on = '';

    public string $worked_before = 'no';

    public string $worked_before_from = '';

    public string $worked_before_to = '';

    public string $convicted = 'no';

    public string $conviction_explanation = '';

    // III. education
    public string $highest_qualification = "Bachelor's degree";

    public array $edu = [];

    // IV, V
    public array $jobs = [];

    public array $references = [];

    // VI. service
    public string $served = 'no';

    public string $service_branch = '';

    public string $service_rank = '';

    public string $service_from = '';

    public string $service_to = '';

    public string $service_discharge = '';

    public string $service_explanation = '';

    // VII. emergency
    public string $emergency_name = '';

    public string $emergency_relation = 'Spouse';

    public string $emergency_phone = '';

    // VIII. statutory and bank
    public string $epf_no = '';

    public bool $epf_pending = false;

    public string $tax_no = '';

    public bool $tax_pending = false;

    public string $bank = 'Maybank';

    public string $bank_account = '';

    // IX
    public $form = null;

    public const BANKS = ['Maybank', 'CIMB Bank', 'Public Bank', 'RHB Bank', 'Hong Leong Bank', 'AmBank', 'Bank Islam', 'Bank Rakyat', 'BSN', 'Affin Bank', 'Alliance Bank', 'OCBC', 'UOB', 'HSBC', 'Standard Chartered'];

    public const KINDS = ['secondary' => 'Secondary School', 'college' => 'College / University', 'other' => 'Other Training'];

    public function mount(Employee $employee): void
    {
        abort_unless(Auth::user()->employee->canFillInformationForm(), 403, 'Only HR can fill in the employee information form.');
        $this->employee = $employee;
        $d = $employee->details;

        $this->nationality = $employee->nationality;
        $this->date_of_birth = $employee->date_of_birth?->format('Y-m-d') ?? '';
        $this->available_on = $d?->available_on?->format('Y-m-d') ?? $employee->joined_on?->format('Y-m-d') ?? '';
        if ($d) {
            foreach (['address', 'marital_status', 'employment_desired', 'work_status', 'permit_no', 'highest_qualification', 'service_branch', 'service_rank', 'service_from', 'service_to', 'service_discharge', 'service_explanation', 'emergency_name', 'emergency_relation', 'emergency_phone', 'bank', 'conviction_explanation'] as $f) {
                if ($d->{$f} !== null) {
                    $this->{$f} = (string) $d->{$f};
                }
            }
            $this->spouse_works = $d->spouse_works ? 'yes' : 'no';
            $this->children = (string) $d->children;
            $this->permit_expires_on = $d->permit_expires_on?->format('Y-m-d') ?? '';
            $this->worked_before = $d->worked_before ? 'yes' : 'no';
            $this->worked_before_from = $d->worked_before_from?->format('Y-m-d') ?? '';
            $this->worked_before_to = $d->worked_before_to?->format('Y-m-d') ?? '';
            $this->convicted = $d->convicted ? 'yes' : 'no';
            $this->served = $d->served ? 'yes' : 'no';
            $this->epf_pending = $d->epf_pending;
            $this->tax_pending = $d->tax_pending;
            $this->epf_no = (string) $d->epf_no;
            $this->tax_no = (string) $d->tax_no;
            $this->bank_account = (string) $d->bank_account;
        }

        $saved = $employee->education->keyBy('kind');
        foreach (array_keys(self::KINDS) as $k) {
            $e = $saved[$k] ?? null;
            $this->edu[$k] = ['school' => $e->school ?? '', 'location' => $e->location ?? '', 'from' => $e->from_month ?? '', 'to' => $e->to_month ?? '', 'graduated' => ($e->graduated ?? true) ? 'yes' : 'no', 'certificate' => $e->certificate ?? ''];
        }
        $jobs = $employee->previousJobs->values();
        for ($i = 0; $i < 3; $i++) {
            $j = $jobs[$i] ?? null;
            $this->jobs['j'.($i + 1)] = ['employer' => $j->employer ?? '', 'title' => $j->title ?? '', 'email' => $j->email ?? '', 'phone' => $j->phone ?? '', 'address' => $j->address ?? '',
                'start_pay' => $j?->start_pay_sen ? number_format($j->start_pay_sen / 100, 2, '.', '') : '', 'end_pay' => $j?->end_pay_sen ? number_format($j->end_pay_sen / 100, 2, '.', '') : '',
                'from' => $j->from_month ?? '', 'to' => $j->to_month ?? '', 'duties' => $j->duties ?? '', 'reason_left' => $j->reason_left ?? ''];
        }
        $refs = $employee->references->values();
        for ($i = 0; $i < 3; $i++) {
            $r = $refs[$i] ?? null;
            $this->references['r'.($i + 1)] = ['name' => $r->name ?? '', 'relationship' => $r->relationship ?? '', 'company' => $r->company ?? '', 'title' => $r->title ?? '', 'email' => $r->email ?? '', 'phone' => $r->phone ?? ''];
        }
    }

    private function digits(string $v): string
    {
        return preg_replace('/[\s-]/', '', $v);
    }

    public function save()
    {
        $me = Auth::user()->employee;
        abort_unless($me->canFillInformationForm(), 403);
        $e = $this->employee;
        $hasForm = (bool) $e->details?->form_path;

        // tidy
        $this->address = trim($this->address);
        $this->emergency_phone = trim($this->emergency_phone) !== '' && ($p = Phone::normalise($this->emergency_phone)) ? $p : trim($this->emergency_phone);
        foreach ($this->jobs as $i => $j) {
            if (trim($j['phone']) !== '' && ($p = Phone::normalise($j['phone']))) {
                $this->jobs[$i]['phone'] = $p;
            }
            $this->jobs[$i]['email'] = strtolower(trim($j['email']));
        }
        foreach ($this->references as $i => $r) {
            if (trim($r['phone']) !== '' && ($p = Phone::normalise($r['phone']))) {
                $this->references[$i]['phone'] = $p;
            }
            $this->references[$i]['email'] = strtolower(trim($r['email']));
        }

        $rules = [
            'address' => ['required', 'string', 'max:500'],
            'nationality' => ['required', 'string', 'max:60'],
            'date_of_birth' => ['required', 'date', 'before_or_equal:today', 'after:1930-01-01'],
            'marital_status' => ['required', 'in:Single,Married'],
            'spouse_works' => ['required', 'in:yes,no'],
            'children' => ['required', 'integer', 'between:0,20'],
            'available_on' => ['nullable', 'date'],
            'employment_desired' => ['required', 'in:Full-time,Part-time,Contract'],
            'work_status' => ['required', 'in:Citizen,Permanent resident,Work permit'],
            'permit_no' => [$this->work_status === 'Work permit' ? 'required' : 'nullable', 'string', 'max:40'],
            'permit_expires_on' => [$this->work_status === 'Work permit' ? 'required' : 'nullable', 'date', 'after:today'],
            'worked_before' => ['required', 'in:yes,no'],
            'worked_before_from' => ['nullable', 'date'],
            'worked_before_to' => ['nullable', 'date', 'after_or_equal:worked_before_from'],
            'convicted' => ['required', 'in:yes,no'],
            'conviction_explanation' => [$this->convicted === 'yes' ? 'required' : 'nullable', 'string', 'max:1000'],
            'highest_qualification' => ['required', 'in:SPM,Diploma,Bachelor\'s degree,Master\'s degree,Other'],
            'served' => ['required', 'in:yes,no'],
            'emergency_name' => ['required', new PersonName],
            'emergency_relation' => ['required', 'in:Spouse,Parent,Sibling,Child,Friend,Other'],
            'emergency_phone' => ['required', new MalaysianPhone],
            'epf_no' => [$this->epf_pending ? 'nullable' : 'required', fn ($a, $v, $fail) => ($v === '' || preg_match('/^\d{6,20}$/', $this->digits($v))) ?: $fail('Enter numbers only (6 to 20 digits).')],
            'tax_no' => [$this->tax_pending ? 'nullable' : 'required', fn ($a, $v, $fail) => ($v === '' || preg_match('/^[A-Za-z0-9]{6,20}$/', $this->digits($v))) ?: $fail('Enter letters and numbers only (6 to 20).')],
            'bank' => ['required', Rule::in(self::BANKS)],
            'bank_account' => ['required', fn ($a, $v, $fail) => preg_match('/^\d{6,20}$/', $this->digits((string) $v)) ?: $fail('Enter numbers only (6 to 20 digits).')],
            'form' => [$hasForm ? 'nullable' : 'required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'edu.*.school' => ['nullable', 'string', 'max:120'],
            'edu.*.from' => ['nullable', 'date_format:Y-m'],
            'edu.*.to' => ['nullable', 'date_format:Y-m'],
            'jobs.*.employer' => ['nullable', 'string', 'max:120'],
            'jobs.*.email' => ['nullable', 'email:filter'],
            'jobs.*.phone' => ['nullable', new MalaysianPhone],
            'jobs.*.start_pay' => ['nullable', new Money],
            'jobs.*.end_pay' => ['nullable', new Money],
            'jobs.*.from' => ['nullable', 'date_format:Y-m'],
            'jobs.*.to' => ['nullable', 'date_format:Y-m'],
            'references.*.name' => ['nullable', new PersonName],
            'references.*.email' => ['nullable', 'email:filter'],
            'references.*.phone' => ['nullable', new MalaysianPhone],
        ];
        $this->validate($rules, [
            'form.required' => 'Please attach the scan of the signed form.',
            'form.mimes' => 'The scan must be a PDF, JPG or PNG file.',
            'form.max' => 'The scan must be 10 MB or smaller.',
            'date_of_birth.required' => 'Enter the date of birth (from the IC or passport).',
            'jobs.*.email.email' => 'Enter a valid e-mail address.', 'references.*.email.email' => 'Enter a valid e-mail address.',
        ], ['epf_no' => 'EPF number', 'tax_no' => 'income tax number', 'bank_account' => 'account number', 'emergency_name' => 'emergency contact name', 'emergency_phone' => 'emergency contact phone', 'permit_expires_on' => 'work permit expiry']);

        DB::transaction(function () use ($e, $me, $hasForm) {
            $path = $e->details?->form_path;
            $name = $e->details?->form_name;
            $received = $e->details?->form_received_at;
            if ($this->form) {
                $ext = strtolower($this->form->getClientOriginalExtension() ?: 'pdf');
                $new = $this->form->storeAs('employee-forms', $e->code.'-'.bin2hex(random_bytes(8)).'.'.$ext, 'local');
                if ($path) {
                    Storage::disk('local')->delete($path);
                }
                $path = $new;
                $name = mb_substr(preg_replace('/[^A-Za-z0-9._ \-]/', '', $this->form->getClientOriginalName()), 0, 120) ?: 'signed-form.'.$ext;
                $received = now();
            }

            $e->update(['date_of_birth' => $this->date_of_birth, 'nationality' => trim($this->nationality)]);
            EmployeeDetail::updateOrCreate(['employee_id' => $e->id], [
                'address' => $this->address, 'marital_status' => $this->marital_status, 'spouse_works' => $this->spouse_works === 'yes', 'children' => (int) $this->children,
                'available_on' => $this->available_on ?: null, 'employment_desired' => $this->employment_desired,
                'work_status' => $this->work_status, 'permit_no' => $this->work_status === 'Work permit' ? $this->permit_no : null, 'permit_expires_on' => $this->work_status === 'Work permit' ? $this->permit_expires_on : null,
                'worked_before' => $this->worked_before === 'yes', 'worked_before_from' => $this->worked_before === 'yes' ? ($this->worked_before_from ?: null) : null, 'worked_before_to' => $this->worked_before === 'yes' ? ($this->worked_before_to ?: null) : null,
                'convicted' => $this->convicted === 'yes', 'conviction_explanation' => $this->convicted === 'yes' ? $this->conviction_explanation : null,
                'highest_qualification' => $this->highest_qualification,
                'served' => $this->served === 'yes', 'service_branch' => $this->service_branch ?: null, 'service_rank' => $this->service_rank ?: null, 'service_from' => $this->service_from ?: null,
                'service_to' => $this->service_to ?: null, 'service_discharge' => $this->service_discharge ?: null, 'service_explanation' => $this->service_explanation ?: null,
                'emergency_name' => $this->emergency_name, 'emergency_relation' => $this->emergency_relation, 'emergency_phone' => $this->emergency_phone,
                'epf_pending' => $this->epf_pending, 'epf_no' => $this->epf_pending ? null : $this->digits($this->epf_no),
                'tax_pending' => $this->tax_pending, 'tax_no' => $this->tax_pending ? null : strtoupper($this->digits($this->tax_no)),
                'bank' => $this->bank, 'bank_account' => $this->digits($this->bank_account),
                'form_path' => $path, 'form_name' => $name, 'form_received_at' => $received,
            ]);

            EmployeeEducation::where('employee_id', $e->id)->delete();
            foreach ($this->edu as $kind => $x) {
                if (trim($x['school']) === '') {
                    continue;
                }
                EmployeeEducation::create(['employee_id' => $e->id, 'kind' => $kind, 'school' => trim($x['school']), 'location' => $x['location'] ?: null, 'from_month' => $x['from'] ?: null, 'to_month' => $x['to'] ?: null, 'graduated' => $x['graduated'] === 'yes', 'certificate' => $x['certificate'] ?: null]);
            }
            EmployeePreviousJob::where('employee_id', $e->id)->delete();
            $n = 0;
            foreach ($this->jobs as $j) {
                if (trim($j['employer']) === '') {
                    continue;
                }
                EmployeePreviousJob::create(['employee_id' => $e->id, 'sort' => ++$n, 'employer' => trim($j['employer']), 'title' => $j['title'] ?: null, 'email' => $j['email'] ?: null, 'phone' => $j['phone'] ?: null, 'address' => $j['address'] ?: null,
                    'start_pay_sen' => $j['start_pay'] !== '' ? (int) round(((float) $j['start_pay']) * 100) : null, 'end_pay_sen' => $j['end_pay'] !== '' ? (int) round(((float) $j['end_pay']) * 100) : null,
                    'from_month' => $j['from'] ?: null, 'to_month' => $j['to'] ?: null, 'duties' => $j['duties'] ?: null, 'reason_left' => $j['reason_left'] ?: null]);
            }
            EmployeeReference::where('employee_id', $e->id)->delete();
            $n = 0;
            foreach ($this->references as $r) {
                if (trim($r['name']) === '') {
                    continue;
                }
                EmployeeReference::create(['employee_id' => $e->id, 'sort' => ++$n, 'name' => trim($r['name']), 'relationship' => $r['relationship'] ?: null, 'company' => $r['company'] ?: null, 'title' => $r['title'] ?: null, 'email' => $r['email'] ?: null, 'phone' => $r['phone'] ?: null]);
            }

            Audit::record($hasForm ? 'Information Form Updated' : 'Information Form Saved', $e->name, $hasForm ? 'Details updated' : 'Details keyed in and the signed form attached', $e);

            // saving the form means it was sent and came back signed
            if ($onb = $e->onboarding) {
                foreach (['form_sent', 'form_signed'] as $key) {
                    $t = $onb->tasks()->where('key', $key)->first();
                    if ($t && ! $t->done_at) {
                        $t->update(['done_at' => now(), 'done_by' => $me->id]);
                        Audit::record('Onboarding Task Done', $e->name, $t->title, $e);
                    }
                }
                $onb->load('employee');
                $onb->refreshStatus();
            }
        });

        session()->flash('status', 'Information form saved');

        return $this->redirectRoute('people.show', ['employee' => $e->code, 'tab' => 'app']);
    }

    public function render()
    {
        return view('livewire.people.information-form', ['e' => $this->employee, 'banks' => self::BANKS, 'kinds' => self::KINDS, 'hasForm' => (bool) $this->employee->details?->form_path]);
    }
}
