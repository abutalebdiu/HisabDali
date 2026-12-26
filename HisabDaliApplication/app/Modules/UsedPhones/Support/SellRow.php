<?php

namespace App\Modules\UsedPhones\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\PhoneGoods\Models\PhoneGood;
use App\Modules\Serials\Models\SerialUnit;
use App\Modules\Serials\Support\Serials;
use App\Modules\Stock\Support\Stores;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M63.04, M63.05 One line of a sale out of what a person types: an IMEI (then
 * the good is known), or a good out of the list and, when it has numbers, its
 * IMEI. Gives the row SalesService::createSale takes. Added by hand (batch 38).
 */
final class SellRow
{
    /**
     * @param  array<string, mixed>  $row  number (one or more, a space, comma or line between), item_id, qty, price (taka for one)
     * @return array<string, mixed>
     *
     * @throws PhoneShopException goods, number, not_here, other_good, qty, ask_number
     */
    public static function of(Business $b, array $row, string $field): array
    {
        $numbers = array_values(array_filter(preg_split('/[\s,;]+/u', trim((string) ($row['number'] ?? ''))) ?: []));
        $units = [];

        foreach ($numbers as $n) {
            $unit = Serials::find($b, $n) ?? throw new PhoneShopException('used_phones.number', ['n' => Display::digits($n)], $field.'.number');
            $unit->state === SerialUnit::IN_STOCK || throw new PhoneShopException('used_phones.not_here', ['n' => Display::digits($n)], $field.'.number');
            $units[(string) $unit->getKey()] = $unit;
        }

        $first = $units === [] ? null : reset($units);
        $itemId = $first !== null ? (string) $first->item_id : (string) ($row['item_id'] ?? '');
        $item = Str::isUuid($itemId) ? Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->find($itemId) : null;
        $item ?? throw new PhoneShopException('used_phones.goods', [], $field.'.item_id');

        if (collect($units)->contains(fn (SerialUnit $u) => (string) $u->item_id !== $itemId) || ($first !== null && filled($row['item_id'] ?? null) && (string) $row['item_id'] !== $itemId)) {
            throw new PhoneShopException('used_phones.other_good', [], $field.'.number');
        }

        $qty = $units !== [] ? (string) count($units) : (filled($row['qty'] ?? null) ? (string) $row['qty'] : '1');

        if ($units === [] && PhoneGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('item_id', $itemId)->first()?->numbered()) {
            throw new PhoneShopException('used_phones.ask_number', ['name' => $item->name], $field.'.number');
        }

        filled($row['price'] ?? null) || throw new PhoneShopException('used_phones.price', ['name' => $item->name], $field.'.price');

        return ['item_id' => $itemId, 'qty' => $qty, 'unit_id' => (string) $item->base_unit_id, 'rate' => (string) $row['price'], 'serials' => array_keys($units)]
            + ($item->track_stock && $item->item_type !== 'service' ? ['stock_location_id' => self::store($b, $itemId)] : []);
    }

    /** Where most of it stands; the main store when nothing is written. */
    public static function store(Business $b, string $itemId): string
    {
        return (string) (DB::table('stock_balances as s')->join('stock_locations as l', 'l.id', '=', 's.stock_location_id')->where('l.business_id', $b->getKey())->where('l.status', 'active')->where('s.item_id', $itemId)->where('s.qty_base', '>', 0)->orderByDesc('s.qty_base')->value('s.stock_location_id')
            ?? Stores::ensureDefault($b)->getKey());
    }
}
