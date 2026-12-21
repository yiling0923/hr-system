<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['SPM' => 'Secondary School (SPM)', "Bachelor's degree" => "Bachelor's Degree", "Master's degree" => "Master's Degree"] as $old => $new) {
            DB::table('employee_details')->where('highest_qualification', $old)->update(['highest_qualification' => $new]);
        }
    }

    public function down(): void
    {
    }
};
