<?php

namespace App\Models;

use App\Enums\EmploymentStatus;
use App\Enums\Level;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'code', 'name', 'department_id', 'team', 'level', 'status', 'manager_id', 'is_hr', 'work_email', 'personal_email',
    'phone', 'id_type', 'id_number', 'nationality', 'date_of_birth', 'salary_sen', 'joined_on', 'last_working_day',
    'probation_months', 'period_start', 'period_end', 'intern_months', 'prev_level', 'promotion_snapshot', 'prev_status', 'is_system', 'photo_path',
])]
class Employee extends Model
{
    use Concerns\HasAvatar;

    protected function casts(): array
    {
        return [
            'level' => Level::class,
            'status' => EmploymentStatus::class,
            'is_hr' => 'boolean',
            'is_system' => 'boolean',
            'id_number' => 'encrypted',
            'date_of_birth' => 'date',
            'joined_on' => 'date',
            'last_working_day' => 'date',
            'promotion_snapshot' => 'array',
            'period_start' => 'date',
            'period_end' => 'date',
        ];
    }

    protected static function booted(): void
    {
        // System administrators are not people: every list, count, chart, payroll and search leaves them out.
        // Use Employee::withoutGlobalScope('people') (or the user->employee relation) to reach one.
        static::addGlobalScope('people', fn (Builder $q) => $q->where($q->getModel()->getTable().'.is_system', false));

        // The hash lets us find or reject a duplicate IC / passport without decrypting every row.
        static::saving(function (Employee $e) {
            if ($e->isDirty('id_number')) {
                $e->id_number_hash = $e->id_number ? hash_hmac('sha256', self::normaliseId($e->id_number), config('app.key')) : null;
            }
        });
    }

    public static function normaliseId(string $v): string
    {
        return strtoupper(preg_replace('/[\s-]/', '', $v));
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'manager_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Employee::class, 'manager_id');
    }

    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    public function onboarding(): HasOne
    {
        return $this->hasOne(Onboarding::class);
    }

    public function details(): HasOne
    {
        return $this->hasOne(EmployeeDetail::class);
    }

    public function education(): HasMany
    {
        return $this->hasMany(EmployeeEducation::class);
    }

    public function previousJobs(): HasMany
    {
        return $this->hasMany(EmployeePreviousJob::class)->orderBy('sort');
    }

    public function references(): HasMany
    {
        return $this->hasMany(EmployeeReference::class)->orderBy('sort');
    }

    public function extensions(): HasMany
    {
        return $this->hasMany(ProbationExtension::class);
    }

