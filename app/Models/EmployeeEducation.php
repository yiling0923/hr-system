<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeEducation extends Model
{
    protected $table = 'employee_education';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['graduated' => 'boolean'];
    }
}
