<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M80.04 The lists everybody reads ask for live ads of a category or a
 * district, the newest first or by price; the range of prices asks for ads of
 * one category since a day; a filter on the category's own fields asks what
 * "details" holds. Added by hand (batch 20).
 */
return new class extends Migration
{
    private const INDEXES = [
        'ads_live_category_index' => "(ad_category_id, listed_at DESC) WHERE state = 'live'",
        'ads_live_district_index' => "(district, upazila, listed_at DESC) WHERE state = 'live'",
        'ads_live_price_index' => "(ad_category_id, price_paisa) WHERE state = 'live'",
        'ads_live_user_index' => "(user_id, listed_at DESC) WHERE state = 'live'",
        'ads_market_index' => '(ad_category_id, price_type, live_at) WHERE live_at IS NOT NULL',
        'ads_details_index' => "USING gin (details jsonb_path_ops) WHERE state = 'live'",
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::INDEXES as $name => $on) {
            DB::statement('CREATE INDEX IF NOT EXISTS '.$name.' ON ads '.$on);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (array_keys(self::INDEXES) as $name) {
            DB::statement('DROP INDEX IF EXISTS '.$name);
        }
    }
};
