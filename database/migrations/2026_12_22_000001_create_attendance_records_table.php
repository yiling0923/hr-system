<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->date('work_date');
            $t->string('check_in', 5)->nullable();                 // HH:MM, Asia/Kuala_Lumpur
            $t->string('check_out', 5)->nullable();
            $t->boolean('late')->default(false);                    // checked in after the latest arrival time
            // HR decides each short day: open, accepted as a full day, or deducted from pay
            $t->string('decision', 10)->default('open');            // open | accepted | deducted
            $t->unsignedSmallInteger('deduct_minutes')->nullable();
            $t->string('decision_reason')->nullable();
            $t->foreignId('decided_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            // only HR corrects times
            $t->foreignId('corrected_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->string('correction_reason')->nullable();
            $t->timestamps();
            $t->unique(['employee_id', 'work_date']);
            $t->index('work_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_records');
    }
};
