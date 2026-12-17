<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // HR-editable values (limits, windows, and later the payroll rates). Every change is audited.
        Schema::create('settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->string('value');
            $t->timestamps();
        });

        Schema::create('claims', function (Blueprint $t) {
            $t->id();
            $t->string('code', 12)->unique();                        // CL-001
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->string('type');                                       // App\Models\Claim::TYPES
            $t->unsignedBigInteger('amount_sen');
            $t->date('receipt_on');
            $t->string('description');
            $t->string('receipt_path')->nullable();
            $t->string('receipt_name')->nullable();
            // Pending Manager, Pending HR Check, Awaiting Payment, Paid, Rejected, Withdrawn
            $t->string('status')->default('Pending Manager');
            $t->foreignId('manager_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamp('manager_at')->nullable();
            $t->foreignId('checked_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamp('checked_at')->nullable();
            $t->unsignedBigInteger('approved_sen')->nullable();       // what the company pays
            $t->string('check_note')->nullable();
            $t->boolean('original_received')->default(false);        // dental and optical: original receipt reached HR
            $t->foreignId('paid_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamp('paid_at')->nullable();
            $t->string('payment_ref')->nullable();
            $t->foreignId('rejected_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamp('rejected_at')->nullable();
            $t->string('reject_reason')->nullable();
            $t->timestamps();
            $t->index(['employee_id', 'receipt_on']);
        });

        // Panel clinic visits, recorded by HR from the clinic statement
        Schema::create('panel_visits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->date('visit_on');
            $t->string('clinic');
            $t->string('kind');                                       // App\Models\PanelVisit::KINDS
            $t->unsignedBigInteger('bill_sen');
            $t->unsignedBigInteger('company_pays_sen')->default(0);
            $t->unsignedBigInteger('employee_pays_sen')->default(0);
            $t->string('letter_path')->nullable();                    // panel's official letter (further check-up or test)
            $t->string('letter_name')->nullable();
            $t->string('note')->nullable();
            $t->foreignId('recorded_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->boolean('voided')->default(false);
            $t->string('void_reason')->nullable();
            $t->foreignId('voided_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamps();
            $t->index(['employee_id', 'visit_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('panel_visits');
        Schema::dropIfExists('claims');
        Schema::dropIfExists('settings');
    }
};
