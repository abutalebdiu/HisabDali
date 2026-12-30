<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M84.05 SMS to customers of a garage: who said yes (asked once, kept with
 * day and by whom), and who was told what, once for a job that is ready and
 * once for a next service. No mobile is kept here; the words and the number
 * of an SMS are in sms_messages. Written only by
 * GarageReminders\Support\{Consents, Told, GarageSms}. Added by hand
 * (batch 47).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('garage_consents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            $table->boolean('agreed');
            $table->timestampTz('asked_at');
            $table->foreignUuid('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'party_id']);
        });

        Schema::create('garage_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // ready (the vehicle is ready: job_id) | service (the next service: reminder_id)
            $table->string('kind', 10);
            $table->foreignUuid('job_id')->nullable()->unique()->constrained('garage_jobs')->cascadeOnDelete();
            $table->foreignUuid('reminder_id')->nullable()->unique()->constrained('garage_reminders')->cascadeOnDelete();
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            // The day in Dhaka on which the customer was told.
            $table->date('day');
            // told (by a person), sending, sent, failed
            $table->string('state', 10);
            $table->string('reason', 60)->nullable();
            $table->foreignUuid('sms_message_id')->nullable()->constrained('sms_messages')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'day']);
            $table->index('party_id');
        });

        DB::statement("ALTER TABLE garage_messages ADD CONSTRAINT garage_messages_check CHECK (state IN ('told', 'sending', 'sent', 'failed') AND ((kind = 'ready' AND job_id IS NOT NULL AND reminder_id IS NULL) OR (kind = 'service' AND reminder_id IS NOT NULL AND job_id IS NULL)))");
    }

    public function down(): void
    {
        Schema::dropIfExists('garage_messages');
        Schema::dropIfExists('garage_consents');
    }
};
