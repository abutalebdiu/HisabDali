<?php

namespace App\Modules\OnlineStock\Support;

use App\Models\Business;
use App\Modules\Stock\Models\StockLocation;
use Illuminate\Support\Facades\DB;

/**
 * M09.05 The store of goods on the way: one per business, kind "transit",
 * made on first use. It is in no picker (StockLocation::scopeActive leaves
 * it out) and StockService refuses every movement in it unless it runs
 * inside Transit::run(), so only OnTheWay and the sale it asks for can touch
 * it. Added by hand (batch 11).
 */
final class Transit
{
    private static int $depth = 0;

    /** @template T @param callable(): T $work @return T */
    public static function run(callable $work): mixed
    {
        self::$depth++;

        try {
            return $work();
        } finally {
            self::$depth--;
        }
    }

    public static function isOpen(): bool
    {
        return self::$depth > 0;
    }

    public static function find(Business|string $business): ?StockLocation
    {
        return StockLocation::withoutGlobalScope('business')
            ->where('business_id', $business instanceof Business ? $business->getKey() : $business)
            ->where('kind', StockLocation::TRANSIT)->first();
    }

    public static function store(Business $business): StockLocation
    {
        return self::find($business) ?? DB::transaction(function () use ($business) {
            DB::table('businesses')->where('id', $business->getKey())->lock(\App\Modules\Ledger\Support\BooksLock::MODE)->first();

            if ($found = self::find($business)) {
                return $found;
            }

            $store = new StockLocation(['name' => (string) OnlineStockSettings::get('transit_store_name')]);
            $store->forceFill(['business_id' => $business->getKey(), 'kind' => StockLocation::TRANSIT])->save();

            return $store;
        });
    }
}
