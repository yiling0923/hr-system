<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PanelVisit extends Model
{
    /** kind => [covered by the RM700 limit, needs the panel's letter] */
    public const KINDS = [
        'Basic Consultation' => [true, false],
        'Basic Medication' => [true, false],
        'Further Check-Up Or Test (With Panel Letter)' => [true, true],
        'Pregnancy-Related' => [false, false],
        'Annual Check-Up' => [false, false],
        'Special Prescription' => [false, false],
        'Vitamins Or Supplements' => [false, false],
        'Vaccination' => [false, false],
        'Other Test (No Panel Letter)' => [false, false],
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['visit_on' => 'date:Y-m-d', 'voided' => 'boolean'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'recorded_by');
    }
}
