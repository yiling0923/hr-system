<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A person fills in their own employee information form from a private link, then signs it by typing their name.
        Schema::create('form_submissions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->string('token_hash', 64)->unique();                  // only a hash of the link's token is kept
            $t->timestamp('expires_at');
            $t->string('status')->default('Sent');                    // Sent, Draft, Submitted, Returned, Accepted, Cancelled
            $t->text('payload')->nullable();                          // the answers (encrypted)
            $t->string('signed_name')->nullable();
            $t->timestamp('signed_at')->nullable();
            $t->string('signed_ip', 45)->nullable();
            $t->string('return_note')->nullable();
            $t->foreignId('sent_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamp('sent_at')->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_submissions');
    }
};
