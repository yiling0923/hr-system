<?php

namespace App\Livewire\Concerns;

use App\Models\Employee;
use App\Models\EmployeeHistory;
use App\Rules\MalaysianPhone;
use App\Rules\Money;
use App\Rules\PersonName;
use App\Support\Audit;
use App\Support\IdNumber;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** The employment, contact, identity and pay fields of a person (the card at the top of Edit Details). The class must also have $employee, $nationality and $date_of_birth. */
trait EditsEmployeeDetails
{
    public string $name = '';

    public string $work_email = '';

    public string $personal_email = '';

    public string $phone = '';

    public string $team = '';

    public string $id_type = 'ic';

    public string $id_number = '';

    public string $salary = '';

    protected function loadContact(Employee $employee, bool $full): void
    {
        $this->name = $employee->name;
        $this->work_email = (string) $employee->work_email;
        $this->phone = (string) $employee->phone;
        $this->team = (string) $employee->team;
        if ($full) {
            $this->personal_email = (string) $employee->personal_email;
            $this->id_type = $employee->id_type;
            $this->id_number = (string) $employee->id_number;
            $this->nationality = $employee->nationality;
            $this->date_of_birth = $employee->date_of_birth?->format('Y-m-d') ?? '';
            $this->salary = number_format($employee->salary_sen / 100, 2, '.', '');
        }
    }

    /** Tidy what was typed: lower-case e-mails, phone with a dash, IC with dashes, passport in capitals. */
    protected function tidyContact(): void
    {
        $this->name = trim(preg_replace('/\s+/', ' ', $this->name));
        $this->work_email = strtolower(trim($this->work_email));
        $this->personal_email = strtolower(trim($this->personal_email));
        $this->team = trim($this->team);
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

    /** @return array<string, mixed> */
    protected function contactRules(bool $full): array
    {
        $rules = [
            'work_email' => ['nullable', 'email:filter', 'max:150', Rule::unique('employees', 'work_email')->ignore($this->employee->id)],
            'phone' => ['nullable', new MalaysianPhone],
            'team' => ['nullable', 'string', 'max:60'],
        ];
        if ($full) {
            $rules += [
                'name' => ['required', new PersonName],
                'personal_email' => ['nullable', 'email:filter', 'max:150'],
                'id_type' => ['required', 'in:ic,passport'],
                'id_number' => ['nullable', 'string', fn ($a, $v, $fail) => $this->checkContactId((string) $v, $fail)],
                'nationality' => ['required', 'string', 'max:60'],
                'date_of_birth' => [$this->id_type === 'passport' ? 'required' : 'nullable', 'date', 'before_or_equal:today'],
                'salary' => ['required', new Money],
            ];
        }

        return $rules;
    }

    protected function contactMessages(): array
    {
        return [
            'work_email.unique' => 'This work e-mail is already used by someone else.',
            'work_email.email' => 'Enter a valid e-mail address, e.g. name@company.com.',
            'personal_email.email' => 'Enter a valid e-mail address, e.g. name@company.com.',
            'date_of_birth.required' => 'Enter the date of birth from the passport.',
        ];
    }

    /** Write the changes, the audit entry and the job history. Returns the list of changed fields. */
    protected function applyContact(Employee $e, Employee $me, bool $full): array
    {
        $new = ['work_email' => $this->work_email ?: null, 'phone' => $this->phone ?: null, 'team' => $this->team ?: null];
        if ($full) {
            $dob = $this->date_of_birth ?: ($this->id_type === 'ic' && $this->id_number ? IdNumber::dateFromIc($this->id_number)?->format('Y-m-d') : null);
            $new += [
                'name' => $this->name,
                'personal_email' => $this->personal_email ?: null,
                'id_type' => $this->id_type,
                'id_number' => $this->id_number ?: null,
                'nationality' => trim($this->nationality),
                'date_of_birth' => $dob,
                'salary_sen' => (int) round(((float) $this->salary) * 100),
            ];
        }
        $labels = ['name' => 'name', 'work_email' => 'work e-mail', 'personal_email' => 'personal e-mail', 'phone' => 'phone', 'team' => 'team',
            'id_type' => 'ID type', 'id_number' => $this->id_type === 'passport' ? 'passport number' : 'IC number', 'nationality' => 'nationality',
            'date_of_birth' => 'date of birth', 'salary_sen' => 'salary'];
        $changed = [];
        $old = [];
        $newVals = [];
        foreach ($new as $field => $value) {
            $current = $e->{$field};
            $current = $current instanceof \DateTimeInterface ? $current->format('Y-m-d') : ($current instanceof \BackedEnum ? $current->value : $current);
            if ((string) $current !== (string) $value) {
                $changed[] = $field;
                // ID number and salary are not copied into the audit values: the line only says they changed
                $secret = in_array($field, ['id_number', 'salary_sen'], true);
                $old[$field] = $secret ? '(changed)' : $current;
                $newVals[$field] = $secret ? '(changed)' : $value;
            }
        }
        if (! $changed) {
            return [];
        }
        DB::transaction(function () use ($e, $new, $changed, $labels, $old, $newVals, $me) {
            $oldSalary = $e->salary_sen;
            $e->update($new);
            $words = implode(', ', array_map(fn ($f) => $labels[$f], $changed));
            Audit::record('Details Edited', $e->name, ucfirst($words).' updated', $e, $old, $newVals);
            $other = array_diff($changed, ['salary_sen']);
            if ($other) {
                EmployeeHistory::create(['employee_id' => $e->id, 'kind' => 'edit', 'text' => 'Details updated: '.implode(', ', array_map(fn ($f) => $labels[$f], $other)), 'effective_on' => today(), 'actor_id' => $me->id]);
            }
            if (in_array('salary_sen', $changed, true)) {
                EmployeeHistory::create(['employee_id' => $e->id, 'kind' => 'salary', 'text' => 'Salary RM '.number_format($oldSalary / 100, 2).' → RM '.number_format($e->salary_sen / 100, 2), 'effective_on' => today(), 'actor_id' => $me->id]);
            }
        });

        return $changed;
    }

    protected function checkContactId(string $v, \Closure $fail): void
    {
        if ($v === '') {
            return;
        }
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
        $owner = Employee::where('id_number_hash', $hash)->where('id', '!=', $this->employee->id)->first();
        if ($owner) {
            $fail('This '.($this->id_type === 'passport' ? 'passport' : 'IC').' number already belongs to '.$owner->name.' ('.$owner->code.').');
        }
    }
}
