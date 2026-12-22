<?php

namespace App\Models;

use App\Enums\CandidateStage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['code', 'job_opening_id', 'name', 'email', 'phone', 'id_type', 'id_number', 'nationality', 'source', 'expected_salary_sen', 'notice_period', 'resume_path', 'resume_name', 'stage', 'applied_on', 'reject_reason', 'employee_id', 'created_by', 'referred_by'])]
class Candidate extends Model
{
    use Concerns\HasAvatar;

    protected function casts(): array
    {
        return ['stage' => CandidateStage::class, 'id_number' => 'encrypted', 'applied_on' => 'date'];
    }

    protected static function booted(): void
    {
        static::saving(function (Candidate $c) {
            if ($c->isDirty('id_number')) {
                $c->id_number_hash = $c->id_number ? hash_hmac('sha256', Employee::normaliseId($c->id_number), config('app.key')) : null;
            }
        });
    }

    public function opening(): BelongsTo
    {
        return $this->belongsTo(JobOpening::class, 'job_opening_id');
    }

    public function referrer(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Employee::class, 'referred_by')->withoutGlobalScope('people');
    }

    public function interviews(): HasMany
    {
        return $this->hasMany(Interview::class)->orderBy('round');
    }

    public function offers(): HasMany
    {
        return $this->hasMany(JobOffer::class)->orderByDesc('id');
    }

    /** The latest offer made to this candidate. */
    public function offer(): HasOne
    {
        return $this->hasOne(JobOffer::class)->latestOfMany();
    }

    public function decision(): HasOne
    {
        return $this->hasOne(HireDecision::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function idLabel(): string
    {
        return $this->id_type === 'passport' ? 'Passport Number' : 'IC Number';
    }
}
