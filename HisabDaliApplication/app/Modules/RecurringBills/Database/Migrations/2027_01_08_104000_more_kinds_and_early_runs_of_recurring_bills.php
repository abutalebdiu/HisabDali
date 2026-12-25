<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M13.13 / M56.01 (batch 34): bills of a school, an instalment and a card,
 * and ahead_days: how many days before its date the bill of a month is made
 * and reminded, for a bill whose date is the last day to pay. 0 is what every
 * bill did until now.
 */
return new class extends Migration
{
    private const OLD = "'rent', 'electricity', 'gas', 'water', 'internet', 'mobile', 'service_charge', 'other'";

    private const ADDED = "'school', 'instalment', 'card'";

    public function up(): void
    {
        Schema::table('recurring_bills', fn (Blueprint $table) => $table->smallInteger('ahead_days')->default(0));

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE recurring_bills DROP CONSTRAINT IF EXISTS recurring_bills_bill_kind_check');
            DB::statement('ALTER TABLE recurring_bills ADD CONSTRAINT recurring_bills_bill_kind_check CHECK (bill_kind IN ('.self::OLD.', '.self::ADDED.'))');
            DB::statement('ALTER TABLE recurring_bills ADD CONSTRAINT recurring_bills_ahead_check CHECK (ahead_days BETWEEN 0 AND 30)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            // Rows of the new kinds stay, as "other".
            DB::statement("UPDATE recurring_bills SET bill_kind = 'other' WHERE bill_kind IN (".self::ADDED.')');
            DB::statement('ALTER TABLE recurring_bills DROP CONSTRAINT IF EXISTS recurring_bills_ahead_check');
            DB::statement('ALTER TABLE recurring_bills DROP CONSTRAINT IF EXISTS recurring_bills_bill_kind_check');
            DB::statement('ALTER TABLE recurring_bills ADD CONSTRAINT recurring_bills_bill_kind_check CHECK (bill_kind IN ('.self::OLD.'))');
        }

        Schema::table('recurring_bills', fn (Blueprint $table) => $table->dropColumn('ahead_days'));
    }
};
