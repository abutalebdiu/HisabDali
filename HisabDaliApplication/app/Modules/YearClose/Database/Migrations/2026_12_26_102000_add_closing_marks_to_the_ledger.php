<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M13.20 Closing a fiscal year. Added by hand (batch 21).
 *
 *  - ledger_lines.is_closing: a line of the entry that closes a year (and of
 *    its reversal). Reports of income and expense leave such lines out, so
 *    the profit and loss of a closed year stays as it was; the balances of
 *    the accounts keep them, so the next year starts at zero.
 *  - ledger_entries.written_on: the day a person wrote on an entry that was
 *    posted later, because the books of that day were closed (BR-POST-08).
 *    Empty for entries posted on their own day.
 *  - businesses.fiscal_start_month: the first month of the business's year,
 *    1 to 12; empty is the setting of the software (July).
 *
 * Adding a column with a default changes no row, so the "rows are final"
 * triggers of the ledger tables do not stand in the way.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Still there when it was rolled back on books with a closed year (see down()).
        if (! Schema::hasColumn('ledger_lines', 'is_closing')) {
            Schema::table('ledger_lines', function (Blueprint $table) {
                $table->boolean('is_closing')->default(false);
            });
        }

        Schema::table('ledger_entries', function (Blueprint $table) {
            $table->date('written_on')->nullable();
        });

        Schema::table('businesses', function (Blueprint $table) {
            $table->unsignedSmallInteger('fiscal_start_month')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('businesses', fn (Blueprint $table) => $table->dropColumn('fiscal_start_month'));
        Schema::table('ledger_entries', fn (Blueprint $table) => $table->dropColumn('written_on'));

        // Ledger rows are final, so a mark that is lost could not be written again: with closed years in the books the column stays.
        if (! DB::table('ledger_lines')->where('is_closing', true)->exists()) {
            Schema::table('ledger_lines', fn (Blueprint $table) => $table->dropColumn('is_closing'));
        }
    }
};
