<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('leave_requests', 'emergency')) {
            Schema::table('leave_requests', function (Blueprint $t) {
                $t->boolean('emergency')->default(false);
            });
        }
        if (! Schema::hasColumn('exits', 'leave_decision')) {
            Schema::table('exits', function (Blueprint $t) {
            $t->string('leave_decision', 20)->nullable();     // Contra or Pay back, decided by management when someone resigns
            $t->foreignId('leave_decided_by')->nullable()->constrained('employees')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('leave_requests', fn (Blueprint $t) => $t->dropColumn('emergency'));
        Schema::table('exits', function (Blueprint $t) {
            $t->dropConstrainedForeignId('leave_decided_by');
            $t->dropColumn('leave_decision');
        });
    }
};
