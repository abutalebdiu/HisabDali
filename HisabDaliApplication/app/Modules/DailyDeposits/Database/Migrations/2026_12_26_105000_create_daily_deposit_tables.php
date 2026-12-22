<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M38.01, M38.02 One vehicle in one shift on one day (daily_deposit_days)
 * and the money drivers hand in (daily_deposits). Neither holds a balance:
 * what a driver owes is read from the ledger (1100 by party), the due of a
 * day from its voucher. The amount a driver has to bring every day is a
 * schedule (type daily_target). Written only by App\Modules\DailyDeposits\Support
 * DayBook and Deposits. Added by hand (batch 21).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_deposit_days', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->foreignUuid('asset_id')->constrained('assets')->restrictOnDelete();
            // full, day, night: as in the duty.
            $table->string('shift', 10);
            // Who drove that day; a substitute here when one did. Drivers and duties are of M37, kept without a foreign key.
            $table->foreignUuid('party_id')->constrained('parties')->restrictOnDelete();
            $table->uuid('driver_id')->nullable();
            $table->uuid('duty_id')->nullable();
            // The daily_target it was worked out from.
            $table->foreignUuid('schedule_id')->nullable()->constrained('schedules')->nullOnDelete();
            // fixed, variable, free (a weekday without a deposit), none (no target written yet).
            $table->string('mode', 10);
            // The target of that day; the due itself is the voucher.
            $table->bigInteger('target_paisa')->nullable();
            // ran, stood (did not run), dropped (no duty after all).
            $table->string('state', 10)->default('ran');
            // Somebody wrote "did not run" or another amount: the job leaves it alone.
            $table->boolean('by_hand')->default(false);
            $table->string('reason', 20)->nullable();
            $table->string('note', 200)->nullable();
            $table->foreignUuid('due_voucher_id')->nullable()->constrained('vouchers')->restrictOnDelete();
            $table->foreignUuid('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // The job and the page at the same moment, or two people: one row, so one due.
            $table->unique(['business_id', 'day', 'asset_id', 'shift'], 'daily_deposit_days_once');
            $table->index(['business_id', 'party_id', 'day']);
        });

        Schema::create('daily_deposits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            // Empty: old money handed in on the driver's own page, for no day in particular.
            $table->foreignUuid('daily_deposit_day_id')->nullable()->constrained('daily_deposit_days')->restrictOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->restrictOnDelete();
            $table->foreignUuid('asset_id')->nullable()->constrained('assets')->restrictOnDelete();
            // due: lowers what the driver owes (1100); income: a variable target, straight to 4950.
            $table->string('kind', 10);
            $table->bigInteger('amount_paisa');
            $table->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            // Whether it still counts is the voucher's status, never kept here.
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->restrictOnDelete();
            // One row of one opened form: pressed twice it is written once.
            $table->uuid('form_key');
            // waiting, sending, sent, failed, skipped; empty while the business sends no SMS.
            $table->string('sms_state', 10)->nullable();
            $table->string('sms_reason', 60)->nullable();
            $table->timestamp('sms_from')->nullable();
            $table->foreignUuid('sms_message_id')->nullable()->constrained('sms_messages')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'day']);
            $table->index(['business_id', 'party_id', 'day']);
            $table->index('daily_deposit_day_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE daily_deposit_days ADD CONSTRAINT daily_deposit_days_mode_check CHECK (mode IN ('fixed', 'variable', 'free', 'none'))");
            DB::statement("ALTER TABLE daily_deposit_days ADD CONSTRAINT daily_deposit_days_state_check CHECK (state IN ('ran', 'stood', 'dropped'))");
            DB::statement('ALTER TABLE daily_deposits ADD CONSTRAINT daily_deposits_amount_check CHECK (amount_paisa > 0)');
            DB::statement("ALTER TABLE daily_deposits ADD CONSTRAINT daily_deposits_kind_check CHECK (kind IN ('due', 'income'))");
            DB::statement("CREATE INDEX daily_deposits_sms_waiting ON daily_deposits (created_at) WHERE sms_state IN ('waiting', 'sending')");
            // One target from one day for one driver on one vehicle and shift.
            DB::statement("CREATE UNIQUE INDEX schedules_daily_target_once ON schedules (business_id, asset_id, party_id, (attributes->>'shift'), starts_on) WHERE schedule_type = 'daily_target' AND status = 'active'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS schedules_daily_target_once');
        }

        Schema::dropIfExists('daily_deposits');
        Schema::dropIfExists('daily_deposit_days');
    }
};
