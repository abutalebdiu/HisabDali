<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M28.02 Alerts of the crop calendar and the weather: the look of an evening
 * (or a sudden one), what it found, who gets an SMS about it and each SMS.
 * Written only by App\Modules\CropAlerts\Support\{Alerts, AlertPeople,
 * AlertSms}. A mobile is never kept here: it is read from the member or the
 * party when an SMS goes. Added by hand (batch 25).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crop_alert_rounds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // The day in Asia/Dhaka; one round of a kind a day.
            $table->date('day');
            // evening: the look of the evening; sudden: a storm the forecast tells of within a day.
            $table->string('kind', 10);
            $table->unsignedSmallInteger('found')->default(0);
            // Set when the notice in the app is out.
            $table->timestamp('told_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'day', 'kind']);
        });

        Schema::create('crop_alerts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // The round that told it last.
            $table->foreignUuid('crop_alert_round_id')->nullable()->constrained('crop_alert_rounds')->nullOnDelete();
            // task, danger, late, no_list; the rule: due, weather, storm, cold ...
            $table->string('kind', 10);
            $table->string('rule', 20);
            // 0 to know, 1 look twice, 2 better not or a danger.
            $table->unsignedTinyInteger('severity')->default(0);
            // The day it was told, and the days it is about.
            $table->date('day');
            $table->date('for_day');
            $table->date('until_day');
            $table->foreignUuid('operation_id')->nullable()->constrained('operations')->cascadeOnDelete();
            $table->foreignUuid('schedule_occurrence_id')->nullable()->constrained('schedule_occurrences')->cascadeOnDelete();
            // Names and figures for the words, never a finished text: it is read in two languages.
            $table->jsonb('data')->default('{}');
            // new, seen, done, later (comes again the next evening).
            $table->string('state', 10)->default('new');
            $table->timestamp('state_at')->nullable();
            $table->foreignUuid('state_by')->nullable()->constrained('users')->nullOnDelete();
            // The same thing is told once.
            $table->string('told_key', 140);
            $table->timestamps();

            $table->unique(['business_id', 'told_key']);
            $table->index(['business_id', 'day']);
            $table->index('schedule_occurrence_id');
        });

        Schema::create('crop_alert_people', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // One of the two.
            $table->foreignUuid('membership_id')->nullable()->constrained('memberships')->cascadeOnDelete();
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->cascadeOnDelete();
            // When it was ticked that the person agrees, and by whom.
            $table->timestamp('agreed_at');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'membership_id']);
            $table->unique(['business_id', 'party_id']);
        });

        Schema::create('crop_alert_sms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('crop_alert_round_id')->constrained('crop_alert_rounds')->cascadeOnDelete();
            $table->foreignUuid('crop_alert_person_id')->nullable()->constrained('crop_alert_people')->nullOnDelete();
            $table->date('day');
            // waiting, sending, sent, failed, skipped
            $table->string('state', 10)->default('waiting');
            $table->string('reason', 60)->nullable();
            $table->timestamp('send_from');
            $table->foreignUuid('sms_message_id')->nullable()->constrained('sms_messages')->nullOnDelete();
            $table->timestamps();

            $table->unique(['crop_alert_round_id', 'crop_alert_person_id']);
            $table->index(['state', 'send_from']);
            $table->index(['crop_alert_person_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crop_alert_sms');
        Schema::dropIfExists('crop_alert_people');
        Schema::dropIfExists('crop_alerts');
        Schema::dropIfExists('crop_alert_rounds');
    }
};
