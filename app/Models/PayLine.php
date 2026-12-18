<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayLine extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['unpaid_days' => 'float', 'pcb_overridden' => 'boolean', 'intern' => 'boolean'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayRun::class, 'pay_run_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function deductionsSen(): int
    {
        return $this->epf_ee_sen + $this->socso_ee_sen + $this->eis_ee_sen + $this->pcb_sen + $this->other_deduction_sen;
    }

    public function employerSen(): int
    {
        return $this->epf_er_sen + $this->socso_er_sen + $this->eis_er_sen + $this->hrd_er_sen;
    }
}
