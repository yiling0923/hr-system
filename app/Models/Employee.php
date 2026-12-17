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
    'probation_months', 'period_start', 'period_end', 'intern_months',
])]
class Employee extends Model
{
    protected function casts(): array
    {
        return [
            'level' => Level::class,
            'status' => EmploymentStatus::class,
            'is_hr' => 'boolean',
            'id_number' => 'encrypted',
            'date_of_birth' => 'date',
            'joined_on' => 'date',
            'last_working_day' => 'date',
            'period_start' => 'date',
            'period_end' => 'date',
        ];
    }

    protected static function booted(): void
    {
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

    public function initials(): string
    {
        $w = preg_split('/\s+/', trim(preg_replace('/\(.*?\)/', '', $this->name)));

        return mb_strtoupper(mb_substr($w[0], 0, 1).(count($w) > 1 ? mb_substr($w[1], 0, 1) : ''));
    }

    /** Avatar colours (light and dark), chosen from the name so a person always gets the same colour. */
    public function avatarStyle(): string
    {
        $pal = [['#dbeafe', '#1d4ed8'], ['#fce7f3', '#be185d'], ['#dcfce7', '#15803d'], ['#fef3c7', '#b45309'], ['#ede9fe', '#6d28d9'], ['#cffafe', '#0e7490'], ['#ffe4e6', '#be123c'], ['#e0e7ff', '#4338ca']];
        $dark = [['rgba(96,165,250,.22)', '#93c5fd'], ['rgba(244,114,182,.22)', '#f9a8d4'], ['rgba(74,222,128,.2)', '#86efac'], ['rgba(251,191,36,.2)', '#fcd34d'], ['rgba(167,139,250,.24)', '#c4b5fd'], ['rgba(34,211,238,.2)', '#67e8f9'], ['rgba(251,113,133,.22)', '#fda4af'], ['rgba(129,140,248,.24)', '#a5b4fc']];
        $h = 7;
        foreach (str_split($this->name) as $c) {
            $h = (($h * 31) + ord($c)) & 0xFFFFFFFF;
        }
        $i = $h % 8;

        return "background:{$pal[$i][0]};color:{$pal[$i][1]};--db:{$dark[$i][0]};--df:{$dark[$i][1]}";
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('status', '!=', EmploymentStatus::Exited->value);
    }
}
