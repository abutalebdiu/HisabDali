<?php

namespace App\Modules\Pos\Support;

use App\Models\Business;
use App\Modules\Pos\Models\Outlet;
use App\Modules\PriceLists\Models\PriceList;
use App\Modules\PriceLists\Models\PriceListLine;
use App\Modules\PriceLists\Models\PriceListParty;
use App\Modules\PriceLists\Support\PriceBook;
use App\Modules\PriceLists\Support\PriceListSettings;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\Vat\Support\VatBook;
use App\Modules\Vat\Support\VatSettings;

/**
 * M14.06 Everything one outlet's counter needs to go on selling without
 * internet: items with units, own price, VAT and stock; the price lists in
 * the order PosPrices looks through them; customers and their lists; money
 * accounts; the person's discount limit; the shift. The counter page keeps
 * it in the browser and the phone app reads the same JSON
 * (GET /panel/pos/{outlet}/catalogue). Written by hand (batch 10).
 *
 * The price order is the one of PosPrices::rate: the customer's own lists,
 * the outlet's list when it is of the kind in use, the business's default
 * list of that kind (then retail), the item's own price.
 */
final class PosCatalogue
{
    /** @return array<string, mixed> */
    public static function for(Business $business, Outlet $outlet, ?string $userId): array
    {
        $date = PosSettings::today();
        $items = self::items($business, $outlet);
        $shift = PosShifts::openAt($outlet);

        return [
            'server_time' => now()->toIso8601String(),
            'date' => $date,
            'business_id' => (string) $business->getKey(),
            'user_id' => (string) $userId,
            'outlet' => ['id' => (string) $outlet->getKey(), 'name' => (string) $outlet->name, 'kind' => (string) $outlet->price_kind, 'account_id' => (string) $outlet->payment_account_id, 'paper' => (string) $outlet->receipt_paper],
            'items' => (object) $items,
            'prices' => self::prices($business, $outlet, $date, array_keys($items)),
            'parties' => (object) SalesForms::partyOptions(),
            'accounts' => (object) SalesBook::paymentAccounts($business),
            'kinds' => PosSettings::kinds(),
            'vat_inclusive' => VatBook::enabled($business) && VatBook::inclusive($business),
            // Percent of the bill this person may give; null = no limit (M12.05).
            'discount_limit' => DiscountLimits::limitFor($business, $userId),
            // Batch 38 (M62.05): discounts of an Eid season, by item and day (SeasonPrices::forPage); null = none.
            'season' => \App\Modules\EidSeasons\Support\SeasonPrices::forPage($business),
            // Batch 39 (M66.02): quick keys of small goods; empty for every other business.
            'keys' => \App\Modules\SmallGoods\Support\SmallKeys::forCounter($business, $outlet),
            'max_lines' => (int) PosSettings::get('max_lines'),
            'max_payments' => (int) PosSettings::get('max_payment_lines'),
            'offline' => [
                'enabled' => (bool) PosSettings::forBusiness($business, 'offline_enabled'),
                'batch' => (int) PosSettings::get('offline.batch'),
                'retry_seconds' => (int) PosSettings::get('offline.retry_seconds'),
                'catalogue_minutes' => (int) PosSettings::get('offline.catalogue_minutes'),
                'timeout_seconds' => (int) PosSettings::get('offline.timeout_seconds'),
                'queue_max' => (int) PosSettings::get('offline.queue_max'),
                'max_age_days' => (int) PosSettings::get('offline.max_age_days'),
            ],
            'shift' => [
                'required' => PosShifts::required($business),
                'open' => $shift ? ['id' => (string) $shift->getKey(), 'number' => (string) $shift->number, 'opened_at' => $shift->opened_at?->toIso8601String()] : null,
            ],
        ];
    }

    /**
     * PosForms::items with the VAT rate of each item in hundredths of a
     * percent (0 without VAT), at most offline.catalogue_max items.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function items(Business $business, Outlet $outlet): array
    {
        $items = array_slice(PosForms::items($business, $outlet), 0, (int) PosSettings::get('offline.catalogue_max'), true);
        $rates = VatBook::enabled($business) ? VatBook::ratesFor($business, array_keys($items)) : [];
        $zero = (array) VatSettings::get('zero_percent_kinds');

        foreach ($items as $id => &$item) {
            $rate = $rates[$id] ?? null;
            $item['vat'] = $rate === null || in_array($rate->kind, $zero, true) ? 0 : $rate->hundredths();
        }
        unset($item);

        return $items;
    }

    /**
     * The price lists that can apply today.
     *
     * @param  list<string>  $itemIds
     * @return array{lists: object, order: array<string, list<string>>, parties: object} lists: id => {name, rates: item => {unit => paisa}};
     *                                                                                   order: price kind => list ids; parties: party => list ids
     */
    public static function prices(Business $business, Outlet $outlet, string $date, array $itemIds): array
    {
        $businessId = (string) $business->getKey();
        $names = [];
        $order = [];

        $own = $outlet->price_list_id ? PriceList::withoutGlobalScope('business')->where('business_id', $businessId)->find($outlet->price_list_id) : null;

        foreach (PosSettings::kinds() as $kind) {
            $order[$kind] = [];
            foreach (PriceBook::candidates($business, null, $date, $own && $own->kind === $kind ? (string) $own->id : null, $kind) as $list) {
                $order[$kind][] = (string) $list->id;
                $names[(string) $list->id] = (string) $list->name;
            }
        }

        // The customers' own lists, in the order of PriceBook::partyLists.
        $rows = PriceListParty::withoutGlobalScope('business')->where('business_id', $businessId)->get(['party_id', 'price_list_id']);
        $lists = PriceList::withoutGlobalScope('business')->where('business_id', $businessId)->validOn($date)
            ->whereIn('id', $rows->pluck('price_list_id')->unique()->values())->get()->keyBy(fn (PriceList $l) => (string) $l->id);
        $kindOrder = array_flip(array_values((array) PriceListSettings::get('party_kind_order')));
        $parties = [];

        foreach ($rows->groupBy(fn ($r) => (string) $r->party_id) as $partyId => $of) {
            $ids = $of->map(fn ($r) => $lists->get((string) $r->price_list_id))->filter()
                ->sort(fn (PriceList $a, PriceList $b) => [$kindOrder[$a->kind] ?? 99, (string) $b->valid_from?->format('Y-m-d')]
                    <=> [$kindOrder[$b->kind] ?? 99, (string) $a->valid_from?->format('Y-m-d')])
                ->map(fn (PriceList $l) => (string) $l->id)->values()->all();

            if ($ids !== []) {
                $parties[$partyId] = $ids;
                foreach ($ids as $id) {
                    $names[$id] = (string) $lists->get($id)->name;
                }
            }
        }

        $wanted = array_flip($itemIds);
        $rates = [];
        PriceListLine::withoutGlobalScope('business')->whereIn('price_list_id', array_keys($names))
            ->toBase()->select(['price_list_id', 'item_id', 'unit_id', 'rate_paisa'])->orderBy('id')
            ->each(function ($line) use (&$rates, $wanted) {
                if (isset($wanted[(string) $line->item_id])) {
                    $rates[(string) $line->price_list_id][(string) $line->item_id][(string) $line->unit_id] = (int) $line->rate_paisa;
                }
            }, 1000);

        return [
            'lists' => (object) array_map(fn (string $id) => ['name' => $names[$id], 'rates' => (object) ($rates[$id] ?? [])], array_combine(array_keys($names), array_keys($names))),
            'order' => $order,
            'parties' => (object) $parties,
        ];
    }
}
