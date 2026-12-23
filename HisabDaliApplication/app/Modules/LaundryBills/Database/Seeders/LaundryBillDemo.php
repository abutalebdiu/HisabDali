<?php

namespace App\Modules\LaundryBills\Database\Seeders;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\LaundryBills\Models\LaundryBill;
use App\Modules\LaundryBills\Support\Bills;
use App\Modules\LaundryClaims\Models\LaundryClaim;
use App\Modules\LaundryClaims\Support\Claims;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\Sales\Support\SalesBook;
use Illuminate\Support\Str;

/** Local demo for M43.05, called by LaundryDemoSeeder: an advance, a bill with something due and a claim that is talked about. Invented. Does nothing when there are bills or claims. Added by hand (batch 27). */
final class LaundryBillDemo
{
    public static function fill(Business $business): void
    {
        $orders = LaundryOrder::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereNull('bill_id')->where('total_paisa', '>', 0)->whereNotNull('party_id');
        $cash = SalesBook::cashAccountId($business);

        if ($cash === null || LaundryBill::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists() || LaundryClaim::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $by = (string) $business->owner_id;
        $money = fn (string $taka) => [['account_id' => $cash, 'amount' => $taka]];
        // The one that is ready gets its bill; the others wait.
        $billed = (clone $orders)->where('state', LaundryOrder::READY)->orderBy('serial')->first() ?? (clone $orders)->whereIn('state', [LaundryOrder::PLANNED, LaundryOrder::ACTIVE])->orderBy('serial')->first();
        $billed === null || Bills::create($billed, $money('100'), $by, ['notes' => 'নমুনা তথ্য']);
        $next = (clone $orders)->whereIn('state', [LaundryOrder::PLANNED, LaundryOrder::ACTIVE])->orderBy('serial')->first();

        if ($next !== null && ! Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('voucher_type', 'collection')->whereRaw("meta->>'laundry_order_id' IS NOT NULL")->exists()) {
            Bills::advance($next, $money('50'), $by, ['notes' => 'নমুনা তথ্য']);
            Claims::open($business, ['form_key' => (string) Str::uuid(), 'piece_id' => (string) $next->pieces()->value('id'), 'kind' => 'colour', 'seen_on' => $next->taken_on->toDateString(), 'note' => 'নমুনা তথ্য: হাতার কাছে রং হালকা হয়েছে'], $by);
        }
    }
}
