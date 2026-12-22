<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $t) {
            $t->id();
            $t->string('title', 120);
            $t->text('body');
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();   // null = everyone
            $t->boolean('important')->default(false);
            $t->date('show_until')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamp('removed_at')->nullable();
            $t->timestamps();
            $t->index('created_at');
        });
        Schema::create('announcement_reads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->timestamp('read_at');
            $t->unique(['announcement_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_reads');
        Schema::dropIfExists('announcements');
    }
};
