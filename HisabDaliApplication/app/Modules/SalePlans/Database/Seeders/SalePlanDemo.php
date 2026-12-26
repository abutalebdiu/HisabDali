<?php

namespace App\Modules\SalePlans\Database\Seeders;

use App\Models\Business;
use App\Modules\Parties\Models\Party;
use App\Modules\PhoneGoods\Database\Seeders\PhoneShopDemoSeeder;
use App\Modules\SalePlans\Models\SalePlan;
use App\Modules\SalePlans\Support\SalePlans;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Serials\Models\SerialUnit;
use App\Modules\Serials\Support\Serials;
use App\Modules\UsedPhones\Support\SellRow;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Local demo for M63.05 in "নমুনা মোবাইল কর্নার": one phone sold by instalments a month ago, the first one paid, the second late. Invented and marked নমুনা. Safe to run again. Added by hand (batch 38). */
final class SalePlanDemo
{
    private const CUSTOMER = 'নমুনা কিস্তির ক্রেতা জামাল';

    public static function fill(Business $b, string $userId): void
    {
        $unit = Serials::find($b, PhoneShopDemoSeeder::imei(103));

        if ($unit?->state !== SerialUnit::IN_STOCK || SalePlan::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->exists() || Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('name', self::CUSTOMER)->exists()) {
            return;
        }

        DB::transaction(function () use ($b, $userId) {
            $today = CarbonImmutable::now('Asia/Dhaka');
            $cash = (string) SalesBook::cashAccountId($b);
            $party = new Party(['name' => self::CUSTOMER]);
            $party->forceFill(['business_id' => $b->getKey()])->save();
            [$sale] = SalesService::createSale($b, ['voucher_date' => $today->subDays(30)->toDateString(), 'party_id' => (string) $party->getKey(), 'items' => [SellRow::of($b, ['number' => PhoneShopDemoSeeder::imei(103), 'price' => '14500'], 'item')], 'payments' => [['account_id' => $cash, 'amount' => '4500']], 'notes' => 'নমুনা'], $userId);
            $plan = SalePlans::make($b, ['form_key' => (string) Str::uuid(), 'sale_id' => (string) $sale->getKey(), 'freq' => 'weekly', 'note' => 'নমুনা',
                'rows' => array_map(fn (int $ago) => ['due_on' => $today->subDays($ago)->toDateString(), 'paisa' => 250000], [16, 2, -12, -26])], $userId);
            SalePlans::take($b, $plan, ['form_key' => (string) Str::uuid(), 'paisa' => 250000, 'account_id' => $cash, 'note' => 'নমুনা'], $userId);
        });
    }
}
