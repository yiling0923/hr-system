<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Probation, promotion and exits. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $t) {
            // set while on promotion probation, so a failed promotion can be undone exactly
            $t->string('prev_level')->nullable();
            $t->json('promotion_snapshot')->nullable();   // {department_id, manager_id, team, head_of, moved_reports: [ids]}
            $t->string('prev_status')->nullable();        // status before an exit started (to cancel it)
        });

        Schema::create('probation_extensions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->date('from_on');
            $t->date('to_on');
            $t->unsignedTinyInteger('months');
            $t->string('reason')->nullable();
            $t->foreignId('decided_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('exits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('reason');                                  // Resignation, Internship ended, Probation not passed, Termination, End of contract, Other
            $t->date('last_working_day');
            $t->string('status')->default('Open');                // Open, Completed, Cancelled
            $t->foreignId('started_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('exit_tasks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('exit_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('sort');
            $t->string('title');
            $t->timestamp('done_at')->nullable();
            $t->foreignId('done_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exit_tasks');
        Schema::dropIfExists('exits');
        Schema::dropIfExists('probation_extensions');
        Schema::table('employees', fn (Blueprint $t) => $t->dropColumn(['prev_level', 'promotion_snapshot', 'prev_status']));
    }
};
