<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Append-only audit history. The app only ever inserts here (see App\Models\AuditLog).
 * On MySQL, also run:  REVOKE UPDATE, DELETE ON <database>.audit_logs FROM '<app user>';
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->timestamp('created_at')->useCurrent();
            $table->foreignId('actor_id')->nullable()->constrained('employees')->restrictOnDelete();
            $table->string('actor_name');
            $table->string('actor_role');
            $table->string('action');
            $table->string('target')->nullable();
            $table->foreignId('employee_id')->nullable()->constrained('employees')->restrictOnDelete();
            $table->text('detail')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->index('created_at');
            $table->index('employee_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
