<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProbationExtension extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['from_on' => 'date', 'to_on' => 'date'];
    }
}
