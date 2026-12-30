<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M16.02 (batch 50) The union of a seller's shop, of an ad and of a kept
 * search, by its Bangla name beside the upazila's (App\Support\Site\Unions),
 * so that buyers can look in one union. Optional: old rows stay without one.
 * The shop reads its sellers out of the cache (ShopSellers); only the ads
 * are asked for by union in the database. Added by hand.
 */
return new class extends Migration
{
    private const TABLES = ['seller_stores', 'ads', 'ad_searches'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->string('union_name', 100)->nullable());
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("CREATE INDEX IF NOT EXISTS ads_live_union_index ON ads (district, upazila, union_name, listed_at DESC) WHERE state = 'live' AND union_name IS NOT NULL");
            // A union without its upazila would be no place.
            DB::statement('ALTER TABLE seller_stores ADD CONSTRAINT seller_stores_union_check CHECK (union_name IS NULL OR upazila IS NOT NULL)');
            DB::statement('ALTER TABLE ads ADD CONSTRAINT ads_union_check CHECK (union_name IS NULL OR upazila IS NOT NULL)');
            DB::statement('ALTER TABLE ad_searches ADD CONSTRAINT ad_searches_union_check CHECK (union_name IS NULL OR upazila IS NOT NULL)');
        }
    }

    public function down(): void
    {
        // The index and the checks go with the column.
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('union_name'));
        }
    }
};
