<?php

namespace App\Modules\RestBills\Support;

use App\Models\Voucher;
use App\Modules\RestBills\Models\RestBill;
use App\Modules\RestSettings\Support\RestSettings;

/** M82.05 What a sale that is a bill of a restaurant shows wherever it is printed: food, discount, service charge, VAT and total on lines of their own. Added by hand (batch 46). */
final class BillLook
{
    /** Null for every other sale. @return array{bill: RestBill, charge_item: ?string, food: int, less: int, service: int, vat: int, inside: bool, total: int}|null */
    public static function of(Voucher $voucher): ?array
    {
        $bill = $voucher->voucher_type !== 'sale' ? null : RestBill::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->with(['waiter:id,name'])->first();

        return $bill === null ? null : [
            'bill' => $bill, 'charge_item' => RestSettings::of($voucher->business)['service_item_id'], 'food' => $bill->food_paisa, 'less' => $bill->less_paisa, 'service' => $bill->service_paisa, 'vat' => $bill->vat_paisa, 'inside' => $bill->vat_inside, 'total' => (int) $voucher->total_paisa,
        ];
    }
}
