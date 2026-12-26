<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M63.03 Telling customers that their thing is repaired: who said yes to an SMS
 * (asked at the ticket, kept with day and by whom), and who was told what, once for each ticket and kind. Who has to be
 * told is worked out from the tickets every time. A mobile is never kept
 * here. Written only by App\Modules\RepairSms\Support. Added by hand
 * (batch 38).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repair_consents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            $table->boolean('agreed');
            $table->timestampTz('asked_at');
            $table->foreignUuid('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'party_id']);
        });

        Schema::create('repair_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('ticket_id')->constrained('repair_tickets')->cascadeOnDelete();
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            // ready; failed: could not be repaired, to be collected
            $table->string('kind', 10);
            // The day in Dhaka on which the customer was told.
            $table->date('day');
            // told (by a person), left (no need), sending, sent, failed
            $table->string('state', 10);
            $table->string('reason', 60)->nullable();
            $table->foreignUuid('sms_message_id')->nullable()->constrained('sms_messages')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            // The same thing is told once.
            $table->unique(['ticket_id', 'kind']);
            $table->index(['business_id', 'day']);
            $table->index('party_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE repair_messages ADD CONSTRAINT repair_messages_check CHECK (kind IN ('ready', 'failed') AND state IN ('told', 'left', 'sending', 'sent', 'failed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('repair_messages');
        Schema::dropIfExists('repair_consents');
    }
};
