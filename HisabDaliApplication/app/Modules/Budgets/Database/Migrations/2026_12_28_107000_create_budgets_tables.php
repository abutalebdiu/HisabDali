<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M23.07 The monthly budget. Added by hand (batch 23).
 *
 *  - budgets: what a business means to spend in one month, on one heading
 *    (account_id) or on everything (account_id empty), for the whole business
 *    or for one asset (asset_id: a car, a plot, a house). What was spent is
 *    never kept here, it is always added up from the ledger.
 *  - budget_alerts: which line was told at which level (first or second), so
 *    that nobody hears the same thing twice in a month.
 *  - an index on ledger_entries.written_on: an entry of a closed period is
 *    posted a day later, but belongs to the month that was written on it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budgets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->restrictOnDelete();
            // The first day of the month.
            $table->date('month');
            $table->foreignUuid('asset_id')->nullable()->constrained('assets')->cascadeOnDelete();
            $table->foreignUuid('account_id')->nullable()->constrained('accounts')->cascadeOnDelete();
            $table->unsignedBigInteger('amount_paisa');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('budget_alerts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->restrictOnDelete();
            $table->date('month');
            $table->foreignUuid('asset_id')->nullable()->constrained('assets')->cascadeOnDelete();
            $table->foreignUuid('account_id')->nullable()->constrained('accounts')->cascadeOnDelete();
            $table->string('level', 10);
            // How it stood when it was told.
            $table->unsignedInteger('percent');
            $table->unsignedBigInteger('amount_paisa');
            $table->unsignedBigInteger('used_paisa');
            $table->timestamp('told_at');
        });

        // One line for each heading, one word for each level; an empty heading or asset counts as a value of its own.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX budgets_one_line ON budgets (business_id, month, asset_id, account_id) NULLS NOT DISTINCT');
            DB::statement('CREATE UNIQUE INDEX budget_alerts_once ON budget_alerts (business_id, month, asset_id, account_id, level) NULLS NOT DISTINCT');
            DB::statement('ALTER TABLE budgets ADD CONSTRAINT budgets_amount_check CHECK (amount_paisa > 0)');
            DB::statement('ALTER TABLE budgets ADD CONSTRAINT budgets_month_check CHECK (EXTRACT(DAY FROM month) = 1)');
            DB::statement("ALTER TABLE budget_alerts ADD CONSTRAINT budget_alerts_level_check CHECK (level IN ('first', 'second'))");
            DB::statement('CREATE INDEX ledger_entries_written_on ON ledger_entries (business_id, written_on) WHERE written_on IS NOT NULL');
        } else {
            Schema::table('budgets', fn (Blueprint $table) => $table->unique(['business_id', 'month', 'asset_id', 'account_id'], 'budgets_one_line'));
            Schema::table('budget_alerts', fn (Blueprint $table) => $table->unique(['business_id', 'month', 'asset_id', 'account_id', 'level'], 'budget_alerts_once'));
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS ledger_entries_written_on');
        }

        Schema::dropIfExists('budget_alerts');
        Schema::dropIfExists('budgets');
    }
};
