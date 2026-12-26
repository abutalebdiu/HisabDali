<?php

namespace App\Modules\FeedGoods\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Document;
use App\Models\Membership;
use App\Models\Unit;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\CompanyDues\Models\CompanyTarget;
use App\Modules\CompanyDues\Models\CompanyTerm;
use App\Modules\CompanyDues\Support\Companies;
use App\Modules\CompanyDues\Support\Targets;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\FeedGoods\Models\FeedGood;
use App\Modules\FeedGoods\Support\Goods;
use App\Modules\Items\Models\Item;
use App\Modules\Lots\Models\Lot;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo for M60: "নমুনা ফিড ও ভেট দোকান" of রহিম উদ্দিন with six goods
 * of two companies by lot, three purchases, one payment and a target; then
 * two farmers on credit (FarmerCreditsDemo). Every name and number is
 * invented and marked নমুনা; since batch 37 also a lot that is out of date
 * and a licence; no dose and no advice. Safe to run again, also
 * when only the tables of batch 36 were made anew: what the shop still has
 * (companies, items, purchases) is taken as it is and not written twice.
 * Added by hand (batch 36).
 */
class FeedShopDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা ফিড ও ভেট দোকান';

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'feed', 'district' => 'gazipur', 'upazila' => 'শ্রীপুর', 'address' => 'মাওনা বাজার']);
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M60'], ['enabled' => true]);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            $by = (string) $owner->getKey();
            $has = fn (string $model) => $model::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists();
            ($has(FeedGood::class) && $has(CompanyTerm::class)) || DB::transaction(fn () => self::fill($business, $by));
            $more = 'App\\Modules\\FarmerCredits\\Database\\Seeders\\FarmerCreditsDemo';
            class_exists($more) && $more::fill($business, $by);
            DB::transaction(fn () => self::dated($business, $by)); // batch 37
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    /** The demo shop, or null before this seeder ran. */
    public static function business(): ?Business
    {
        return Business::query()->where('name', self::BUSINESS)->where('status', 'active')->whereIn('owner_id', User::query()->where('mobile', '+8801711000001')->select('id'))->first();
    }

    private static function fill(Business $shop, string $by): void
    {
        $day = fn (int $ago) => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();
        $unit = Unit::query()->whereIn('key', ['kg', 'piece', 'bag'])->pluck('id', 'key');
        $feed = self::company($shop, ['party_name' => 'সোনালী ফিড কোম্পানি (নমুনা)', 'pays_in_days' => 30, 'credit_limit_paisa' => 50000000, 'officer' => 'নমুনা অফিসার', 'agreed' => 'মাস শেষে কমিশন (নমুনা)'], $by);
        $vet = self::company($shop, ['party_name' => 'সবুজ ভেট কোম্পানি (নমুনা)', 'pays_in_days' => 15, 'agreed' => 'মেয়াদ শেষের তিন মাস আগে ফেরত নেয় (নমুনা)'], $by);
        // name, kind, company, animals, cool, words of the packet, unit, bag, buy, sell (taka of the base unit)
        $goods = [
            'layer' => ['লেয়ার ফিড (নমুনা)', 'feed', $feed, ['poultry'], false, null, 'kg', '50', '58', '62'],
            'broiler' => ['ব্রয়লার গ্রোয়ার ফিড (নমুনা)', 'feed', $feed, ['poultry'], false, null, 'kg', '50', '64', '68'],
            'dairy' => ['দুধের গরুর ফিড (নমুনা)', 'feed', $feed, ['dairy'], false, null, 'kg', '25', '48', '52'],
            'worm' => ['কৃমির ওষুধ (নমুনা)', 'medicine', $vet, ['dairy', 'cattle', 'goat'], false, 'প্যাকেটের লেখা: মাংস ১৪ দিন, দুধ ৩ দিন (নমুনা)', 'piece', null, '35', '45'],
            'vaccine' => ['মুরগির টিকা (নমুনা)', 'vaccine', $vet, ['poultry'], true, null, 'piece', null, '180', '220'],
            'vitamin' => ['ভিটামিন ও মিনারেল (নমুনা)', 'supplement', $vet, ['poultry', 'dairy', 'cattle'], false, null, 'piece', null, '120', '150'],
        ];
        $items = [];

        foreach ($goods as $key => [$name, $kind, $company, $animals, $cool, $after, $base, $bag, $buy, $sell]) {
            $facts = ['kind' => $kind, 'animals' => $animals, 'company_party_id' => (string) $company->party_id, 'keep_cool' => $cool, 'after_days' => $after, 'note' => 'নমুনা তথ্য'];
            $items[$key] = self::has($shop, $name, $facts, $by) ?? (string) Goods::create($shop, ['item_type' => 'goods', 'name' => $name, 'category_id' => Goods::categoryId($kind), 'base_unit_id' => $unit[$base], 'pack_unit_id' => $bag === null ? null : $unit['bag'], 'pack_factor' => $bag, 'buy_price' => $buy, 'sell_price' => $sell, 'track_stock' => true, 'low_stock_qty' => $base === 'kg' ? '200' : '10'],
                $facts, $key === 'vitamin' ? ['qty' => '8', 'unit_id' => $unit['piece'], 'rate' => '120', 'date' => $day(60), 'lot_no' => 'VM-01', 'expires_on' => $day(-20)] : null, $by)->item_id;
        }

        if (! Voucher::query()->withoutGlobalScope('business')->where('business_id', $shop->getKey())->where('voucher_type', 'purchase')->exists()) {
            self::buy($shop, $feed, $vet, $items, $unit->all(), $by);
        }
        if (! CompanyTarget::query()->withoutGlobalScope('business')->where('business_id', $shop->getKey())->exists()) {
            [$from, $to] = Targets::spans()['quarter'];
            Targets::add($shop, $feed, ['form_key' => (string) Str::uuid(), 'from_on' => $from, 'to_on' => $to, 'measure' => 'bags', 'target' => '200', 'reward' => 'বছর শেষে কমিশন (নমুনা)', 'reward_percent' => '2'], $by);
        }
    }

    /** Batch 37 (M60.04, M60.05): one lot that is out of date (the vitamin soon will be), and the drug licence of the shop. */
    private static function dated(Business $shop, string $by): void
    {
        $day = fn (int $ago) => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();
        $worm = Item::query()->withoutGlobalScope('business')->where('business_id', $shop->getKey())->where('status', Item::ACTIVE)->where('name', 'কৃমির ওষুধ (নমুনা)')->first();
        $vet = Companies::all($shop)->first(fn (CompanyTerm $c) => $c->party->name === 'সবুজ ভেট কোম্পানি (নমুনা)');

        if ($worm !== null && $vet !== null && ! Lot::query()->withoutGlobalScope('business')->where('business_id', $shop->getKey())->where('lot_no', 'WM-08')->exists()) {
            PurchaseBook::purchase($shop, ['voucher_date' => $day(12), 'party_id' => (string) $vet->party_id, 'pay_mode' => 'none', 'notes' => 'নমুনা', 'lines' => [['item_id' => (string) $worm->id, 'unit_id' => (string) $worm->base_unit_id, 'qty' => '6', 'rate' => '35', 'batch_no' => 'WM-08', 'expiry_date' => $day(3)]]], $by);
        }
        if (! Document::query()->withoutGlobalScope('business')->where('business_id', $shop->getKey())->where('kind', 'drug_license')->exists()) {
            $path = tempnam(sys_get_temp_dir(), 'hd');
            $image = imagecreatetruecolor(600, 400);
            imagefill($image, 0, 0, imagecolorallocate($image, 236, 253, 245));
            imagestring($image, 5, 40, 180, 'SAMPLE', imagecolorallocate($image, 30, 60, 50));
            imagejpeg($image, $path, 80);
            DocumentStore::store(new UploadedFile($path, 'sample.jpg', 'image/jpeg', null, true), $shop, ['kind' => 'drug_license', 'number' => 'নমুনা-DL-০১', 'expires_on' => $day(-75), 'notes' => 'নমুনা'], $shop);
            @unlink($path);
        }
    }

    /** A company of the demo: the one that is on the list, else added (its person is found by the name). @param array<string, mixed> $data */
    private static function company(Business $shop, array $data, string $by): CompanyTerm
    {
        return Companies::all($shop)->first(fn (CompanyTerm $c) => $c->party->name === $data['party_name']) ?? Companies::add($shop, $data, $by);
    }

    /** The item when the shop has it from an earlier run, put on the list again if it is not there. @param array<string, mixed> $facts */
    private static function has(Business $shop, string $name, array $facts, string $by): ?string
    {
        $id = Item::query()->withoutGlobalScope('business')->where('business_id', $shop->getKey())->where('status', Item::ACTIVE)->where('name', $name)->value('id');

        if ($id !== null && ! FeedGood::query()->withoutGlobalScope('business')->where('item_id', $id)->exists()) {
            Goods::adopt($shop, (string) $id, $facts, $by);
        }

        return $id === null ? null : (string) $id;
    }

    /** Three purchases on credit and a payment. @param array<string, string> $items @param array<string, string> $unit */
    private static function buy(Business $shop, CompanyTerm $feed, CompanyTerm $vet, array $items, array $unit, string $by): void
    {
        $day = fn (int $ago) => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();
        $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $shop->getKey())->where('code', '1010')->value('id');
        // Money to pay with, so that the demo cash is not below zero.
        Vouchers::create($shop, 'opening_balance', ['voucher_date' => $day(60), 'notes' => 'নমুনা: শুরুর টাকা'], [['line_kind' => 'account', 'side' => 'debit', 'account_id' => $cash, 'amount_paisa' => 15000000]], $by);
        // goods, unit, amount, taka of that unit, lot, days until the day on the packet
        $buy = fn (object $company, int $ago, array $lines) => PurchaseBook::purchase($shop, ['voucher_date' => $day($ago), 'party_id' => (string) $company->party_id, 'pay_mode' => 'none', 'notes' => 'নমুনা',
            'lines' => array_map(fn (array $l) => ['item_id' => $items[$l[0]], 'unit_id' => $unit[$l[1]], 'qty' => $l[2], 'rate' => $l[3], 'batch_no' => $l[4], 'expiry_date' => $day(-$l[5])], $lines)], $by);
        $buy($feed, 38, [['layer', 'bag', '40', '2900', 'LF-101', 50], ['broiler', 'bag', '20', '3200', 'BG-201', 45]]);
        $buy($vet, 12, [['worm', 'piece', '60', '35', 'WM-11', 400], ['vaccine', 'piece', '15', '180', 'VC-07', 40]]);
        $buy($feed, 6, [['layer', 'bag', '30', '2900', 'LF-118', 80], ['dairy', 'bag', '24', '1200', 'DF-031', 70]]);
        PurchaseBook::payment($shop, ['party_id' => (string) $feed->party_id, 'voucher_date' => $day(8), 'payments' => [['account_id' => $cash, 'amount' => '100000']], 'notes' => 'নমুনা'], $by);
    }
}
