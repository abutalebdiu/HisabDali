<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M38.04 What a driver is let off and what is given up (daily_let_offs;
 * written only by App\Modules\DailyDeposits\Support\LetOffs), and M38.05
 * the mark of an entry written later than its day, on deposits, on days
 * changed by hand and on the new table. The days between are kept as they
 * were when it was written, so a rule changed later moves no old mark.
 * Rows from before get theirs from the time they were written; the morning
 * after, before 10 (the rule at the start), does not count. Added by hand
 * (batch 22).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_let_offs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // The day in the books; the due it is for may be of an earlier day.
            $table->date('day');
            $table->foreignUuid('party_id')->constrained('parties')->restrictOnDelete();
            // Empty: old arrears, for no day in particular (the oldest due goes first).
            $table->foreignUuid('daily_deposit_day_id')->nullable()->constrained('daily_deposit_days')->restrictOnDelete();
            $table->foreignUuid('asset_id')->nullable()->constrained('assets')->restrictOnDelete();
            // waiver: let off (4960); write_off: will never come (5950).
            $table->string('kind', 10);
            $table->bigInteger('amount_paisa');
            $table->string('reason', 200);
            // Whether it still counts is the voucher's status, never kept here.
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->restrictOnDelete();
            $table->uuid('form_key');
            $table->smallInteger('late_days')->default(0);
            $table->string('late_reason', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'day']);
            $table->index(['business_id', 'party_id', 'day']);
            $table->index('daily_deposit_day_id');
        });

        Schema::table('daily_deposits', function (Blueprint $table) {
            $table->smallInteger('late_days')->default(0);
            $table->string('late_reason', 200)->nullable();
        });

        Schema::table('daily_deposit_days', function (Blueprint $table) {
            // When somebody last changed the day by hand; who is changed_by.
            $table->timestamp('hand_at')->nullable();
            $table->smallInteger('late_days')->default(0);
            $table->string('late_reason', 200)->nullable();
        });

        // Nobody wrote down when a day was changed by hand: the last change of the row is the nearest.
        DB::table('daily_deposit_days')->where('by_hand', true)->update(['hand_at' => DB::raw('updated_at')]);

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE daily_let_offs ADD CONSTRAINT daily_let_offs_kind_check CHECK (kind IN ('waiver', 'write_off'))");
            DB::statement('ALTER TABLE daily_let_offs ADD CONSTRAINT daily_let_offs_amount_check CHECK (amount_paisa > 0)');

            foreach (['daily_deposits' => 'created_at', 'daily_deposit_days' => 'hand_at'] as $table => $at) {
                $dhaka = "({$at} AT TIME ZONE 'UTC' AT TIME ZONE 'Asia/Dhaka')";
                DB::statement("UPDATE {$table} SET late_days = LEAST(32000, {$dhaka}::date - day) WHERE {$at} IS NOT NULL AND {$dhaka}::date > day AND NOT ({$dhaka}::date = day + 1 AND EXTRACT(HOUR FROM {$dhaka}) < 10)");
            }

            // The page of late entries looks for these few only.
            foreach (['daily_deposits', 'daily_deposit_days', 'daily_let_offs'] as $table) {
                DB::statement("CREATE INDEX {$table}_late ON {$table} (business_id, day) WHERE late_days > 0");
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS daily_deposits_late');
            DB::statement('DROP INDEX IF EXISTS daily_deposit_days_late');
        }

        Schema::table('daily_deposit_days', fn (Blueprint $table) => $table->dropColumn(['hand_at', 'late_days', 'late_reason']));
        Schema::table('daily_deposits', fn (Blueprint $table) => $table->dropColumn(['late_days', 'late_reason']));
        Schema::dropIfExists('daily_let_offs');
    }
};
