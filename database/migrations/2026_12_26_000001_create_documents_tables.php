<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // People's documents: only ever added, never replaced or deleted
        Schema::create('documents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->string('type');
            $t->string('title');
            $t->string('path');
            $t->string('file_name');
            $t->unsignedInteger('size');
            $t->date('expires_on')->nullable();
            $t->foreignId('uploaded_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamps();
            $t->index(['employee_id', 'created_at']);
        });

        Schema::create('document_templates', function (Blueprint $t) {
            $t->id();
            $t->string('slug')->unique();
            $t->string('name');
            $t->string('description')->nullable();
            $t->timestamps();
        });

        Schema::create('template_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('document_template_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('version');
            $t->string('path');
            $t->string('file_name');
            $t->string('note')->nullable();
            $t->foreignId('uploaded_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamps();
            $t->unique(['document_template_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('template_versions');
        Schema::dropIfExists('document_templates');
        Schema::dropIfExists('documents');
    }
};
