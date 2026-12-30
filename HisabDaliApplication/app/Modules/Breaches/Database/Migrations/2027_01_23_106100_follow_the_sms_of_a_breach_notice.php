<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M26.08 The SMS of a breach notice is really sent since batch 49, so its row
 * says what became of it: waiting (day limit, or the server cannot send),
 * sent (the gateway took it), failed (after breach.notice_retries tries) or
 * same (the person stands in the list twice and had it already); the
 * guardian's SMS of a minor has a state of its own. told_user_id: who was
 * told (the person, or the owner of the business). No number is kept.
 * Added by hand (batch 49).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('breach_incident_subjects', function (Blueprint $table) {
            // No foreign key: like subject_id the row stays when the account is deleted.
            $table->uuid('told_user_id')->nullable();
            $table->string('guardian_sms', 10)->nullable();
            $table->unsignedSmallInteger('sms_attempts')->default(0);
            $table->timestamp('sms_try_after')->nullable();
            $table->index(['incident_id', 'told_user_id']);
            $table->index(['incident_id', 'sms_status']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE breach_incident_subjects DROP CONSTRAINT IF EXISTS breach_subjects_sms_check');
            DB::statement("ALTER TABLE breach_incident_subjects ADD CONSTRAINT breach_subjects_sms_check CHECK ((sms_status IS NULL OR sms_status IN ('sent', 'waiting', 'failed', 'same')) AND (guardian_sms IS NULL OR guardian_sms IN ('sent', 'waiting', 'failed', 'same')))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE breach_incident_subjects DROP CONSTRAINT IF EXISTS breach_subjects_sms_check');
        }

        // The old check knows sent and waiting only.
        DB::table('breach_incident_subjects')->whereIn('sms_status', ['failed', 'same'])->update(['sms_status' => null]);

        Schema::table('breach_incident_subjects', function (Blueprint $table) {
            $table->dropIndex(['incident_id', 'told_user_id']);
            $table->dropIndex(['incident_id', 'sms_status']);
            $table->dropColumn(['told_user_id', 'guardian_sms', 'sms_attempts', 'sms_try_after']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE breach_incident_subjects ADD CONSTRAINT breach_subjects_sms_check CHECK (sms_status IS NULL OR sms_status IN ('sent', 'waiting'))");
        }
    }
};
