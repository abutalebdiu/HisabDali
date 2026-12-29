<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M78.03 Telling the owner of an animal that a vaccine day comes: who said
 * yes to an SMS (kept with day and by whom), and who was told of which day,
 * once for an owner and a day however many animals he has. No mobile and no
 * name of a vaccine is kept here. Written only by Support\Consents, Told and
 * VaccineSms. Added by hand (batch 45).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vet_consents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            $table->boolean('agreed');
            $table->timestampTz('asked_at');
            $table->foreignUuid('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'party_id']);
        });

        Schema::create('vet_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            // The day of the vaccine, and the day the owner was told.
            $table->date('due_on');
            $table->date('day');
            $table->unsignedInteger('animals')->default(1);
            $table->string('state', 10);
            $table->string('reason', 60)->nullable();
            $table->foreignUuid('sms_message_id')->nullable()->constrained('sms_messages')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'party_id', 'due_on']);
            $table->index(['business_id', 'day']);
        });

        DB::statement("ALTER TABLE vet_messages ADD CONSTRAINT vet_messages_state_check CHECK (state IN ('told', 'sending', 'sent', 'failed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('vet_messages');
        Schema::dropIfExists('vet_consents');
    }
};
