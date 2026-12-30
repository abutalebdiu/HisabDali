<?php

namespace App\Modules\Stock\Support;

use App\Models\Business;
use App\Modules\Stock\Models\StockBalance;
use App\Modules\Stock\Models\StockLocation;
use Illuminate\Support\Facades\DB;

/**
 * M09.01 store rules that are not plain CRUD.
 *
 *  - Every business has one main store, "বাড়ি" (FR-M09.01-01). It is made
 *    the first time stock needs a store (ensureDefault); BusinessSetup
 *    should call ensureDefault() when the business is created (reported to
 *    the lead as a shared change).
 *  - Harvest kept in the field uses one store of kind "field" named "মাঠ"
 *    (FR-M08.03-01), made on first use.
 *  - A store is archived only when it is not the main store and every item
 *    in it is at zero (BR-M09.01-02, -03).
 */
final class Stores
{
    /** The main store of a business, made on first use. */
    public static function ensureDefault(Business|string $business): StockLocation
    {
        $businessId = $business instanceof Business ? $business->getKey() : $business;

        $found = StockLocation::withoutGlobalScope('business')->where('business_id', $businessId)->where('is_default', true)->first();

        if ($found) {
            return $found;
        }

        return DB::transaction(function () use ($businessId) {
            DB::table('businesses')->where('id', $businessId)->lock(\App\Modules\Ledger\Support\BooksLock::MODE)->first();

            $found = StockLocation::withoutGlobalScope('business')->where('business_id', $businessId)->where('is_default', true)->first();

            if ($found) {
                return $found;
            }

            $default = (array) StockSettings::get('default_store');
            $store = new StockLocation(['name' => $default['name'] ?? 'বাড়ি', 'kind' => $default['kind'] ?? 'home']);
            $store->business_id = $businessId;
            $store->is_default = true;
            $store->save();

            return $store;
        });
    }

    /** The "মাঠ" store of kind field, for harvest left in the field (FR-M08.03-01). */
    public static function fieldStore(Business|string $business): StockLocation
    {
        $businessId = $business instanceof Business ? $business->getKey() : $business;

        $found = StockLocation::withoutGlobalScope('business')->where('business_id', $businessId)
            ->where('kind', 'field')->where('status', StockLocation::ACTIVE)->orderBy('created_at')->first();

        if ($found) {
            return $found;
        }

        self::ensureDefault($businessId);

        $store = new StockLocation(['name' => (string) StockSettings::get('field_store_name'), 'kind' => 'field']);
        $store->business_id = $businessId;
        $store->save();

        return $store;
    }

    /** Is a name already used by another store of the business (MSG-M09.01-04)? Archived ones count too. */
    public static function nameTaken(string $businessId, string $name, ?string $exceptId = null): bool
    {
        $wanted = StockLocation::normalizeName($name);

        return StockLocation::withoutGlobalScope('business')->where('business_id', $businessId)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->pluck('name')
            ->contains(fn ($n) => StockLocation::normalizeName($n) === $wanted);
    }

    /** Items with a non-zero quantity in the store (BR-M09.01-03). */
    public static function itemsHeld(StockLocation $store): int
    {
        return StockBalance::withoutGlobalScope('business')->where('stock_location_id', $store->getKey())->where('qty_base', '!=', 0)->count();
    }

    /** Active stores for a picker, main store first: id => label. Without the field: no sites of a contractor either (batch 28), as in the forms of sales. Who sees only the own sites does not meet the others, but for $keep (batch 29). @param list<string> $keep */
    public static function options(Business|string $business, bool $withField = true, array $keep = []): array
    {
        $businessId = $business instanceof Business ? $business->getKey() : $business;
        self::ensureDefault($businessId);

        return StockLocation::withoutGlobalScope('business')->where('business_id', $businessId)->active()
            ->when(! $withField, fn ($q) => $q->whereNotIn('kind', ['field', StockLocation::SITE]))
            ->tap(fn ($q) => \App\Modules\ConProjects\Support\OwnSites::stores($q, (string) $businessId, $keep))
            ->pickerOrder()->get()
            ->mapWithKeys(fn (StockLocation $s) => [(string) $s->id => $s->label()])
            ->all();
    }

    /** Make a store the main one; the old main store stays as a plain store. */
    public static function makeDefault(StockLocation $store): void
    {
        DB::transaction(function () use ($store) {
            DB::table('businesses')->where('id', $store->business_id)->lock(\App\Modules\Ledger\Support\BooksLock::MODE)->first();
            StockLocation::withoutGlobalScope('business')->where('business_id', $store->business_id)
                ->where('is_default', true)->update(['is_default' => false]);
            StockLocation::withoutGlobalScope('business')->whereKey($store->getKey())->update(['is_default' => true]);
        });
    }
}
