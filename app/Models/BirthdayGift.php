<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['employee_id', 'year', 'given_on', 'given_by', 'note', 'reward'])]
class BirthdayGift extends Model
{
    protected function casts(): array
    {
        return ['given_on' => 'date:Y-m-d'];
    }
}
