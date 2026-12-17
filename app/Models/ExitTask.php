<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExitTask extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['done_at' => 'datetime'];
    }
}
