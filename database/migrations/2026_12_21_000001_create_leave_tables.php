<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('public_holidays', function (Blueprint $t) {
            $t->id();
            $t->date('date')->unique();
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('leave_requests', function (Blueprint $t) {
            $t->id();
            $t->string('code', 12)->unique();                       // LV-001
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->string('type');                                     // Annual, Sick, Unpaid, Other, Birthday
            $t->date('from_on');
            $t->date('to_on');
            $t->decimal('days', 4, 1);                              // working days; 0.5 for a half day
            $t->string('half', 2)->nullable();                      // AM | PM
            $t->string('reason')->nullable();
            $t->string('status')->default('Pending');               // Pending, Approved, Rejected, Cancelled
            $t->foreignId('decided_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note')->nullable();
            $t->boolean('auto_recorded')->default(false);           // the CEO's own leave
            // sick leave: the medical certificate
            $t->string('mc_path')->nullable();
            $t->string('mc_name')->nullable();
            $t->boolean('mc_panel')->default(false);               // issued by a panel clinic
            $t->boolean('mc_bears_name')->default(false);          // bears the employee's name
            $t->string('mc_status')->nullable();                    // Pending check, Verified, Not acceptable
            $t->foreignId('mc_checked_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamp('mc_checked_at')->nullable();
            $t->timestamps();
            $t->index(['employee_id', 'from_on']);
        });

        // GM and HR acknowledge the notice when the CEO is away
        Schema::create('leave_acknowledgements', function (Blueprint $t) {
            $t->foreignId('leave_request_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->timestamp('acknowledged_at');
            $t->primary(['leave_request_id', 'employee_id']);
        });

        Schema::create('birthday_gifts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('year');
            $t->date('given_on');
            $t->foreignId('given_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->string('note')->nullable();
            $t->timestamps();
            $t->unique(['employee_id', 'year']);
        });
    }

    public function down(): void
    {
        foreach (['birthday_gifts', 'leave_acknowledgements', 'leave_requests', 'public_holidays'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
