<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Batch 27: the next number of a paper is read from one row of an index, not
 * from all numbers of the year (App\Support\Numbering\Highest). The plain
 * unique index does not help for it: 10000 comes before 9999 there, and it
 * follows the language of the database. Added by hand.
 */
return new class extends Migration
{
    /** Numbers that run per business: table => columns. */
    private const OWN = [
        'vouchers' => ['number'], 'operations' => ['code'], 'quotations' => ['number', 'order_number'], 'challans' => ['number'],
        'stock_entries' => ['number'], 'harvests' => ['number'], 'lots' => ['lot_no'], 'lot_splits' => ['number'],
    ];

    /** Numbers that run for all of HisabDali. */
    private const SHARED = [
        'platform_invoices' => ['number'], 'sms_orders' => ['number'], 'ai_credit_orders' => ['number'],
        'seller_profiles' => ['application_no'], 'seller_orders' => ['number'],
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ([[self::OWN, 'business_id, '], [self::SHARED, '']] as [$tables, $first]) {
            foreach ($tables as $table => $columns) {
                foreach ($columns as $column) {
                    if (Schema::hasColumn($table, $column)) {
                        DB::statement("create index if not exists {$table}_{$column}_series_idx on {$table} ({$first}length({$column}), ({$column} collate \"C\"))");
                    }
                }
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::OWN + self::SHARED as $table => $columns) {
            foreach ($columns as $column) {
                DB::statement("drop index if exists {$table}_{$column}_series_idx");
            }
        }
    }
};
