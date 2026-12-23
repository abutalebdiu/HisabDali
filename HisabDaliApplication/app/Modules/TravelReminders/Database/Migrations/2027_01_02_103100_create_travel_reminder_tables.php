<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M44.06 Telling customers of a travel agency about their journey: who said
 * yes to an SMS (kept with day and by whom), and who was told what, once for
 * each booking, kind and day it is about. Who has to be told is worked out
 * from the bookings every time. A mobile, a sum or which paper is missing is
 * never kept here. Written only by App\Modules\TravelReminders\Support.
 * Added by hand (batch 28).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('travel_consents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            $table->boolean('agreed');
            $table->timestampTz('asked_at');
            $table->foreignUuid('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'party_id']);
        });

        Schema::create('travel_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('booking_id')->constrained('travel_bookings')->cascadeOnDelete();
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            // departure, papers (bring them), due (an instalment)
            $table->string('kind', 10);
            // The day it is about: of the departure, or on which the instalment is due. On another day it is another thing to tell.
            $table->date('about');
            // The day in Dhaka on which the customer was told.
            $table->date('day');
            // told (by a person), left (no need), sending, sent, failed
            $table->string('state', 10);
            $table->string('reason', 60)->nullable();
            $table->foreignUuid('sms_message_id')->nullable()->constrained('sms_messages')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            // The same thing is told once.
            $table->unique(['booking_id', 'kind', 'about']);
            $table->index(['business_id', 'day']);
            $table->index('party_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE travel_messages ADD CONSTRAINT travel_messages_check CHECK (kind IN ('departure', 'papers', 'due') AND state IN ('told', 'left', 'sending', 'sent', 'failed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('travel_messages');
        Schema::dropIfExists('travel_consents');
    }
};
