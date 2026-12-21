<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_details', function (Blueprint $t) {
            $t->string('bank_account_name', 120)->nullable();
            $t->json('emergency_extra')->nullable();
        });
        Schema::table('employees', function (Blueprint $t) {
            $t->string('photo_path')->nullable();
        });
        Schema::table('employee_education', function (Blueprint $t) {
            $t->dropUnique(['employee_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::table('employee_education', function (Blueprint $t) {
            $t->unique(['employee_id', 'kind']);
        });
        Schema::table('employees', fn (Blueprint $t) => $t->dropColumn('photo_path'));
        Schema::table('employee_details', fn (Blueprint $t) => $t->dropColumn(['bank_account_name', 'emergency_extra']));
    }
};
