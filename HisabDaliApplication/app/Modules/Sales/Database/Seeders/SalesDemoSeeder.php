<?php

namespace App\Modules\Sales\Database\Seeders;

use App\Models\Business;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\Harvests\Models\Harvest;
use App\Modules\Items\Models\Item;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Database\Seeder;

/**
 * M12 demo sales. Shop "রহিম ট্রেডার্স": a credit sale of rice to নাসির
 * পাইকার with a bill discount, a cash sale (oil and home delivery) to a
 * walk-in buyer, money collected from নাসির পাইকার, and one bottle of oil
 * taken back from the cash sale. Farm (the business of the first demo
 * harvest): 5 মণ of the harvest sold to a new buyer, করিম মিয়া (42 kg a মণ),
 * part paid. Everything through SalesService, so the vouchers, stock and
 * ledger are the real ones. Runs once (skips a business that has sales);
 * needs the Stock and Harvest demo seeders first.
 */
class SalesDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! Vouchers::hasType('sale')) {
            $this->command?->warn('SalesDemoSeeder: the voucher engine is missing; no demo sales.');

            return;
        }

        $this->shop();
        $this->farm();
    }

    private function shop(): void
    {
        $shop = Business::query()->where('name', 'রহিম ট্রেডার্স')->where('status', 'active')->first();

        if (! $shop || $this->hasSales($shop)) {
            return;
        }

        $owner = (string) $shop->owner_id;
        $item = fn (string $name) => Item::withoutGlobalScope('business')->where('business_id', $shop->id)->where('name', $name)->first();
        $party = fn (string $name) => Party::withoutGlobalScope('business')->where('business_id', $shop->id)->where('name', $name)->first();
        $store = StockLocation::withoutGlobalScope('business')->where('business_id', $shop->id)->where('name', 'দোকান')->first();
        $cash = SalesBook::cashAccountId($shop);
        $unit = fn (string $key) => (string) Unit::where('key', $key)->value('id');
        $day = fn (string $date) => min($date, now('Asia/Dhaka')->toDateString());

        $rice = $item('মিনিকেট চাল');
        $oil = $item('সয়াবিন তেল ৫ লিটার');
        $delivery = $item('হোম ডেলিভারি');
        $nasir = $party('নাসির পাইকার');

        if (! $rice || ! $oil || ! $store || ! $cash || ! $nasir) {
            $this->command?->warn('SalesDemoSeeder: রহিম ট্রেডার্স lacks the demo items, store "দোকান", cash or নাসির পাইকার; no shop sales.');

            return;
        }

        // 1. Credit sale: 2 bags of rice at ৳3,400 a bag, ৳100 off the bill, ৳3,000 paid now.
        SalesService::createSale($shop, [
            'voucher_date' => $day('2026-12-10'),
            'party_id' => $nasir->id,
            'items' => [
                ['item_id' => $rice->id, 'stock_location_id' => $store->id, 'qty' => '2', 'unit_id' => $unit('bag'), 'rate' => '3400'],
            ],
            'bill_discount_type' => 'amount',
            'bill_discount_value' => '100',
            'payments' => [['account_id' => $cash, 'amount' => '3000']],
            'notes' => 'হাটের দিনের পাইকারি',
        ], $owner, 'system');

        // 2. Cash sale to a walk-in buyer: 2 bottles of oil and home delivery, paid in full.
        $lines = [['item_id' => $oil->id, 'stock_location_id' => $store->id, 'qty' => '2', 'unit_id' => $unit('piece'), 'rate' => '860', 'discount_type' => 'percent', 'discount_value' => '2']];
        if ($delivery) {
            $lines[] = ['item_id' => $delivery->id, 'stock_location_id' => null, 'qty' => '1', 'unit_id' => ItemUnits::defaultUnit($delivery, $shop), 'rate' => '30'];
        }
        // Oil ৳1,720.00 less 2% (৳34.40) = ৳1,685.60, delivery ৳30.00: ৳1,715.60, all paid.
        [$cashSale] = SalesService::createSale($shop, [
            'voucher_date' => $day('2026-12-11'),
            'items' => $lines,
            'payments' => [['account_id' => $cash, 'amount' => $delivery ? '1715.60' : '1685.60']],
        ], $owner, 'system');

        // 3. Money from নাসির পাইকার: ৳2,000 of the ৳3,700 due (৳6,800 − ৳100 − ৳3,000).
        SalesService::createCollection($shop, [
            'party_id' => $nasir->id,
            'voucher_date' => $day('2026-12-12'),
            'payments' => [['account_id' => $cash, 'amount' => '2000']],
            'notes' => 'নগদে দিলেন',
        ], $owner, 'system');

        // 4. One bottle of oil back from the cash sale: half of ৳1,685.60 = ৳842.80, all paid back
        //    (a sale without a buyer pays the full value back, MSG-M12.03-05).
        $oilLine = SalesBook::lines($cashSale, 'item')->firstWhere('item_id', $oil->id);
        if ($oilLine) {
            SalesService::createReturn($shop, $cashSale, [
                'voucher_date' => $day('2026-12-12'),
                'return_reason' => 'বোতলের মুখ ফাটা ছিল',
                'lines' => [(string) $oilLine->id => ['qty' => '1', 'stock_location_id' => $store->id]],
                'refunds' => [['account_id' => $cash, 'amount' => '842.80']],
            ], $owner, 'system');
        }
    }

    private function farm(): void
    {
        $harvest = Harvest::withoutGlobalScope('business')->where('status', 'posted')->where('line_role', Harvest::MAIN)
            ->whereNotNull('stock_location_id')->orderBy('created_at')->first();

        if (! $harvest) {
            return;
        }

        $business = Business::query()->find($harvest->business_id);

        if (! $business || $business->status !== 'active' || $this->hasSales($business)) {
            return;
        }

        $maund = (string) Unit::where('key', 'maund')->value('id');
        $cash = SalesBook::cashAccountId($business);

        if (! $cash || ! Item::withoutGlobalScope('business')->whereKey($harvest->item_id)->exists()) {
            return;
        }

        // 5 মণ at ৳1,200 a মণ, the buyer weighs 42 kg to the মণ (210 kg leave stock); ৳4,000 paid now.
        SalesService::createSale($business, [
            'voucher_date' => now('Asia/Dhaka')->toDateString(),
            'new_party_name' => 'করিম মিয়া',
            'new_party_village' => 'রামপুর',
            'items' => [
                ['item_id' => $harvest->item_id, 'stock_location_id' => $harvest->stock_location_id, 'qty' => '5', 'unit_id' => $maund, 'kg_per_maund' => '42', 'rate' => '1200'],
            ],
            'payments' => [['account_id' => $cash, 'amount' => '4000']],
            'notes' => 'বাড়ি থেকে পাইকার নিয়ে গেলেন',
        ], (string) $business->owner_id, 'system');
    }

    private function hasSales(Business $business): bool
    {
        return Voucher::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('voucher_type', 'sale')->exists();
    }
}