    public function exit(): HasOne
    {
        return $this->hasOne(EmployeeExit::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(EmployeeHistory::class);
    }

    // ---- who may open or edit whom ----

    /** Who can open a profile: CEO, GM, HR everyone; a Head their own department; everyone else only themselves. */
    public function canView(Employee $other): bool
    {
        if ($this->is($other) || $this->seesAll()) {
            return true;
        }

        return $this->isHead() && $this->department_id === $other->department_id;
    }

    /** Rows of the People list this person may see. */
    public function scopeVisibleTo(Builder $q, Employee $viewer): Builder
    {
        if ($viewer->seesAll()) {
            return $q;
        }

        return $viewer->isHead() ? $q->where('department_id', $viewer->department_id) : $q->where('id', $viewer->id);
    }

    /**
     * 'full'    HR, CEO, and the GM (except the CEO's record): every field on the details page.
     * 'limited' The GM editing the CEO, or a Head editing someone in their own department: work e-mail, phone and team only.
     * null      Nobody else.
     */
    public function editMode(Employee $target): ?string
    {
        if ($this->isHr() || $this->isCeo() || ($this->isGm() && ! $target->isCeo())) {
            return 'full';
        }
        if ($this->isGm() && $target->isCeo()) {
            return 'limited';
        }
        if ($this->isHead() && ! $this->is($target) && $this->department_id === $target->department_id) {
            return 'limited';
        }

        return null;
    }

    /** Who a person reports to when moved to a department: its Head, otherwise the GM, otherwise the CEO. */
    public static function defaultManagerFor(Employee $person, Department $dept): ?Employee
    {
        $head = $dept->head;
        if ($head && ! $head->is($person)) {
            return $head;
        }

        return self::where('level', Level::Gm->value)->where('id', '!=', $person->id)->first()
            ?? self::where('level', Level::Ceo->value)->where('id', '!=', $person->id)->first();
    }

    public function age(): ?int
    {
        return $this->date_of_birth?->age;
    }

    public function salaryRm(): string
    {
        return number_format($this->salary_sen / 100, 2);
    }

    public function idLabel(): string
    {
        return $this->id_type === 'passport' ? 'Passport Number' : 'IC Number';
    }

    // ---- recruitment rules (docs/FLOW.md section 1) ----

    /** Sees the Recruitment pages: HR, GM, CEO and Heads of Department. */
    /** Other people (not exited) with the same name once spaces and hyphens are ignored. */
    public function sameNameAs(): \Illuminate\Support\Collection
    {
        $n = str_replace([' ', '-'], '', mb_strtolower($this->name));

        return static::where('id', '!=', $this->id)->whereRaw("lower(replace(replace(name, ' ', ''), '-', '')) = ?", [$n])->get(['id', 'code', 'name']);
    }

    public function canRecruit(): bool
    {
        return $this->seesAll() || $this->isHead();
    }

    /** Manage (edit, book interviews, record results, reject, hire): HR, GM, CEO, and the Head of the opening's department. */
    public function canManageCandidate(Candidate $c): bool
    {
        return $this->seesAll() || ($this->isHead() && $c->opening->department_id === $this->department_id);
    }

    public function isInterviewerFor(Candidate $c): bool
    {
        return Interview::where('candidate_id', $c->id)->whereHas('interviewers', fn ($q) => $q->where('employees.id', $this->id))->exists();
    }

    public function canViewCandidate(Candidate $c): bool
    {
        return $this->canManageCandidate($c) || $this->isInterviewerFor($c);
    }

    /** HR can raise an opening for any department, a Head only for their own. The GM or CEO approves it. */
    public function canRaiseOpening(?int $departmentId = null): bool
    {
        return \App\Support\Permissions::allows('opening.raise', $this, null, $departmentId);
    }

    public function canDecideOpening(): bool
    {
        return \App\Support\Permissions::allows('opening.decide', $this);
    }

    // ---- probation, promotion and exits (docs/FLOW.md sections 3 and 9) ----

    /** Decide probation / internship: HR, GM, CEO, and the Head of the person's department. Never about oneself. */
    public function canDecideLifecycle(Employee $target): bool
    {
        if ($this->is($target)) {
            return false;
        }

        return \App\Support\Permissions::allows('lifecycle.decide', $this, $target);
    }

    /** Promote: HR, GM, CEO (the Permissions page can change this). */
    public function canPromote(Employee $target): bool
    {
        return ! $this->is($target) && \App\Support\Permissions::allows('promote', $this, $target);
    }

    /** Start an exit: HR, GM, CEO, or the Head for their own department. */
    public function canStartExit(Employee $target): bool
    {
        return $this->canDecideLifecycle($target);
    }

    /** Only HR keys in the employee information form; HR, GM and CEO can read it (the GM not for the CEO's record). */
    public function canFillInformationForm(): bool
    {
        return $this->isHr();
    }

    // ---- leave and time ----

    /** Could this person ever approve leave for $requester (at either step)? Used for who may see a request. Never your own. */
    public function canApproveLeave(Employee $requester): bool
    {
        if ($this->is($requester)) {
            return false;
        }

        return \App\Support\Permissions::allows('leave.approve1', $this, $requester) || \App\Support\Permissions::allows('leave.approve2', $this, $requester)
            || ($requester->isGm() && $this->isCeo()) || ($requester->isHr() && ($this->isGm() || $this->isCeo()));
    }

    /**
     * Leave is approved in two steps. Step 1: the Head of the person's department, or the GM when there is no Head (the CEO for the GM's own leave).
     * Step 2: HR (the GM or CEO for HR's own leave), and never the same person as step 1. Nobody decides about their own leave.
     */
    public function canDecideLeave(LeaveRequest $r): bool
    {
        $who = $r->employee;
        if ($r->status !== 'Pending' || $this->is($who)) {
            return false;
        }
        if ($r->stage <= 1) {
            return \App\Support\Permissions::allows('leave.approve1', $this, $who) || ($who->isGm() && $this->isCeo());
        }
        if ($r->first_by === $this->id && ! $this->isSystem()) {
            return false;
        }

        return \App\Support\Permissions::allows('leave.approve2', $this, $who) || ($who->isHr() && ($this->isGm() || $this->isCeo()));
    }

    /** First approval of a claim: their manager, the Head of their department, the GM or the CEO. HR checks claims in the next step, so HR does not approve here. Never your own. */
    public function canApproveClaim(Employee $claimant): bool
    {
        if ($this->is($claimant)) {
            return false;
        }

        return \App\Support\Permissions::allows('claim.approve', $this, $claimant);
    }

    /** Public holidays are managed by HR, the GM and the CEO. */
    public function canManageHolidays(): bool
    {
        return \App\Support\Permissions::allows('holidays.manage', $this);
    }

    /** Open the Permissions and Settings pages: system administrators always; the others as set on the Permissions page (CEO, GM, HR and Heads at first). */
    public function canOpenAdmin(): bool
    {
        return \App\Support\Permissions::allows('admin.open', $this);
    }

    // ---- who is who (the permission rules in docs/FLOW.md section 0) ----

    public function isCeo(): bool
    {
        return $this->level === Level::Ceo;
    }

    public function isGm(): bool
    {
        return $this->level === Level::Gm;
    }

    public function isHr(): bool
    {
        return $this->is_hr;
    }

    /** A system administrator account: can change anything in the system but is not a person (no place in lists, teams or the org chart). */
    public function isSystem(): bool
    {
        return (bool) $this->is_system;
    }

    public function isHead(): bool
    {
        return $this->level === Level::Head;
    }

    /** CEO, GM and HR see everyone. */
    public function seesAll(): bool
    {
        return $this->isCeo() || $this->isGm() || $this->isHr();
    }

    /** Salary, ID number and pay details of $other are visible to HR, GM, CEO and the person themselves (GM never sees the CEO's). */
    public function canSeeSensitive(Employee $other): bool
    {
        if ($this->is($other)) {
            return true;
        }
        if ($other->isCeo()) {
            return $this->isCeo() || $this->isHr();
        }

        return $this->seesAll();
    }

    /** Role words shown under the name. */
    public function roleLabel(): string
    {
        if ($this->isSystem()) {
            return 'System Admin';
        }

        if ($this->isHr()) {
            return 'HR Admin';
        }

        return match ($this->level) {
            Level::Ceo => 'CEO',
            Level::Gm => 'General Manager',
            Level::Head => 'Head of Dept',
            default => $this->level->value,
        };
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('status', '!=', EmploymentStatus::Exited->value);
    }
}
