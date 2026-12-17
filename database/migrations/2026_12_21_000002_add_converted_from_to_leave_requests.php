<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // when sick leave without an acceptable MC becomes unpaid, keep what it was
        Schema::table('leave_requests', fn (Blueprint $t) => $t->string('converted_from')->nullable());
    }

    public function down(): void
    {
        Schema::table('leave_requests', fn (Blueprint $t) => $t->dropColumn('converted_from'));
    }
};
