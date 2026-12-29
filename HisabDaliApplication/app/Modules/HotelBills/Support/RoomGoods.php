<?php

namespace App\Modules\HotelBills\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Items\Models\Item;
use Illuminate\Support\Collection;

/** M69.04 The goods offered on the page "on the room": those that went to rooms most often lately first, then by name. Reads only. Added by hand (batch 41). */
final class RoomGoods
{
    /** @return Collection<int, Item> */
    public static function all(Business $business): Collection
    {
        $items = Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Item::ACTIVE)->whereNotIn('id', array_values(StayItems::ids($business)))->with('baseUnit')->orderBy('name')->limit((int) BillSettings::get('goods_max'))->get();
        $often = VoucherLine::query()->withoutGlobalScope('business')->join('vouchers', 'vouchers.id', '=', 'voucher_lines.voucher_id')->where('vouchers.business_id', $business->getKey())->where('vouchers.voucher_type', 'sale')->where('vouchers.status', Voucher::POSTED)
            ->where('vouchers.voucher_date', '>=', now('Asia/Dhaka')->subDays((int) BillSettings::get('often_days'))->toDateString())->whereRaw("vouchers.meta->>'hotel_stay_id' IS NOT NULL")->whereRaw("vouchers.meta->>'hotel_kind' = ?", [StayMoney::CHARGE])->whereNotNull('voucher_lines.item_id')
            ->groupBy('voucher_lines.item_id')->selectRaw('voucher_lines.item_id as id, count(*) as n')->pluck('n', 'id');

        return $items->sortBy(fn (Item $i) => -(int) ($often[(string) $i->getKey()] ?? 0))->values();
    }
}
