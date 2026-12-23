<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M45.04 The store kind "site" (goods on the site of a contractor's project)
 * joins the list the database allows, as "transit" did in batch 11. Added by
 * hand (batch 28).
 */
return new class extends Migration
{
    private const KINDS = "'home', 'own_store', 'rented_store', 'cold_storage', 'field', 'transit'";

    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE stock_locations DROP CONSTRAINT IF EXISTS stock_locations_kind_check');
            DB::statement('ALTER TABLE stock_locations ADD CONSTRAINT stock_locations_kind_check CHECK (kind IN ('.self::KINDS.", 'site'))");
        }
    }

    public function down(): void
    {
        // The store of a site has movements, which are final: with one in use the wider list stays.
        if (DB::getDriverName() === 'pgsql' && ! DB::table('stock_locations')->where('kind', 'site')->exists()) {
            DB::statement('ALTER TABLE stock_locations DROP CONSTRAINT IF EXISTS stock_locations_kind_check');
            DB::statement('ALTER TABLE stock_locations ADD CONSTRAINT stock_locations_kind_check CHECK (kind IN ('.self::KINDS.'))');
        }
    }
};
