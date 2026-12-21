<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['interview_id', 'employee_id', 'score', 'recommendation', 'comment', 'scores', 'languages'])]
class InterviewScorecard extends Model
{
    /** @deprecated kept only so old scorecards still display */
    public const RECOMMENDATIONS = ['Strong yes', 'Yes', 'No', 'Strong no'];

    /** What the interviewer scores, each from 1 (poor) to 5 (excellent). */
    public const CRITERIA = ['skills' => 'Skills And Knowledge', 'experience' => 'Relevant Experience', 'problem' => 'Problem Solving', 'communication' => 'Communication', 'teamwork' => 'Teamwork And Attitude'];

    /** Language levels, each optional, from 1 (basic) to 5 (fluent). */
    public const LANGUAGES = ['English', 'Bahasa Malaysia', 'Mandarin', 'Cantonese'];

    protected function casts(): array
    {
        return ['scores' => 'array', 'languages' => 'array'];
    }

    public function interview(): BelongsTo
    {
        return $this->belongsTo(Interview::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
