<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M49.04 Who got the own account by SMS and when, one a day at most (batch
 * 30). The sums are not here; the text stands in sms_messages, hidden from
 * whoever may not see passbooks. Added by hand; written by
 * App\Modules\CoopPassbook\Support\Statements only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coop_statements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            $table->date('day');
            // Sent by the job of the month, not by somebody.
            $table->boolean('monthly')->default(false);
            $table->string('state', 10);
            $table->uuid('sms_message_id')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['party_id', 'day']);
            $table->index(['business_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coop_statements');
    }
};
