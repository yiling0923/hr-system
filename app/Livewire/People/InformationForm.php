<?php

namespace App\Livewire\People;

use App\Livewire\Concerns\EditsEmployeeDetails;
use App\Livewire\Concerns\InformationFormFields;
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
    use EditsEmployeeDetails;
    use InformationFormFields;
    use WithFileUploads;

    public Employee $employee;

    /** A form the person filled in and signed online, waiting for HR to check it. */
    public ?int $submissionId = null;

    public bool $returnOpen = false;

    public string $returnNote = '';

    // IX
    public $form = null;

    /** A new profile picture (optional). */
    public $photo = null;

    public bool $removePhoto = false;

    public function mount(Employee $employee): void
    {
        abort_unless(Auth::user()->employee->canFillInformationForm(), 403, 'Only HR can fill in the employee information form.');
        $this->employee = $employee;
        $d = $employee->details;

        $this->loadContact($employee, true);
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
            $this->passport_expires_on = $d->passport_expires_on?->format('Y-m-d') ?? '';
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

        foreach ($employee->education as $e) {
            $this->edu[] = ['kind' => $e->kind, 'school' => $e->school, 'location' => $e->location ?? '', 'from' => $e->from_month ?? '', 'to' => $e->to_month ?? '', 'graduated' => $e->graduated ? 'yes' : 'no', 'certificate' => $e->certificate ?? ''];
        }
        foreach ($employee->previousJobs as $j) {
            $this->jobs[] = ['employer' => $j->employer, 'title' => $j->title ?? '', 'email' => $j->email ?? '', 'phone' => $j->phone ?? '', 'address' => $j->address ?? '',
                'start_pay' => $j->start_pay_sen ? number_format($j->start_pay_sen / 100, 2, '.', '') : '', 'end_pay' => $j->end_pay_sen ? number_format($j->end_pay_sen / 100, 2, '.', '') : '',
                'from' => $j->from_month ?? '', 'to' => $j->to_month ?? '', 'duties' => $j->duties ?? '', 'reason_left' => $j->reason_left ?? ''];
        }
        foreach ($employee->references as $r) {
            $this->references[] = ['name' => $r->name, 'relationship' => $r->relationship ?? '', 'company' => $r->company ?? '', 'title' => $r->title ?? '', 'email' => $r->email ?? '', 'phone' => $r->phone ?? ''];
        }
        // show one empty row first when nothing is saved yet
        $this->edu = $this->edu ?: [self::blankEdu()];
        $this->jobs = $this->jobs ?: [self::blankJob()];
        $this->references = $this->references ?: [self::blankRef()];
        $this->emergency_more = $d && is_array($d->emergency_extra) ? $d->emergency_extra : [];
        $this->bank_account_name = (string) ($d->bank_account_name ?? '');

        if (($sub = \App\Support\FormLinks::current($employee)) && $sub->status === 'Submitted' && is_array($sub->payload)) {
            $this->submissionId = $sub->id;
            $this->fillForm($sub->payload);
        }
    }

    public function save()
    {
        $me = Auth::user()->employee;
        abort_unless($me->canFillInformationForm(), 403);
        $e = $this->employee;
        $sub = $this->submissionId ? \App\Models\FormSubmission::where('status', 'Submitted')->find($this->submissionId) : null;
        $hasForm = (bool) $e->details?->form_path || (bool) $sub;

        $this->tidyContact();
        $this->tidyForm();
        $rules = $this->formRules() + $this->contactRules(true) + ['photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'], 'form' => [$hasForm ? 'nullable' : 'required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240']];
        $this->validate($rules, ['form.required' => 'Please attach the scan of the signed form.', 'form.mimes' => 'The scan must be a PDF, JPG or PNG file.', 'form.max' => 'The scan must be 10 MB or smaller.', 'photo.image' => 'The profile picture must be a JPG, PNG or WebP image.', 'photo.mimes' => 'The profile picture must be a JPG, PNG or WebP image.', 'photo.max' => 'The profile picture must be 3 MB or smaller.'] + $this->contactMessages() + $this->formMessages(), $this->formAttributes());

        $this->applyContact($e, $me, true);

        DB::transaction(function () use ($e, $me, $hasForm, $sub) {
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
            if ($sub) {
                $name = 'Signed online by '.$sub->signed_name.' on '.$sub->signed_at->format('j M y H:i');
                $received = $sub->signed_at;
            }

            $photoPath = $e->photo_path;
            if ($this->photo) {
                $new = $this->photo->storeAs('employee-photos', $e->code.'-'.bin2hex(random_bytes(6)).'.'.strtolower($this->photo->getClientOriginalExtension() ?: 'jpg'), 'local');
                if ($photoPath) {
                    Storage::disk('local')->delete($photoPath);
                }
                $photoPath = $new;
            } elseif ($sub && $this->photo_pending !== '' && str_starts_with($this->photo_pending, 'employee-photos/pending-'.$e->code.'-') && Storage::disk('local')->exists($this->photo_pending)) {
                $final = 'employee-photos/'.$e->code.'-'.bin2hex(random_bytes(6)).'.'.pathinfo($this->photo_pending, PATHINFO_EXTENSION);
                Storage::disk('local')->move($this->photo_pending, $final);
                if ($photoPath) {
                    Storage::disk('local')->delete($photoPath);
                }
                $photoPath = $final;
            } elseif ($this->removePhoto && $photoPath) {
                Storage::disk('local')->delete($photoPath);
                $photoPath = null;
            }
            $e->update(['date_of_birth' => $this->date_of_birth, 'nationality' => trim($this->nationality), 'photo_path' => $photoPath]);
            EmployeeDetail::updateOrCreate(['employee_id' => $e->id], [
                'address' => $this->address, 'marital_status' => $this->marital_status, 'spouse_works' => $this->spouse_works === 'yes', 'children' => (int) $this->children,
                'available_on' => $this->available_on ?: null, 'employment_desired' => $this->employment_desired,
                'work_status' => $this->work_status, 'permit_no' => $this->work_status === 'Work permit' ? $this->permit_no : null, 'permit_expires_on' => $this->work_status === 'Work permit' ? $this->permit_expires_on : null, 'passport_expires_on' => $this->passport_expires_on ?: null,
                'worked_before' => $this->worked_before === 'yes', 'worked_before_from' => $this->worked_before === 'yes' ? ($this->worked_before_from ?: null) : null, 'worked_before_to' => $this->worked_before === 'yes' ? ($this->worked_before_to ?: null) : null,
                'convicted' => $this->convicted === 'yes', 'conviction_explanation' => $this->convicted === 'yes' ? $this->conviction_explanation : null,
                'highest_qualification' => $this->highest_qualification,
                'served' => $this->served === 'yes', 'service_branch' => $this->service_branch ?: null, 'service_rank' => $this->service_rank ?: null, 'service_from' => $this->service_from ?: null,
                'service_to' => $this->service_to ?: null, 'service_discharge' => $this->service_discharge ?: null, 'service_explanation' => $this->service_explanation ?: null,
                'emergency_name' => $this->emergency_name, 'emergency_relation' => $this->emergency_relation, 'emergency_phone' => $this->emergency_phone,
                'epf_pending' => $this->epf_pending, 'epf_no' => $this->epf_pending ? null : $this->digits($this->epf_no),
                'tax_pending' => $this->tax_pending, 'tax_no' => $this->tax_pending ? null : strtoupper($this->digits($this->tax_no)),
                'bank' => $this->bank, 'bank_account' => $this->digits($this->bank_account), 'bank_account_name' => trim($this->bank_account_name) ?: null,
                'emergency_extra' => collect($this->emergency_more)->filter(fn ($c) => trim($c['name']) !== '')->values()->all() ?: null,
                'form_path' => $path, 'form_name' => $name, 'form_received_at' => $received,
            ]);

            EmployeeEducation::where('employee_id', $e->id)->delete();
            foreach ($this->edu as $x) {
                if (trim($x['school']) === '') {
                    continue;
                }
                EmployeeEducation::create(['employee_id' => $e->id, 'kind' => isset(self::KINDS[$x['kind']]) ? $x['kind'] : 'other', 'school' => trim($x['school']), 'location' => $x['location'] ?: null, 'from_month' => $x['from'] ?: null, 'to_month' => $x['to'] ?: null, 'graduated' => $x['graduated'] === 'yes', 'certificate' => $x['certificate'] ?: null]);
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

            if ($sub) {
                $fresh = $e->fresh(['details', 'education', 'previousJobs', 'references', 'department']);
                $pdfPath = 'employee-forms/'.$e->code.'-'.bin2hex(random_bytes(8)).'.pdf';
                Storage::disk('local')->put($pdfPath, \App\Support\InformationFormPdf::make($fresh, $sub));
                $old = $e->details?->form_path;
                $e->details()->update(['form_path' => $pdfPath]);
                if ($old && $old !== $pdfPath) {
                    Storage::disk('local')->delete($old);
                }
                \App\Support\FormLinks::accept($sub, $me);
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

    public function openReturn(): void
    {
        abort_unless(Auth::user()->employee->canFillInformationForm() && $this->submissionId, 403);
        $this->returnNote = '';
        $this->resetValidation();
        $this->returnOpen = true;
    }

    public function sendBack()
    {
        $me = Auth::user()->employee;
        abort_unless($me->canFillInformationForm(), 403);
        $this->resetValidation();
        if (mb_strlen(trim($this->returnNote)) < 3) {
            $this->addError('returnNote', 'Say what the employee should correct.');

            return;
        }
        try {
            \App\Support\FormLinks::send($me, $this->employee, trim($this->returnNote));
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->addError('returnNote', $e->errors()['form'][0]);

            return;
        }
        session()->flash('status', 'Form returned to the employee');

        return $this->redirectRoute('onboarding');
    }

    public function render()
    {
        return view('livewire.people.information-form', ['e' => $this->employee, 'banks' => self::BANKS, 'kinds' => self::KINDS, 'hasForm' => (bool) $this->employee->details?->form_path || (bool) $this->submissionId]);
    }
}
