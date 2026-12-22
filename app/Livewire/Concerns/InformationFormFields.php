<?php

namespace App\Livewire\Concerns;

use App\Rules\MalaysianPhone;
use App\Rules\Money;
use App\Rules\PersonName;
use App\Support\Phone;
use Illuminate\Validation\Rule;

/** The fields of the employee information form (sections I to VIII), shared by the HR page and the staff page. */
trait InformationFormFields
{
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

    public string $passport_expires_on = '';

    public string $worked_before = 'no';

    public string $worked_before_from = '';

    public string $worked_before_to = '';

    public string $convicted = 'no';

    public string $conviction_explanation = '';

    // III. education
    public string $highest_qualification = "Bachelor's Degree";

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

    /** Further emergency contacts: a list of name / relation / phone. */
    public array $emergency_more = [];

    // VIII. statutory and bank
    public string $epf_no = '';

    public bool $epf_pending = false;

    public string $tax_no = '';

    public bool $tax_pending = false;

    public string $bank = 'Maybank';

    public string $bank_account = '';

    public string $bank_account_name = '';

    /** A profile picture the employee uploaded from the private link, waiting for HR to accept the form. */
    public string $photo_pending = '';

    public const FIELDS = ['address', 'nationality', 'date_of_birth', 'marital_status', 'spouse_works', 'children', 'available_on', 'employment_desired', 'work_status', 'permit_no', 'permit_expires_on', 'passport_expires_on', 'worked_before', 'worked_before_from', 'worked_before_to', 'convicted', 'conviction_explanation', 'highest_qualification', 'edu', 'jobs', 'references', 'served', 'service_branch', 'service_rank', 'service_from', 'service_to', 'service_discharge', 'service_explanation', 'emergency_name', 'emergency_relation', 'emergency_phone', 'emergency_more', 'epf_no', 'epf_pending', 'tax_no', 'tax_pending', 'bank', 'bank_account', 'bank_account_name', 'photo_pending'];

    public const BANKS = ['Maybank', 'CIMB Bank', 'Public Bank', 'RHB Bank', 'Hong Leong Bank', 'AmBank', 'Bank Islam', 'Bank Rakyat', 'BSN', 'Affin Bank', 'Alliance Bank', 'OCBC', 'UOB', 'HSBC', 'Standard Chartered'];

    public const KINDS = ['secondary' => 'Secondary School', 'college' => 'College / University', 'other' => 'Other Training'];

    public static function blankEdu(string $kind = 'college'): array
    {
        return ['kind' => $kind, 'school' => '', 'location' => '', 'from' => '', 'to' => '', 'graduated' => 'yes', 'certificate' => ''];
    }

    public static function blankJob(): array
    {
        return ['employer' => '', 'title' => '', 'email' => '', 'phone' => '', 'address' => '', 'start_pay' => '', 'end_pay' => '', 'from' => '', 'to' => '', 'duties' => '', 'reason_left' => ''];
    }

    public static function blankRef(): array
    {
        return ['name' => '', 'relationship' => '', 'company' => '', 'title' => '', 'email' => '', 'phone' => ''];
    }

    public static function blankContact(): array
    {
        return ['name' => '', 'relation' => 'Parent', 'phone' => ''];
    }

    public function addEdu(): void
    {
        $this->edu[] = self::blankEdu();
    }

    public function removeEdu(int $i): void
    {
        unset($this->edu[$i]);
        $this->edu = array_values($this->edu);
    }

    public function addJob(): void
    {
        $this->jobs[] = self::blankJob();
    }

    public function removeJob(int $i): void
    {
        unset($this->jobs[$i]);
        $this->jobs = array_values($this->jobs);
    }

    public function addRef(): void
    {
        $this->references[] = self::blankRef();
    }

    public function removeRef(int $i): void
    {
        unset($this->references[$i]);
        $this->references = array_values($this->references);
    }

    public function addContact(): void
    {
        $this->emergency_more[] = self::blankContact();
    }

    public function removeContact(int $i): void
    {
        unset($this->emergency_more[$i]);
        $this->emergency_more = array_values($this->emergency_more);
    }

