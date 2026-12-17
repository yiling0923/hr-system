<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_openings', function (Blueprint $t) {
            $t->id();
            $t->string('code', 12)->unique();                     // JOB-001
            $t->string('title');
            $t->foreignId('department_id')->constrained();
            $t->string('level');
            $t->unsignedTinyInteger('headcount')->default(1);
            $t->foreignId('manager_id')->nullable()->constrained('employees')->nullOnDelete();
            $t->string('status')->default('Pending approval');    // Pending approval, Open, Filled, Closed, Rejected
            $t->foreignId('requested_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->foreignId('decided_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note')->nullable();
            $t->timestamps();
        });

        Schema::create('candidates', function (Blueprint $t) {
            $t->id();
            $t->string('code', 12)->unique();                     // CAN-001
            $t->foreignId('job_opening_id')->constrained();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('id_type', 10)->default('ic');
            $t->text('id_number')->nullable();                    // encrypted
            $t->string('id_number_hash', 64)->nullable()->unique();
            $t->string('nationality')->default('Malaysian');
            $t->string('source');
            $t->unsignedBigInteger('expected_salary_sen')->default(0);
            $t->string('notice_period')->nullable();
            $t->string('resume_path')->nullable();
            $t->string('resume_name')->nullable();
            $t->string('stage')->default('Applied');              // App\Enums\CandidateStage
            $t->date('applied_on');
            $t->string('reject_reason')->nullable();
            $t->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('interviews', function (Blueprint $t) {
            $t->id();
            $t->string('code', 12)->unique();                     // IV-001
            $t->foreignId('candidate_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('round');                     // 1 or 2
            $t->dateTime('starts_at');
            $t->string('mode');                                   // Online, In person
            $t->string('link')->nullable();
            $t->string('place')->nullable();
            $t->string('result')->nullable();                     // Passed, Rejected
            $t->foreignId('result_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamp('result_at')->nullable();
            $t->foreignId('booked_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('interview_interviewers', function (Blueprint $t) {
            $t->foreignId('interview_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->primary(['interview_id', 'employee_id']);
        });

        Schema::create('interview_scorecards', function (Blueprint $t) {
            $t->id();
            $t->foreignId('interview_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('score');                     // 1 to 5
            $t->string('recommendation');                         // Strong yes, Yes, No, Strong no
            $t->text('comment')->nullable();
            $t->timestamps();
            $t->unique(['interview_id', 'employee_id']);
        });

        // The hire decision. Saving it creates the employee (no extra approval step).
        Schema::create('hire_decisions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('kind');                                   // Probation, Intern
            $t->unsignedTinyInteger('intern_months')->nullable(); // 3 or 6
            $t->date('start_on');
            $t->unsignedBigInteger('salary_sen');
            $t->string('team')->nullable();
            $t->foreignId('decided_by')->constrained('employees');
            $t->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('onboardings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('status')->default('Open');               // Open, Completed
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('onboarding_tasks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('onboarding_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('sort');
            $t->string('key', 30);                                // contract, documents, form_sent, form_signed, laptop, orientation, buddy
            $t->string('title');
            $t->timestamp('done_at')->nullable();
            $t->foreignId('done_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['onboarding_tasks', 'onboardings', 'hire_decisions', 'interview_scorecards', 'interview_interviewers', 'interviews', 'candidates', 'job_openings'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
