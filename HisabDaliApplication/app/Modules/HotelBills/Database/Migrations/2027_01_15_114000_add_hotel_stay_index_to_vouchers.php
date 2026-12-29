<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** M69.04 The papers of a stay are found by hotel_stay_id in their meta; nothing else is kept for them. Added by hand (batch 41). */
return new class extends Migration
{
    public function up(): void
    {
        DB::getDriverName() === 'pgsql' && DB::statement("CREATE INDEX IF NOT EXISTS vouchers_hotel_stay ON vouchers ((meta->>'hotel_stay_id')) WHERE meta->>'hotel_stay_id' IS NOT NULL");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS vouchers_hotel_stay');
    }
};
