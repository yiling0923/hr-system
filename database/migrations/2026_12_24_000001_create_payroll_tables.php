<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_runs', function (Blueprint $t) {
            $t->id();
            $t->string('month', 7)->unique();                         // 2026-03
            $t->string('status')->default('Draft');                   // Draft, Pending Approval, Approved, Paid
            $t->foreignId('prepared_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamp('submitted_at')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->string('sent_back_note')->nullable();
            $t->foreignId('paid_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamp('paid_at')->nullable();
            $t->string('payment_note')->nullable();
            $t->timestamps();
        });

        Schema::create('pay_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pay_run_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('salary_sen');                     // monthly salary at the time
            $t->unsignedTinyInteger('paid_days');                     // calendar days paid (joiners and leavers)
            $t->unsignedTinyInteger('month_days');
            $t->unsignedBigInteger('basic_sen');                      // salary for the days paid
            $t->decimal('unpaid_days', 4, 1)->default(0);
            $t->unsignedBigInteger('unpaid_sen')->default(0);
            $t->unsignedSmallInteger('absent_days')->default(0);
            $t->unsignedBigInteger('absent_sen')->default(0);
            $t->unsignedInteger('short_minutes')->default(0);
            $t->unsignedBigInteger('short_sen')->default(0);
            $t->unsignedBigInteger('allowance_sen')->default(0);
            $t->unsignedBigInteger('bonus_sen')->default(0);
            $t->unsignedBigInteger('other_deduction_sen')->default(0);
            $t->string('adjust_note')->nullable();
            $t->bigInteger('gross_sen')->default(0);
            $t->unsignedBigInteger('epf_ee_sen')->default(0);
            $t->unsignedBigInteger('socso_ee_sen')->default(0);
            $t->unsignedBigInteger('eis_ee_sen')->default(0);
            $t->unsignedBigInteger('pcb_sen')->default(0);
            $t->boolean('pcb_overridden')->default(false);
            $t->unsignedBigInteger('epf_er_sen')->default(0);
            $t->unsignedBigInteger('socso_er_sen')->default(0);
            $t->unsignedBigInteger('eis_er_sen')->default(0);
            $t->bigInteger('net_sen')->default(0);
            $t->timestamps();
            $t->unique(['pay_run_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_lines');
        Schema::dropIfExists('pay_runs');
    }
};