    /** Make the repeating sections lists of complete rows (old drafts used fixed keys). */
    protected function normaliseRows(): void
    {
        $edu = [];
        foreach ($this->edu as $k => $x) {
            $edu[] = array_merge(self::blankEdu(is_string($k) && isset(self::KINDS[$k]) ? $k : 'college'), (array) $x);
        }
        $this->edu = $edu;
        $this->jobs = array_map(fn ($x) => array_merge(self::blankJob(), (array) $x), array_values($this->jobs));
        $this->references = array_map(fn ($x) => array_merge(self::blankRef(), (array) $x), array_values($this->references));
        $this->emergency_more = array_map(fn ($x) => array_merge(self::blankContact(), (array) $x), array_values($this->emergency_more));
    }

    private function digits(string $v): string
    {
        return preg_replace('/[\s-]/', '', $v);
    }

    /** Tidy what was typed (phones, e-mails) before checking it. */
    protected function tidyForm(): void
    {
        $this->address = trim($this->address);
        $this->highest_qualification = \App\Models\EmployeeDetail::OLD_QUALIFICATIONS[$this->highest_qualification] ?? $this->highest_qualification;
        $this->normaliseRows();
        foreach ($this->emergency_more as $i => $c) {
            if (trim($c['phone']) !== '' && ($p = Phone::normalise($c['phone']))) {
                $this->emergency_more[$i]['phone'] = $p;
            }
        }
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

    }

    /** @return array<string, mixed> */
    protected function formRules(): array
    {
        return [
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
            'passport_expires_on' => ['nullable', 'date', 'after:today'],
            'permit_expires_on' => [$this->work_status === 'Work permit' ? 'required' : 'nullable', 'date', 'after:today'],
            'worked_before' => ['required', 'in:yes,no'],
            'worked_before_from' => ['nullable', 'date'],
            'worked_before_to' => ['nullable', 'date', 'after_or_equal:worked_before_from'],
            'convicted' => ['required', 'in:yes,no'],
            'conviction_explanation' => [$this->convicted === 'yes' ? 'required' : 'nullable', 'string', 'max:1000'],
            'highest_qualification' => ['required', Rule::in(\App\Models\EmployeeDetail::QUALIFICATIONS)],
            'served' => ['required', 'in:yes,no'],
            'emergency_name' => ['required', new PersonName],
            'emergency_relation' => ['required', 'in:Spouse,Parent,Sibling,Child,Friend,Other'],
            'emergency_phone' => ['required', new MalaysianPhone],
            'epf_no' => [$this->epf_pending ? 'nullable' : 'required', fn ($a, $v, $fail) => ($v === '' || preg_match('/^\d{6,20}$/', $this->digits($v))) ?: $fail('Enter numbers only (6 to 20 digits).')],
            'tax_no' => [$this->tax_pending ? 'nullable' : 'required', fn ($a, $v, $fail) => ($v === '' || preg_match('/^[A-Za-z0-9]{6,20}$/', $this->digits($v))) ?: $fail('Enter letters and numbers only (6 to 20).')],
            'bank' => ['required', Rule::in(self::BANKS)],
            'bank_account' => ['required', fn ($a, $v, $fail) => preg_match('/^\d{6,20}$/', $this->digits((string) $v)) ?: $fail('Enter numbers only (6 to 20 digits).')],
            'bank_account_name' => ['nullable', 'string', 'max:120'],
            'emergency_more.*.name' => ['nullable', new PersonName],
            'emergency_more.*.phone' => ['nullable', new MalaysianPhone],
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
    }

    protected function formMessages(): array
    {
        return [
            'date_of_birth.required' => 'Enter the date of birth (from the IC or passport).',
            'jobs.*.email.email' => 'Enter a valid e-mail address.', 'references.*.email.email' => 'Enter a valid e-mail address.',
        ];
    }

    protected function formAttributes(): array
    {
        return ['epf_no' => 'EPF number', 'tax_no' => 'income tax number', 'bank_account' => 'account number', 'emergency_name' => 'emergency contact name', 'emergency_phone' => 'emergency contact phone', 'permit_expires_on' => 'work permit expiry', 'passport_expires_on' => 'passport expiry'];
    }

    /** The answers as plain data (for a draft). */
    public function formData(): array
    {
        return $this->only(self::FIELDS);
    }

    public function fillForm(array $data): void
    {
        foreach (self::FIELDS as $f) {
            if (array_key_exists($f, $data)) {
                $this->{$f} = $data[$f];
            }
        }
        $this->normaliseRows();
    }
}
