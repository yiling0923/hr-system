<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Which birthday reward was given (chosen from the choices on the Settings page). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('birthday_gifts', fn (Blueprint $t) => $t->string('reward', 60)->nullable());
    }

    public function down(): void
    {
        Schema::table('birthday_gifts', fn (Blueprint $t) => $t->dropColumn('reward'));
    }
};
