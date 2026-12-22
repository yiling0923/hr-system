<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_details', function (Blueprint $t) {
            $t->date('passport_expires_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('employee_details', fn (Blueprint $t) => $t->dropColumn('passport_expires_on'));
    }
};
