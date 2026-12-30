<?php

namespace App\Modules\PriceLists\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\PriceLists\Models\PriceList;
use App\Modules\PriceLists\Models\PriceListLine;
use App\Modules\PriceLists\Models\PriceListParty;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M12.06 Price list rules that are not plain CRUD. Written by hand
 * (batch 9).
 *
 *  - One default list per business and kind: saving a list as the default
 *    takes the mark off the other list of that kind. A default list must
 *    be active.
 *  - Lines: one rate per item and unit, above zero, in a unit the item can
 *    be sold in (ItemUnits); the editor sends the whole list of lines and
 *    it replaces the old one.
 *  - Customers: a party of the business, active; given the list once.
 *  - A list an outlet (M14.04) uses as its price list is not deleted.
 */
final class PriceLists
{
    /** Add or change a list. @throws PriceListException */
    public static function save(Business $business, ?PriceList $list, array $data, ?string $userId): PriceList
    {
        return DB::transaction(function () use ($business, $list, $data, $userId) {
            $creating = $list === null;
            $list ??= new PriceList;

            if (! empty($data['is_default']) && empty($data['active'])) {
                throw new PriceListException('default_inactive', [], 'is_default');
            }

            $list->fill([
                'name' => $data['name'],
                'kind' => $data['kind'],
                'valid_from' => $data['valid_from'] ?? null,
                'valid_to' => $data['valid_to'] ?? null,
                'is_default' => (bool) ($data['is_default'] ?? false),
                'active' => (bool) ($data['active'] ?? true),
                'notes' => $data['notes'] ?? null,
            ]);
            $list->business_id = $business->getKey();
            if ($creating) {
                $list->created_by = $userId;
            }

            if ($list->is_default) {
                DB::table('businesses')->where('id', $business->getKey())->lock(\App\Modules\Ledger\Support\BooksLock::MODE)->first();
                PriceList::withoutGlobalScope('business')->where('business_id', $business->getKey())
                    ->where('kind', $list->kind)->where('is_default', true)
                    ->when($list->exists, fn ($q) => $q->whereKeyNot($list->getKey()))
                    ->update(['is_default' => false]);
            }

            $list->save();

            Audit::record($creating ? 'core.sales.price_list.created' : 'core.sales.price_list.updated', $list,
                summary: __($creating ? 'price_lists.audit.created' : 'price_lists.audit.updated', ['name' => $list->name], 'bn'),
                changes: $creating ? [] : Audit::diff($list),
                business: $business);

            return $list;
        });
    }

    /**
     * Replace the lines of a list.
     *
     * @param  list<array{item_id: string, unit_id: string, rate: string}>  $rows  rates in taka, English digits
     *
     * @throws PriceListException
     */
    public static function saveLines(Business $business, PriceList $list, array $rows, ?string $userId): int
    {
        $max = (int) PriceListSettings::get('max_lines');

        if (count($rows) > $max) {
            throw new PriceListException('too_many_lines', ['max' => \App\Support\Display::number($max)], 'lines');
        }

        $businessId = (string) $business->getKey();
        $items = Item::withoutGlobalScope('business')->where('business_id', $businessId)
            ->whereIn('id', array_values(array_unique(array_column($rows, 'item_id'))))
            ->with(['baseUnit', 'packUnit'])->get()->keyBy(fn (Item $i) => (string) $i->id);

        $clean = [];
        $seen = [];

        foreach (array_values($rows) as $i => $row) {
            $item = $items->get((string) $row['item_id']);

            if (! $item) {
                throw new PriceListException('item_missing', ['n' => \App\Support\Display::number($i + 1)], "lines.$i.item_id");
            }

            $unitId = (string) $row['unit_id'];
            if (! isset(ItemUnits::options($item, $business)[$unitId])) {
                throw new PriceListException('unit_not_for_item', ['item' => $item->name], "lines.$i.unit_id");
            }

            $key = $item->id.'|'.$unitId;
            if (isset($seen[$key])) {
                throw new PriceListException('duplicate_line', ['item' => $item->name], "lines.$i.unit_id");
            }
            $seen[$key] = true;

            $paisa = Money::toPaisa(Num::format(Num::parse((string) $row['rate'], 2), 2));
            if ($paisa <= 0) {
                throw new PriceListException('rate_required', ['item' => $item->name], "lines.$i.rate");
            }

            $clean[] = ['item_id' => (string) $item->id, 'unit_id' => $unitId, 'rate_paisa' => $paisa];
        }

        return DB::transaction(function () use ($business, $list, $clean, $businessId) {
            $before = PriceListLine::withoutGlobalScope('business')->where('price_list_id', $list->getKey())->count();
            PriceListLine::withoutGlobalScope('business')->where('price_list_id', $list->getKey())->delete();

            foreach ($clean as $row) {
                $line = new PriceListLine($row);
                $line->business_id = $businessId;
                $line->price_list_id = $list->getKey();
                $line->save();
            }

            $list->touch();
            // Online products that take their price from the list (M15.05, batch 12).
            \App\Modules\Listings\Support\ListingRefresh::touched($business);

            Audit::record('core.sales.price_list.rates_saved', $list,
                summary: __('price_lists.audit.rates_saved', ['name' => $list->name, 'count' => count($clean)], 'bn'),
                meta: ['lines_before' => $before, 'lines_after' => count($clean)],
                business: $business);

            return count($clean);
        });
    }

