<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Each audit line now says whether it worked, and where it came from (page and IP). Existing lines count as successes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $t) {
            $t->string('outcome', 10)->default('Success');
            $t->text('error')->nullable();
            $t->string('url', 255)->nullable();
            $t->string('ip', 45)->nullable();
            $t->index('outcome');
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $t) {
            $t->dropIndex(['outcome']);
            $t->dropColumn(['outcome', 'error', 'url', 'ip']);
        });
    }
};
