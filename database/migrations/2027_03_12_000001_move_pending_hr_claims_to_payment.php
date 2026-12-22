<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** HR people's own claims no longer need a separate HR check: those already approved by their manager go straight to payment. */
return new class extends Migration
{
    public function up(): void
    {
        $hr = DB::table('employees')->where('is_hr', true)->pluck('id');
        $claims = DB::table('claims')->where('status', 'Pending HR Check')->whereIn('employee_id', $hr)->whereNotNull('manager_by')->get();
        foreach ($claims as $c) {
            DB::table('claims')->where('id', $c->id)->update([
                'status' => 'Awaiting Payment', 'checked_by' => $c->manager_by, 'checked_at' => $c->manager_at ?? now(),
                'approved_sen' => $c->approved_sen ?: $c->amount_sen, 'check_note' => 'HR claim: approved by the manager, no separate check',
            ]);
        }
    }

    public function down(): void
    {
    }
};
