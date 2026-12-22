<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_offers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 12);                         // Probation or Intern
            $t->unsignedTinyInteger('months');
            $t->string('level', 20)->nullable();
            $t->date('start_on');
            $t->unsignedBigInteger('salary_sen');
            $t->string('team', 60)->nullable();
            $t->date('valid_until');
            $t->text('note')->nullable();
            $t->string('status', 12)->default('Sent');      // Sent, Accepted, Declined, Withdrawn
            $t->foreignId('sent_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('responded_at')->nullable();
            $t->string('response_note', 200)->nullable();
            $t->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamps();
            $t->index(['candidate_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_offers');
    }
};
