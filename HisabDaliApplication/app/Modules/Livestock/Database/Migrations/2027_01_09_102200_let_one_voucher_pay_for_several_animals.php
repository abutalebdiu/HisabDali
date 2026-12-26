<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M58.04 One feeding or vaccine of several cows is one voucher with a line for
 * each (Records::writeMany, batch 35), so their records share it. A record on
 * its own still has a voucher of its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE livestock_records DROP CONSTRAINT IF EXISTS livestock_records_voucher_id_unique');
        DB::statement('CREATE INDEX IF NOT EXISTS livestock_records_voucher_id_index ON livestock_records (voucher_id)');
        DB::statement("CREATE UNIQUE INDEX livestock_records_voucher_alone ON livestock_records (voucher_id) WHERE details->>'group' IS NULL");
    }

    public function down(): void
    {
        // Not unique again: records of several animals that share a voucher may stand there.
        DB::statement('DROP INDEX IF EXISTS livestock_records_voucher_alone');
    }
};
