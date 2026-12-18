<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line in a pay run's history ("Pay run created", "Approved", ...). */
class PayRunEvent extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