    /**
     * New prices for goods that are on the list already; nothing else of it
     * changes. only_if: only while the price still is that one. Added by hand
     * (batch 39, M64.04: a company changed its prices).
     *
     * @param  list<array{item_id: string, unit_id: string, rate_paisa: int, only_if?: int}>  $rates
     */
    public static function setRates(Business $business, PriceList $list, array $rates): int
    {
        return DB::transaction(function () use ($business, $list, $rates) {
            $done = 0;

            foreach ($rates as $rate) {
                $done += PriceListLine::withoutGlobalScope('business')->where('price_list_id', $list->getKey())->where('item_id', $rate['item_id'])->where('unit_id', $rate['unit_id'])
                    ->when(isset($rate['only_if']), fn ($q) => $q->where('rate_paisa', $rate['only_if']))->update(['rate_paisa' => $rate['rate_paisa'], 'updated_at' => now()]);
            }

            if ($done > 0) {
                $list->touch();
                \App\Modules\Listings\Support\ListingRefresh::touched($business, array_values(array_unique(array_column($rates, 'item_id'))));
                Audit::record('core.sales.price_list.rates_saved', $list, summary: __('price_lists.audit.rates_saved', ['name' => $list->name, 'count' => $done], 'bn'), meta: ['lines_changed' => $done], business: $business);
            }

            return $done;
        });
    }

    /** Give a customer this list. @throws PriceListException */
    public static function addParty(Business $business, PriceList $list, string $partyId, ?string $userId): PriceListParty
    {
        $party = Party::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('status', Party::ACTIVE)->find($partyId);

        if (! $party) {
            throw new PriceListException('party_missing', [], 'party_id');
        }

        $exists = PriceListParty::withoutGlobalScope('business')->where('price_list_id', $list->getKey())->where('party_id', $party->id)->exists();
        if ($exists) {
            throw new PriceListException('party_already', ['name' => $party->name], 'party_id');
        }

        $link = new PriceListParty;
        $link->forceFill([
            'business_id' => $business->getKey(),
            'price_list_id' => $list->getKey(),
            'party_id' => $party->id,
            'created_by' => $userId,
        ])->save();

        Audit::record('core.sales.price_list.party_added', $list,
            summary: __('price_lists.audit.party_added', ['name' => $list->name, 'party' => $party->name], 'bn'),
            meta: ['party_id' => (string) $party->id], business: $business);

        return $link;
    }

    /** Take a customer off this list. */
    public static function removeParty(Business $business, PriceList $list, PriceListParty $link): void
    {
        $name = (string) $link->party?->name;
        $link->delete();

        Audit::record('core.sales.price_list.party_removed', $list,
            summary: __('price_lists.audit.party_removed', ['name' => $list->name, 'party' => $name], 'bn'),
            meta: ['party_id' => (string) $link->party_id], business: $business);
    }

    /** Delete a list with its lines and customers. @throws PriceListException */
    public static function delete(Business $business, PriceList $list): void
    {
        if (Schema::hasTable('pos_outlets') && DB::table('pos_outlets')->where('price_list_id', $list->getKey())->exists()) {
            throw new PriceListException('used_by_outlet', ['name' => $list->name], 'name');
        }

        DB::transaction(function () use ($business, $list) {
            $name = $list->name;
            $list->delete();

            Audit::record('core.sales.price_list.deleted', null,
                summary: __('price_lists.audit.deleted', ['name' => $name], 'bn'),
                meta: ['price_list_id' => (string) $list->getKey()], business: $business);
        });
    }
}
