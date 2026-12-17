<?php

namespace App\Modules\Vat\Support;

use App\Models\Business;
use App\Modules\Vat\Models\VatItemRate;
use App\Modules\Vat\Models\VatRate;

/**
 * M13.18 Batch 9 contract 3: what VAT a business charges.
 *
 *     VatBook::enabled($business);                                   // VAT on for this business?
 *     VatBook::lineVat($business, $itemId, 105000, '2026-12-17');
 *     // ['rate_id' => '…', 'kind' => 'standard', 'percent' => '15.00', 'vat_paisa' => 15750, 'inclusive' => false]
 *
 * enabled(): the owner switched VAT on (businesses.settings.vat.enabled)
 * and the business is VAT-registered (VatSettings can_enable). A business
 * that never opened the VAT settings page has VAT off.
 *
 * lineVat(): $amountPaisa is the line's amount after discount. The rate is
 * the item's own (vat_item_rates, when that rate is active), else the
 * business default rate; services take rates the same way. With VAT off,
 * no rate, or a rate switched off, kind is 'none' and vat_paisa 0. When
 * the business enters prices VAT-inclusive, vat_paisa is the VAT inside
 * the amount (VatMath); the extra key 'inclusive' says which. $date is
 * taken for a later rate history and not used yet: a rate changed today
 * applies to every bill made from today, old bills keep the rate written
 * on their lines [default to confirm]. Added by hand.
 */
final class VatBook
{
    public static function enabled(Business $business): bool
    {
        $own = VatSettings::own($business);

        return $own['enabled'] && VatSettings::canEnable($own['registration']);
    }

    /**
     * @return array{rate_id: ?string, kind: string, percent: string, vat_paisa: int, inclusive: bool}
     */
    public static function lineVat(Business $business, string $itemId, int $amountPaisa, string $date): array
    {
        if (! self::enabled($business)) {
            return self::none();
        }

        return self::lineVatWith(self::rateFor($business, $itemId), $amountPaisa, (bool) VatSettings::own($business)['prices_include_vat']);
    }

    /**
     * The VAT of an amount at a rate already looked up (used by the builders,
     * which read the rates of all lines at once with ratesFor()).
     *
     * @return array{rate_id: ?string, kind: string, percent: string, vat_paisa: int, inclusive: bool}
     */
    public static function lineVatWith(?VatRate $rate, int $amountPaisa, bool $inclusive): array
    {
        if ($rate === null) {
            return self::none();
        }

        $percent = number_format((float) $rate->percent, 2, '.', '');
        $hundredths = in_array($rate->kind, (array) VatSettings::get('zero_percent_kinds'), true) ? 0 : $rate->hundredths();

        return [
            'rate_id' => (string) $rate->getKey(),
            'kind' => (string) $rate->kind,
            'percent' => $hundredths === 0 ? '0.00' : $percent,
            'vat_paisa' => VatMath::vat($amountPaisa, $hundredths, $inclusive),
            'inclusive' => $inclusive,
        ];
    }

    /** The rate an item takes: its own active rate, else the business default; null when none. */
    public static function rateFor(Business $business, string $itemId): ?VatRate
    {
        return self::ratesFor($business, [$itemId])[$itemId] ?? null;
    }

    /**
     * Rates of many items at once: item id => rate (or null).
     *
     * @param  list<string>  $itemIds
     * @return array<string, ?VatRate>
     */
    public static function ratesFor(Business $business, array $itemIds): array
    {
        $businessId = (string) $business->getKey();
        $itemIds = array_values(array_unique(array_map('strval', $itemIds)));
        $default = self::defaultRate($business);
        $own = $itemIds === [] ? collect() : VatItemRate::withoutGlobalScope('business')->where('business_id', $businessId)
            ->whereIn('item_id', $itemIds)->with('rate')->get()->keyBy('item_id');

        $out = [];
        foreach ($itemIds as $id) {
            $rate = $own->get($id)?->rate;
            $out[$id] = $rate && $rate->active && (string) $rate->business_id === $businessId ? $rate : $default;
        }

        return $out;
    }

    /** The business default rate (settings.vat.default_rate_id), when it is active. */
    public static function defaultRate(Business $business): ?VatRate
    {
        $id = VatSettings::own($business)['default_rate_id'];

        if ($id === null) {
            return null;
        }

        return VatRate::withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($id)->where('active', true)->first();
    }

    /** Prices typed VAT-inclusive? */
    public static function inclusive(Business $business): bool
    {
        return (bool) VatSettings::own($business)['prices_include_vat'];
    }

    /** Is input VAT kept apart on purchases? (VAT on and the owner keeps purchase VAT on.) */
    public static function onPurchases(Business $business): bool
    {
        return self::enabled($business) && (bool) VatSettings::own($business)['purchase_vat'];
    }

    /** @return array{rate_id: null, kind: 'none', percent: '0.00', vat_paisa: 0, inclusive: false} */
    public static function none(): array
    {
        return ['rate_id' => null, 'kind' => 'none', 'percent' => '0.00', 'vat_paisa' => 0, 'inclusive' => false];
    }
}
