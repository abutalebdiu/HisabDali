<?php

namespace App\Modules\Vat\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Vat\Models\VatItemRate;
use App\Modules\Vat\Models\VatRate;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M13.18 The business's VAT rates and which item takes which: the
 * starting rates (VatSettings default_rates) when a business first
 * switches VAT on, and the item → rate list of the VAT items page.
 * Added by hand.
 */
final class VatRates
{
    /**
     * Add the starting rates when the business has none, and make the first
     * standard one the default when no default is set. Returns the number
     * of rates added.
     */
    public static function ensureDefaults(Business $business, ?string $userId = null): int
    {
        return DB::transaction(function () use ($business, $userId) {
            $businessId = (string) $business->getKey();
            $added = 0;

            if (! VatRate::withoutGlobalScope('business')->where('business_id', $businessId)->exists()) {
                $en = app()->getLocale() === 'en';

                foreach ((array) VatSettings::get('default_rates') as $row) {
                    $rate = new VatRate([
                        'name' => (string) ($en ? ($row['name_en'] ?? $row['name_bn']) : ($row['name_bn'] ?? $row['name_en'])),
                        'kind' => (string) $row['kind'],
                        'percent' => (string) $row['percent'],
                        'notes' => null,
                        'active' => true,
                    ]);
                    $rate->business_id = $businessId;
                    $rate->save();
                    $added++;
                }

                Audit::record('core.ledger.vat.rates_added', $business,
                    summary: __('vat.audit.rates_added', ['count' => $added], 'bn'),
                    meta: ['count' => $added], business: $business);
            }

            if (VatBook::defaultRate($business) === null) {
                $standard = VatRate::withoutGlobalScope('business')->where('business_id', $businessId)->where('active', true)
                    ->orderByRaw("CASE WHEN kind = 'standard' THEN 0 ELSE 1 END")->orderByDesc('percent')->first();

                if ($standard) {
                    self::setDefault($business, (string) $standard->getKey());
                }
            }

            return $added;
        });
    }

    /** Write settings.vat.default_rate_id (keeps every other setting). */
    public static function setDefault(Business $business, ?string $rateId): void
    {
        $settings = (array) ($business->settings ?? []);
        $vat = (array) ($settings['vat'] ?? []);
        $vat['default_rate_id'] = $rateId;
        $settings['vat'] = $vat;
        $business->forceFill(['settings' => $settings])->save();
    }

    /**
     * Set the rate of many items at once: item id => rate id, or '' / null
     * for "the business default" (the row is removed). Only items and active
     * rates of this business are taken. Returns the number of items changed.
     *
     * @param  array<string, ?string>  $choices
     */
    public static function assign(Business $business, array $choices, ?string $userId = null): int
    {
        $businessId = (string) $business->getKey();
        $itemIds = Item::withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('id', array_keys($choices))->pluck('id')->map(fn ($id) => (string) $id)->all();
        $rateIds = VatRate::withoutGlobalScope('business')->where('business_id', $businessId)->where('active', true)->pluck('id')->map(fn ($id) => (string) $id)->all();

        return DB::transaction(function () use ($business, $businessId, $choices, $itemIds, $rateIds, $userId) {
            $now = VatItemRate::withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('item_id', $itemIds)->get()->keyBy('item_id');
            $changed = [];

            foreach ($itemIds as $itemId) {
                $want = filled($choices[$itemId] ?? null) ? (string) $choices[$itemId] : null;

                if ($want !== null && ! in_array($want, $rateIds, true)) {
                    continue;
                }

                $row = $now->get($itemId);
                $had = $row ? (string) $row->vat_rate_id : null;

                if ($had === $want) {
                    continue;
                }

                if ($want === null) {
                    $row->delete();
                } elseif ($row) {
                    $row->forceFill(['vat_rate_id' => $want, 'updated_by' => $userId])->save();
                } else {
                    $new = new VatItemRate;
                    $new->forceFill(['business_id' => $businessId, 'item_id' => $itemId, 'vat_rate_id' => $want, 'updated_by' => $userId])->save();
                }

                $changed[$itemId] = ['old' => $had, 'new' => $want];
            }

            if ($changed !== []) {
                Audit::record('core.ledger.vat.items_updated', $business,
                    summary: __('vat.audit.items_updated', ['count' => count($changed)], 'bn'),
                    changes: $changed, business: $business);
            }

            return count($changed);
        });
    }

    /** Is a rate in use (an item takes it, or it is the business default)? */
    public static function inUse(Business $business, VatRate $rate): bool
    {
        return VatSettings::own($business)['default_rate_id'] === (string) $rate->getKey()
            || VatItemRate::withoutGlobalScope('business')->where('vat_rate_id', $rate->getKey())->exists();
    }
}
