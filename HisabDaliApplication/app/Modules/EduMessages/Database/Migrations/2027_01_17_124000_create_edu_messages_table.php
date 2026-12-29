<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M73.03 SMS to guardians of a school or a coaching centre: who had one, about
 * which students, for what and on which day. No sum, no name and no text: the
 * text stands in sms_messages alone, as for every other SMS. Written by
 * App\Modules\EduMessages\Support\GuardianSms only. Added by hand (batch 43).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('edu_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // school, coaching
            $table->string('house', 10);
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            // The students it was about: ids of edu_students.
            $table->jsonb('students');
            // dues, receipt
            $table->string('kind', 10);
            // The receipt; empty for dues.
            $table->string('ref_id', 36)->default('');
            $table->date('day');
            // Sent by itself (once a month, with a receipt), not by somebody.
            $table->boolean('by_itself')->default(false);
            // sending, sent, failed
            $table->string('state', 10);
            $table->uuid('sms_message_id')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            // The row is taken before the SMS goes: of one thing one a day for one guardian.
            $table->unique(['party_id', 'house', 'kind', 'ref_id', 'day'], 'edu_messages_once_a_day');
            $table->index(['business_id', 'house', 'kind', 'day']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE edu_messages ADD CONSTRAINT edu_messages_words_check CHECK (house IN ('school', 'coaching') AND kind IN ('dues', 'receipt') AND state IN ('sending', 'sent', 'failed'))");
            // Of one receipt one SMS ever, unless it failed.
            DB::statement("CREATE UNIQUE INDEX edu_messages_once_a_receipt ON edu_messages (ref_id) WHERE kind = 'receipt' AND state <> 'failed'");
            DB::statement('CREATE INDEX edu_messages_students ON edu_messages USING gin (students jsonb_path_ops)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('edu_messages');
    }
};
