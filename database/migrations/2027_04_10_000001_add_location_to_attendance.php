<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_records', function (Blueprint $t) {
            $t->decimal('in_lat', 9, 6)->nullable();
            $t->decimal('in_lng', 9, 6)->nullable();
            $t->unsignedInteger('in_acc')->nullable();      // accuracy in metres, as the phone or browser reports it
        });
    }

    public function down(): void
    {
        Schema::table('attendance_records', fn (Blueprint $t) => $t->dropColumn(['in_lat', 'in_lng', 'in_acc']));
    }
};
