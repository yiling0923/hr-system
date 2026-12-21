<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Interview scorecards: several scores and language levels instead of one score and a recommendation. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('interview_scorecards', function (Blueprint $t) {
            $t->string('recommendation')->nullable()->change();
            $t->json('scores')->nullable();
            $t->json('languages')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('interview_scorecards', fn (Blueprint $t) => $t->dropColumn(['scores', 'languages']));
    }
};
