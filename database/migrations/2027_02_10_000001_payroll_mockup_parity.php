<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pay_lines', function (Blueprint $t) {
            $t->unsignedBigInteger('hrd_er_sen')->default(0)->after('eis_er_sen');   // HRD Corp levy (employer only)
            $t->string('other_desc', 80)->nullable()->after('other_deduction_sen');  // e.g. "Salary advance"
            $t->boolean('intern')->default(false)->after('employee_id');
        });

        Schema::create('pay_run_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pay_run_id')->constrained()->cascadeOnDelete();
            $t->foreignId('actor_id')->nullable()->constrained('employees')->nullOnDelete();
            $t->string('actor_name');
            $t->string('text', 300);
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_run_events');
        Schema::table('pay_lines', fn (Blueprint $t) => $t->dropColumn(['hrd_er_sen', 'other_desc', 'intern']));
    }
};
