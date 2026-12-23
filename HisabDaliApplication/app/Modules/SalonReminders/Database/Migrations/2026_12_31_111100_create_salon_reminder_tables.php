<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M42.06 Reminders to the customers of a salon: the rules (all off at the
 * start) and who was told what, once for each thing. Who has to be told is
 * worked out from visits, bills and packages every time, so a visit that is
 * moved or called off leaves nothing behind. Written only by
 * App\Modules\SalonReminders\Support\{ReminderRules, Reminders, ReminderSms}.
 * A mobile is never kept here. Added by hand (batch 26).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salon_reminder_rules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // day_before, hours_before, after_service, package_ending, card_ending, no_visit
            $table->string('kind', 20);
            // after_service only; null = after any service.
            $table->foreignUuid('service_id')->nullable()->constrained('salon_services')->cascadeOnDelete();
            // Hours or days, as the kind says.
            $table->unsignedSmallInteger('n');
            $table->boolean('is_on')->default(false);
            // By SMS too, while the switch of the business is on.
            $table->boolean('by_sms')->default(true);
            // Own words; null = those of the software.
            $table->string('text_bn', 400)->nullable();
            $table->string('text_en', 400)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('salon_reminders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('rule_id')->nullable()->constrained('salon_reminder_rules')->nullOnDelete();
            // The kind of the rule, or "moved": a visit got another time after the customer was told.
            $table->string('kind', 20);
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->cascadeOnDelete();
            $table->foreignUuid('appointment_id')->nullable()->constrained('appointments')->cascadeOnDelete();
            // When the visit was to begin as the customer was told.
            $table->timestampTz('about_at')->nullable();
            // The day in Dhaka on which the customer was told.
            $table->date('day');
            // told (by a person), left (no need), sending, sent, failed
            $table->string('state', 10);
            $table->string('reason', 60)->nullable();
            $table->foreignUuid('sms_message_id')->nullable()->constrained('sms_messages')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            // The same thing is told once.
            $table->string('told_key', 160);
            $table->timestamps();

            $table->unique(['business_id', 'told_key']);
            $table->index(['business_id', 'day']);
            $table->index(['party_id', 'day']);
            $table->index('appointment_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE salon_reminder_rules ADD CONSTRAINT salon_reminder_rules_check CHECK (kind IN ('day_before', 'hours_before', 'after_service', 'package_ending', 'card_ending', 'no_visit') AND n > 0 AND (service_id IS NULL OR kind = 'after_service'))");
            DB::statement("ALTER TABLE salon_reminders ADD CONSTRAINT salon_reminders_state_check CHECK (state IN ('told', 'left', 'sending', 'sent', 'failed'))");
            // One rule of a kind; "after a service" one for each service and one for any.
            DB::statement("CREATE UNIQUE INDEX salon_reminder_rules_one ON salon_reminder_rules (business_id, kind, COALESCE(service_id::text, ''))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('salon_reminders');
        Schema::dropIfExists('salon_reminder_rules');
    }
};
