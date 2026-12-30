<?php

namespace App\Modules\MedReturns\Database\Seeders;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\CompanyDues\Support\Companies;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Lots\Models\Lot;
use App\Modules\MedGoods\Models\MedDetail;
use App\Modules\MedGoods\Support\Medicines;
use App\Modules\MedReturns\Support\Returns;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\Stores;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo for M83: "নমুনা ফার্মেসি" of রহিম উদ্দিন: twelve medicines with
 * invented names (three generics that do not exist), bought from a company
 * and a distributor with batches and a due, one batch out of date and one
 * soon, two weeks of sales by strip and piece, one return that waits and one
 * that was exchanged. No real medicine, no dose and no price to go by. Safe
 * to run again, also after the tables were rolled back. Added by hand
 * (batch 46).
 */
class PharmacyDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা ফার্মেসি';

    private const OWNER = '+8801711000001';

    /** brand, generic, strength, form, pieces of a strip, strips of a box, price of one piece (taka), cost of one piece (taka) */
    private const MEDICINES = [
        ['নমুনা ট্যাব ক', 'নমুনা জেনেরিক ১', '500 mg', 'tablet', 10, 10, '2', '1.60'],
        ['নমুনা ট্যাব খ', 'নমুনা জেনেরিক ১', '500 mg', 'tablet', 12, 10, '2.20', '1.75'],
        ['নমুনা ট্যাব গ', 'নমুনা জেনেরিক ১', '250 mg', 'tablet', 10, 10, '1.20', '0.95'],
        ['নমুনা ক্যাপ ঘ', 'নমুনা জেনেরিক ২', '20 mg', 'capsule', 14, 4, '6', '4.80'],
        ['নমুনা ক্যাপ ঙ', 'নমুনা জেনেরিক ২', '20 mg', 'capsule', 10, 6, '6.50', '5.10'],
        ['নমুনা ক্যাপ চ', 'নমুনা জেনেরিক ২', '40 mg', 'capsule', 10, 3, '9', '7.20'],
        ['নমুনা সিরাপ ছ', 'নমুনা জেনেরিক ৩', '100 ml', 'syrup', null, null, '65', '52'],
        ['নমুনা সিরাপ জ', 'নমুনা জেনেরিক ৩', '60 ml', 'syrup', null, null, '45', '36'],
        ['নমুনা ড্রপ ঝ', 'নমুনা জেনেরিক ৩', '15 ml', 'drops', null, null, '40', '32'],
        ['নমুনা স্যালাইন ঞ', null, null, 'saline', null, 20, '6', '4.70'],
        ['নমুনা মলম ট', null, '10 g', 'cream', null, null, '35', '28'],
        ['নমুনা ট্যাব ঠ', null, '5 mg', 'tablet', 10, 5, '3', '2.40'],
    ];

    public static function business(): ?Business
    {
        return Business::query()->where('name', self::BUSINESS)->where('status', 'active')->whereIn('owner_id', User::query()->where('mobile', self::OWNER)->select('id'))->first();
    }

    public function run(): void
    {
        $owner = User::query()->where('mobile', self::OWNER)->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'pharmacy', 'district' => 'gazipur', 'upazila' => 'শ্রীপুর', 'address' => 'নমুনা বাজার']);

        foreach (['M83', 'M09', 'M11', 'M12', 'M14', 'M34'] as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => $module], ['enabled' => true]);
        }

        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            // Vouchers of an earlier run stand even when the tables of the pharmacy were rolled back: then nothing is written.
            $there = MedDetail::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists() || Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists();
            $there || DB::transaction(function () use ($business, $owner) {
                BusinessBooks::setUp($business);
                self::fill($business, (string) $owner->getKey());
            });
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    private static function fill(Business $b, string $by): void
    {
        $today = CarbonImmutable::now('Asia/Dhaka')->startOfDay();
        $day = fn (int $back) => $today->subDays($back)->toDateString();
        $on = fn (int $ahead) => $today->addDays($ahead)->toDateString();
        $company = (string) Companies::add($b, ['party_name' => 'নমুনা ফার্মা', 'pays_in_days' => 30, 'agreed' => 'নমুনা: মেয়াদ শেষের মাল বদলে দেওয়ার কথা আছে'], $by)->party_id;
        $seller = (string) Companies::add($b, ['party_name' => 'নমুনা ডিস্ট্রিবিউটর', 'pays_in_days' => 15], $by)->party_id;
        $meds = [];

        foreach (self::MEDICINES as $i => [$brand, $generic, $strength, $form, $strip, $box, $price, $cost]) {
            $meds[$i] = Medicines::create($b, ['brand' => $brand, 'generic' => $generic, 'strength' => $strength, 'form' => $form, 'kind' => 'medicine', 'company_party_id' => $i % 2 === 0 ? $company : null, 'company_name' => $i % 2 === 0 ? null : 'নমুনা ল্যাব',
                'strip_pieces' => $strip, 'box_count' => $box, 'sell_piece' => $price, 'buy_price' => $cost, 'low_stock_qty' => '20', 'shelf' => 'তাক '.($i % 3 + 1), 'note' => 'নমুনা'], null, $by);
        }

        // [days ago, from whom, medicine => [pieces, batch, days until it ends]]
        $buy = function (int $back, string $party, array $rows) use ($b, $by, $day, $on, $meds) {
            PurchaseBook::purchase($b, ['voucher_date' => $day($back), 'party_id' => $party, 'pay_mode' => 'none', 'notes' => 'নমুনা', 'lines' => array_map(fn (int $i, array $r) => [
                'item_id' => (string) $meds[$i]->item_id, 'unit_id' => (string) $meds[$i]->item->base_unit_id, 'qty' => (string) $r[0], 'rate' => self::MEDICINES[$i][7], 'batch_no' => $r[1], 'expiry_date' => $on($r[2]),
            ], array_keys($rows), $rows)], $by);
        };
        $buy(200, $company, [0 => [60, 'N-101', -12], 6 => [6, 'N-106', -20]]);
        $buy(60, $seller, [1 => [240, 'N-201', 400], 3 => [280, 'N-203', 25], 5 => [90, 'N-205', 500], 7 => [20, 'N-207', 300]]);
        $buy(30, $company, [0 => [400, 'N-300', 600], 2 => [300, 'N-302', 550], 4 => [180, 'N-304', 480], 6 => [30, 'N-306', 420], 8 => [15, 'N-308', 380], 10 => [24, 'N-310', 700]]);
        $buy(20, $seller, [9 => [200, 'N-309', 650], 11 => [150, 'N-311', 520], 3 => [140, 'N-303', 610]]);
        PurchaseBook::payment($b, ['party_id' => $company, 'voucher_date' => $day(10), 'payments' => [['account_id' => (string) Suppliers::accountId($b, '1010'), 'amount' => '1500']]], $by);

        // Two weeks at the counter: strips, pieces and bottles; some on credit.
        $strip = Medicines::unitId('strip');
        $cash = (string) SalesBook::cashAccountId($b);
        $store = (string) Stores::ensureDefault($b)->getKey();
        $customer = (string) Party::query()->withoutGlobalScope('business')->forceCreate(['business_id' => $b->getKey(), 'name' => 'নমুনা ক্রেতা', 'status' => Party::ACTIVE])->getKey();

        for ($back = 14; $back >= 0; $back--) {
            $a = $back % 9;
            $c = ($back + 4) % 12;
            $rows = [[$a, $meds[$a]->strip_pieces !== null, 1 + $back % 2], [$c, false, $meds[$c]->strip_pieces !== null ? 4 : 1]];
            $items = $sum = [];

            foreach ($rows as [$i, $byStrip, $n]) {
                $rate = Num::parse(self::MEDICINES[$i][6], 2) * ($byStrip ? (int) $meds[$i]->strip_pieces : 1);
                $items[] = ['item_id' => (string) $meds[$i]->item_id, 'unit_id' => $byStrip ? $strip : (string) $meds[$i]->item->base_unit_id, 'qty' => (string) $n, 'rate' => Num::taka($rate), 'stock_location_id' => $store];
                $sum[] = $rate * $n;
            }

            $due = $back % 6 === 5;
            SalesService::createSale($b, ['voucher_date' => $day($back), 'party_id' => $due ? $customer : null, 'notes' => null, 'items' => $items, 'payments' => $due ? [] : [['account_id' => $cash, 'amount' => Num::taka(array_sum($sum))]]], $by);
        }

        // Out of date: the syrup was exchanged, of the tablets some wait for an answer and some still lie in the shop.
        $lot = fn (string $no) => (string) Lot::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('lot_no', $no)->value('id');
        $give = fn (string $no, string $qty, int $back) => Returns::give($b, ['form_key' => (string) Str::uuid(), 'party_id' => $company, 'given_on' => $day($back), 'given_to' => 'নমুনা প্রতিনিধি', 'note' => 'নমুনা',
            'rows' => [['lot_id' => $lot($no), 'store_id' => $store, 'qty' => $qty, 'unit_id' => (string) $meds[0]->item->base_unit_id, 'why' => 'over']]], $by);
        $syrup = $give('N-106', '6', 9);
        Returns::answer($b, $syrup, ['form_key' => (string) Str::uuid(), 'answered_on' => $day(2), 'rows' => [(string) $syrup->lines()->first()->id => ['how' => 'goods', 'came_qty' => '6', 'came_unit_id' => (string) $meds[6]->item->base_unit_id, 'came_lot' => 'N-206', 'came_expires_on' => $on(540)]]], $by);
        $give('N-101', '40', 5);
    }
}
