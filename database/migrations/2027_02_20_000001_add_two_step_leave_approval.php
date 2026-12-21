<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Leave is approved in two steps: the Head of Department (or the GM when there is none) first, then HR. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_requests', function (Blueprint $t) {
            $t->unsignedTinyInteger('stage')->default(1);
            $t->foreignId('first_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamp('first_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('leave_requests', function (Blueprint $t) {
            $t->dropConstrainedForeignId('first_by');
            $t->dropColumn(['stage', 'first_at']);
        });
    }
};
