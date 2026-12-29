<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M76.01 SMS on a serial: which serial, for what, and whether it went. No
 * mobile, no name and no text. Written by ChamberSerials\Support\SerialSms
 * only. Added by hand (batch 44).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chamber_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('serial_id')->constrained('chamber_serials')->cascadeOnDelete();
            // given (the number), near (soon his turn), before (the day before)
            $table->string('kind', 10);
            $table->boolean('by_itself')->default(false);
            // sending, sent, failed
            $table->string('state', 10);
            $table->uuid('sms_message_id')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            // The row is taken before the SMS goes: each kind once for a serial.
            $table->unique(['serial_id', 'kind'], 'chamber_messages_once');
            $table->index(['business_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE chamber_messages ADD CONSTRAINT chamber_messages_words_check CHECK (kind IN ('given', 'near', 'before') AND state IN ('sending', 'sent', 'failed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chamber_messages');
    }
};
