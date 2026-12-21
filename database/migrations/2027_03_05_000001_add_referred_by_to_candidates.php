<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who referred the candidate, when the source is Referral. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candidates', fn (Blueprint $t) => $t->foreignId('referred_by')->nullable()->constrained('employees')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('candidates', fn (Blueprint $t) => $t->dropConstrainedForeignId('referred_by'));
    }
};
