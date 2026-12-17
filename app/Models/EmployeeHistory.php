<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['employee_id', 'kind', 'text', 'effective_on', 'actor_id'])]
class EmployeeHistory extends Model
{
    protected $table = 'employee_history';

    protected function casts(): array
    {
        return ['effective_on' => 'date'];
    }
}
