<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['onboarding_id', 'sort', 'key', 'title', 'done_at', 'done_by'])]
class OnboardingTask extends Model
{
    protected function casts(): array
    {
        return ['done_at' => 'datetime'];
    }
}
