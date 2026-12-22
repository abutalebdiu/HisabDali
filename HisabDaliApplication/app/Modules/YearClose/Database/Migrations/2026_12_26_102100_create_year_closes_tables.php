<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M13.20 Closed years of a business. Added by hand (batch 21).
 *
 * A row is one closing of one fiscal year. Opening the year again keeps the
 * row (state reopened, by whom and why); closing it once more makes a new
 * row, so the whole history stays. entry_id is the entry that brought income
 * and expense to zero, empty for a year without any. checks holds what was
 * looked at and which warnings were ticked, in keys and numbers.
 *
 * year_late_seen: entries that came late into a closed year (written on a day
 * of it, posted on the first open day) and that somebody has looked at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('year_closes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->restrictOnDelete();
            $table->string('name', 10);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('state', 10)->default('closed');
            $table->foreignUuid('entry_id')->nullable()->constrained('ledger_entries')->restrictOnDelete();
            $table->foreignUuid('reversal_entry_id')->nullable()->constrained('ledger_entries')->restrictOnDelete();
            // Paisa; profit below zero is a loss.
            $table->bigInteger('income_paisa')->default(0);
            $table->bigInteger('expense_paisa')->default(0);
            $table->bigInteger('profit_paisa')->default(0);
            // The lock date of the business before this closing.
            $table->date('lock_before')->nullable();
            $table->jsonb('checks')->default('{}');
            $table->string('note', 250)->nullable();
            $table->foreignUuid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at');
            $table->foreignUuid('reopened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reopened_at')->nullable();
            $table->string('reopen_reason', 250)->nullable();
            // When the people were last told of entries that came late.
            $table->timestamp('late_told_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'starts_on']);
        });

        Schema::create('year_late_seen', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('entry_id')->unique()->constrained('ledger_entries')->restrictOnDelete();
            $table->foreignUuid('seen_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('seen_at');

            $table->index('business_id');
        });

        DB::statement("ALTER TABLE year_closes ADD CONSTRAINT year_closes_state_check CHECK (state IN ('closed', 'reopened'))");
        DB::statement("ALTER TABLE year_closes ADD CONSTRAINT year_closes_dates_check CHECK (ends_on > starts_on AND (state = 'closed' OR (reopened_at IS NOT NULL AND reopen_reason IS NOT NULL)))");
        DB::statement('ALTER TABLE year_closes ADD CONSTRAINT year_closes_sum_check CHECK (profit_paisa = income_paisa - expense_paisa)');
        // A year is closed once at a time.
        DB::statement("CREATE UNIQUE INDEX year_closes_one_closed ON year_closes (business_id, starts_on) WHERE state = 'closed'");
        // Late entries are looked for by the day written on them.
        DB::statement('CREATE INDEX ledger_entries_late ON ledger_entries (business_id, written_on) WHERE posted_late');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS ledger_entries_late');
        Schema::dropIfExists('year_late_seen');
        Schema::dropIfExists('year_closes');
    }
};
