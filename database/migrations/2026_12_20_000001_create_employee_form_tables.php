<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The employee information form (sections I to IX), kept apart from `employees` so access can be limited to HR, GM and CEO. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_details', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->unique()->constrained()->cascadeOnDelete();
            // I. personal
            $t->text('address')->nullable();
            $t->string('marital_status', 20)->nullable();
            $t->boolean('spouse_works')->default(false);
            $t->unsignedTinyInteger('children')->default(0);
            $t->date('available_on')->nullable();
            $t->string('employment_desired', 20)->nullable();
            // II. eligibility
            $t->string('work_status', 30)->nullable();           // Citizen, Permanent resident, Work permit
            $t->string('permit_no', 40)->nullable();
            $t->date('permit_expires_on')->nullable();
            $t->boolean('worked_before')->default(false);
            $t->date('worked_before_from')->nullable();
            $t->date('worked_before_to')->nullable();
            $t->boolean('convicted')->default(false);
            $t->text('conviction_explanation')->nullable();
            // III. highest qualification (the school rows are in employee_education)
            $t->string('highest_qualification', 40)->nullable();
            // VI. armed forces or police (optional)
            $t->boolean('served')->default(false);
            $t->string('service_branch')->nullable();
            $t->string('service_rank')->nullable();
            $t->string('service_from', 7)->nullable();
            $t->string('service_to', 7)->nullable();
            $t->string('service_discharge')->nullable();
            $t->text('service_explanation')->nullable();
            // VII. emergency contact
            $t->string('emergency_name')->nullable();
            $t->string('emergency_relation', 30)->nullable();
            $t->string('emergency_phone', 30)->nullable();
            // VIII. statutory numbers and bank (encrypted)
            $t->text('epf_no')->nullable();
            $t->boolean('epf_pending')->default(false);
            $t->text('tax_no')->nullable();
            $t->boolean('tax_pending')->default(false);
            $t->string('bank', 60)->nullable();
            $t->text('bank_account')->nullable();
            // IX. signed form scan
            $t->string('form_path')->nullable();
            $t->string('form_name')->nullable();
            $t->timestamp('form_received_at')->nullable();
            $t->timestamps();
        });

        Schema::create('employee_education', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 12);                               // secondary, college, other
            $t->string('school')->nullable();
            $t->string('location')->nullable();
            $t->string('from_month', 7)->nullable();
            $t->string('to_month', 7)->nullable();
            $t->boolean('graduated')->default(true);
            $t->string('certificate')->nullable();
            $t->timestamps();
            $t->unique(['employee_id', 'kind']);
        });

        Schema::create('employee_previous_jobs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('sort');
            $t->string('employer');
            $t->string('title')->nullable();
            $t->string('email')->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('address')->nullable();
            $t->unsignedBigInteger('start_pay_sen')->nullable();
            $t->unsignedBigInteger('end_pay_sen')->nullable();
            $t->string('from_month', 7)->nullable();
            $t->string('to_month', 7)->nullable();
            $t->text('duties')->nullable();
            $t->string('reason_left')->nullable();
            $t->timestamps();
        });

        Schema::create('employee_references', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('sort');
            $t->string('name');
            $t->string('relationship')->nullable();
            $t->string('company')->nullable();
            $t->string('title')->nullable();
            $t->string('email')->nullable();
            $t->string('phone', 30)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['employee_references', 'employee_previous_jobs', 'employee_education', 'employee_details'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
