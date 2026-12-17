<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('code', 12)->unique();               // LN-001
            $table->string('name');
            $table->foreignId('department_id')->constrained();
            $table->string('team')->nullable();
            $table->string('level');                            // App\Enums\Level
            $table->string('status')->default('Active');        // App\Enums\EmploymentStatus
            $table->foreignId('manager_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->boolean('is_hr')->default(false);
            $table->string('work_email')->nullable()->unique();
            $table->string('personal_email')->nullable();
            $table->string('phone')->nullable();
            $table->string('id_type', 10)->default('ic');       // ic | passport
            $table->text('id_number')->nullable();              // encrypted
            $table->string('id_number_hash', 64)->nullable()->unique(); // lookup and duplicate check
            $table->string('nationality')->default('Malaysian');
            $table->date('date_of_birth')->nullable();
            $table->unsignedBigInteger('salary_sen')->default(0);
            $table->date('joined_on')->nullable();
            $table->date('last_working_day')->nullable();
            $table->unsignedTinyInteger('probation_months')->nullable();
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->unsignedTinyInteger('intern_months')->nullable();
            $table->timestamps();
        });

        Schema::table('departments', function (Blueprint $table) {
            $table->foreign('head_employee_id')->references('id')->on('employees')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('departments', fn (Blueprint $t) => $t->dropForeign(['head_employee_id']));
        Schema::dropIfExists('employees');
    }
};
