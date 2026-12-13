<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M10.05 What happened to each SMS the party module tried to send: a
 * statement after a sale, collection or return, a dues reminder (the
 * job or "send now"), or the month-end statement.
 *
 * It does two jobs: "at most one dues reminder in repeat_days"
 * (BR-M10.05-04) reads the last sent row, and the in-app list "SMS
 * balance নেই, N জনকে reminder যায়নি" (BR-M10.05-01) shows the rows that
 * did not go. The SMS itself is in sms_messages (M22.06, Sms module);
 * sms_message_id points to it without a foreign key, so this table does
 * not depend on the order the two modules are installed in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('party_reminder_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            // statement, dues_reminder (job), manual (send now), monthly_statement.
            $table->string('kind', 20);
            // sent, no_balance, failed, skipped.
            $table->string('status', 12);
            // Why it did not go: no_mobile, opt_out, no_sms, no_balance, failed.
            $table->string('reason', 30)->nullable();
            // The party's due when it was tried, and the date of its oldest unpaid part.
            $table->bigInteger('due_paisa')->default(0);
            $table->date('oldest_on')->nullable();
            $table->smallInteger('segments')->default(0);
            $table->uuid('sms_message_id')->nullable();
            // The voucher a statement was for.
            $table->uuid('voucher_id')->nullable();
            // Day of the run (Asia/Dhaka), so a run is not repeated the same day.
            $table->date('run_on');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'status', 'run_on']);
            $table->index(['business_id', 'party_id', 'kind', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE party_reminder_logs ADD CONSTRAINT party_reminder_logs_kind_check CHECK (kind IN ('statement', 'dues_reminder', 'manual', 'monthly_statement'))");
            DB::statement("ALTER TABLE party_reminder_logs ADD CONSTRAINT party_reminder_logs_status_check CHECK (status IN ('sent', 'no_balance', 'failed', 'skipped'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('party_reminder_logs');
    }
};
