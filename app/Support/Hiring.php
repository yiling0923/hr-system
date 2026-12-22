<?php

namespace App\Support;

use App\Enums\CandidateStage;
use App\Enums\EmploymentStatus;
use App\Enums\Level;
use App\Models\Candidate;
use App\Models\Employee;
use App\Models\EmployeeHistory;
use App\Models\HireDecision;
use App\Models\JobOpening;
use App\Models\Onboarding;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Hiring
{
    /** The next staff code: LN-052 after LN-051. */
    public static function nextEmployeeCode(): string
    {
        $max = Employee::pluck('code')->map(fn ($c) => (int) preg_replace('/\D/', '', $c))->max() ?? 0;

        return 'LN-'.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
    }

    /**
     * Save the hire decision: creates the employee and the onboarding checklist, closes the candidate and,
     * when the headcount is reached, the opening. There is no extra approval step.
     *
     * @param  array{kind: string, intern_months?: int|null, start_on: string, salary_sen: int, team?: string|null}  $d
     */
    public static function hire(Candidate $c, array $d, Employee $actor): Employee
    {
        return DB::transaction(function () use ($c, $d, $actor) {
            $c = Candidate::whereKey($c->id)->lockForUpdate()->with('opening.department')->firstOrFail();
            if (! in_array($c->stage, [CandidateStage::HireDecision, CandidateStage::Offer], true)) {
                throw ValidationException::withMessages(['kind' => 'This candidate is not at the hire decision stage.']);
            }
            if ($c->id_number && Employee::where('id_number_hash', $c->id_number_hash)->exists()) {
                throw ValidationException::withMessages(['kind' => 'Someone with this ID number is already an employee.']);
            }

            $opening = $c->opening;
            $intern = $d['kind'] === 'Intern';
            $start = \Carbon\CarbonImmutable::parse($d['start_on']);
            $months = (int) ($d['months'] ?? ($intern ? ($d['intern_months'] ?? 3) : config('hr.probation_months')));

            $emp = new Employee([
                'code' => self::nextEmployeeCode(),
                'name' => $c->name,
                'department_id' => $opening->department_id,
                'team' => $d['team'] ?: null,
                'level' => $intern ? Level::Intern : Level::from($d['level'] ?? $opening->level),
                'status' => $intern ? EmploymentStatus::Intern : EmploymentStatus::Probation,
                'personal_email' => $c->email,
                'phone' => $c->phone,
                'id_type' => $c->id_type,
                'id_number' => $c->id_number,
                'nationality' => $c->nationality,
                'date_of_birth' => $c->id_type === 'ic' && $c->id_number ? IdNumber::dateFromIc($c->id_number)?->format('Y-m-d') : null,
                'salary_sen' => $d['salary_sen'],
                'joined_on' => $start->format('Y-m-d'),
                'probation_months' => $intern ? null : $months,
                'intern_months' => $intern ? $months : null,
                'period_start' => $start->format('Y-m-d'),
                'period_end' => $start->addMonths($months)->format('Y-m-d'),
            ]);
            $manager = ($opening->manager && $opening->manager_id) ? $opening->manager : Employee::defaultManagerFor($emp, $opening->department);
            $emp->manager_id = $manager?->id;
            $emp->save();

            $onb = Onboarding::create(['employee_id' => $emp->id, 'status' => 'Open']);
            $i = 0;
            foreach (Onboarding::TASKS as $key => $title) {
                $onb->tasks()->create(['sort' => ++$i, 'key' => $key, 'title' => $title]);
            }

            HireDecision::create([
                'candidate_id' => $c->id, 'kind' => $d['kind'], 'intern_months' => $intern ? $months : null, 'start_on' => $start->format('Y-m-d'),
                'salary_sen' => $d['salary_sen'], 'team' => $d['team'] ?: null, 'decided_by' => $actor->id, 'employee_id' => $emp->id,
            ]);
            $c->update(['stage' => CandidateStage::Hired, 'employee_id' => $emp->id]);
            \App\Models\JobOffer::where('candidate_id', $c->id)->where('status', 'Sent')->update(['status' => 'Accepted', 'responded_at' => now(), 'employee_id' => $emp->id]);
            if ($opening->status === JobOpening::OPEN && $opening->hiredCount() >= $opening->headcount) {
                $opening->update(['status' => JobOpening::FILLED]);
            }

            EmployeeHistory::create(['employee_id' => $emp->id, 'kind' => 'hire', 'text' => ($intern ? "Joined as an intern ({$months} months)" : 'Joined on probation')." in {$opening->department->name}", 'effective_on' => $start->format('Y-m-d'), 'actor_id' => $actor->id]);
            Audit::record('Hire Decision', $emp->name, "{$c->code} hired as {$emp->level->value} in {$opening->department->name} ({$d['kind']}"
                .($intern ? ", {$months} months" : '').'), starts '.$start->format('j M y').'. Employee '.$emp->code.' and onboarding checklist created.', $emp, null, null, $actor);

            return $emp;
        });
    }
}
