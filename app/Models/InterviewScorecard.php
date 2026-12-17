<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['interview_id', 'employee_id', 'score', 'recommendation', 'comment'])]
class InterviewScorecard extends Model
{
    public const RECOMMENDATIONS = ['Strong yes', 'Yes', 'No', 'Strong no'];

    public function interview(): BelongsTo
    {
        return $this->belongsTo(Interview::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
