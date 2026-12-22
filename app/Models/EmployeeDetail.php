<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeDetail extends Model
{
    protected $guarded = [];

    public const QUALIFICATIONS = ['Secondary School (SPM)', 'O-Level', 'A-Level', 'STPM', 'Foundation / Matriculation', 'Diploma', "Bachelor's Degree", "Master's Degree", 'Doctorate (PhD)', 'Professional Certificate', 'Other'];

    /** Old saved answers used shorter names. */
    public const OLD_QUALIFICATIONS = ['SPM' => 'Secondary School (SPM)', "Bachelor's degree" => "Bachelor's Degree", "Master's degree" => "Master's Degree"];

    protected function casts(): array
    {
        return [
            'spouse_works' => 'boolean', 'worked_before' => 'boolean', 'convicted' => 'boolean', 'served' => 'boolean', 'epf_pending' => 'boolean', 'tax_pending' => 'boolean',
            'available_on' => 'date', 'permit_expires_on' => 'date', 'passport_expires_on' => 'date', 'worked_before_from' => 'date', 'worked_before_to' => 'date', 'form_received_at' => 'datetime',
            'emergency_extra' => 'array', 'epf_no' => 'encrypted', 'tax_no' => 'encrypted', 'bank_account' => 'encrypted',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
