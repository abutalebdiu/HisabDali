<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M14.01 (batch 9 contract 4): a POS bill is a sale voucher with origin
 * "pos". The vouchers table (M13.12) allowed app, web, ai and system; this
 * adds pos to its CHECK. App\Models\Voucher::ORIGINS gets "pos" in the same
 * batch (hand edit). Written by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE vouchers DROP CONSTRAINT IF EXISTS vouchers_origin_check');
            DB::statement("ALTER TABLE vouchers ADD CONSTRAINT vouchers_origin_check CHECK (origin IN ('app', 'web', 'ai', 'system', 'pos'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("UPDATE vouchers SET origin = 'web' WHERE origin = 'pos'");
            DB::statement('ALTER TABLE vouchers DROP CONSTRAINT IF EXISTS vouchers_origin_check');
            DB::statement("ALTER TABLE vouchers ADD CONSTRAINT vouchers_origin_check CHECK (origin IN ('app', 'web', 'ai', 'system'))");
        }
    }
};
