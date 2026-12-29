<?php

namespace App\Modules\BookGoods\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\Unit;
use App\Models\User;
use App\Modules\BookGoods\Models\BookGood;
use App\Modules\BookGoods\Support\BookShelf;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Sales\Support\SalesService;
use App\Modules\SmallGoods\Support\SmallKeys;
use App\Modules\Stock\Support\Stores;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Local demo for M66: "নমুনা লাইব্রেরি ও স্টেশনারি" of রহিম উদ্দিন: five books
 * (one an old edition), five small goods, two purchases, sales, quick keys;
 * then the orders of schools when their demo is there. Every title, author,
 * publisher and price is invented and marked নমুনা; the books have no ISBN,
 * since every right one may be somebody's. Safe to run again. Added by hand
 * (batch 39).
 */
class BookShopDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা লাইব্রেরি ও স্টেশনারি';

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'books', 'district' => 'gazipur', 'upazila' => 'শ্রীপুর', 'address' => 'মাওনা বাজার']);
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M66'], ['enabled' => true]);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            $by = (string) $owner->getKey();
            // Its goods may be there from an earlier run whose tables were rolled back: then they are left as they are.
            $made = BookGood::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists() || Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('name', 'like', '%(নমুনা)%')->exists();
            $made || DB::transaction(fn () => self::fill($business, $by));

            $schools = 'App\\Modules\\SchoolOrders\\Database\\Seeders\\SchoolOrderDemo';
            class_exists($schools) && $schools::fill($business, $by);
            \App\Modules\BookSeasons\Database\Seeders\BookSeasonDemo::fill($business, $by); // batch 40 (M66.04)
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
        BusinessBooks::setUp($shop);
        $today = CarbonImmutable::now('Asia/Dhaka');
        $day = fn (int $ago) => $today->subDays($ago)->toDateString();
        $units = Unit::query()->pluck('id', 'key')->map(strval(...));
        $store = (string) Stores::ensureDefault($shop)->id;
        $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $shop->getKey())->where('code', '1010')->value('id');
        $item = fn (string $name, string $buy, string $sell, ?string $pack = null, ?string $n = null) => ['item_type' => 'goods', 'name' => $name.' (নমুনা)', 'category_id' => BookShelf::categoryId(), 'base_unit_id' => $units['piece'], 'pack_unit_id' => $pack ? $units[$pack] : null, 'pack_factor' => $n, 'buy_price' => $buy, 'sell_price' => $sell, 'track_stock' => true, 'low_stock_qty' => '5'];
        $book = fn (string $name, string $buy, string $sell, int $printed, array $more) => BookShelf::create($shop, $item($name, $buy, $sell), $more + ['kind' => 'book', 'publisher' => 'নমুনা প্রকাশনী', 'printed_paisa' => $printed * 100], $by);
        $small = fn (string $name, string $kind, string $buy, string $sell, ?string $pack = null, ?string $n = null) => BookShelf::create($shop, $item($name, $buy, $sell, $pack, $n), ['kind' => $kind, 'publisher' => 'নমুনা কাগজ ও কলম'], $by);
        $year = $today->year;

        $maths = $book('সহজ গণিত ৬ষ্ঠ '.($year - 1), '150', '180', 200, ['author' => 'নমুনা লেখক ক', 'class_key' => 'c6', 'subject' => 'গণিত', 'year' => $year - 1, 'edition' => '১ম সংস্করণ']);
        $english = $book('English for Class Six', '140', '170', 190, ['author' => 'নমুনা লেখক খ', 'class_key' => 'c6', 'subject' => 'ইংরেজি', 'year' => $year]);
        $science = $book('বিজ্ঞানের প্রথম পাঠ', '160', '195', 220, ['kind' => 'guide', 'author' => 'নমুনা লেখক ক', 'publisher' => 'নমুনা বইঘর', 'class_key' => 'c7', 'subject' => 'বিজ্ঞান', 'year' => $year]);
        $story = $book('পুকুরপাড়ের গল্প', '90', '125', 150, ['kind' => 'story', 'author' => 'নমুনা লেখক গ', 'publisher' => 'নমুনা বইঘর']);
        $copy = $small('রুল খাতা ১২০ পাতা', 'exercise_book', '32', '40', 'dozen', '12');
        $pen = $small('নীল কলম', 'pen_pencil', '4', '5', 'box', '50');
        $pencil = $small('কাঠপেন্সিল', 'pen_pencil', '7', '10', 'box', '12');
        $colour = $small('রং পেন্সিল ১২ রঙের', 'art', '75', '100');
        $ruler = $small('স্কেল ৬ ইঞ্চি', 'school_thing', '8', '15');

        $buy = fn (string $from, int $ago, array $lines, string $pay) => PurchaseBook::purchase($shop, ['voucher_date' => $day($ago), 'party_id' => (string) Suppliers::quickAdd($shop, $from)->getKey(), 'pay_mode' => $pay, 'payments' => $pay === 'full' ? [['account_id' => $cash]] : [], 'notes' => 'নমুনা',
            'lines' => array_map(fn (array $l) => ['item_id' => (string) $l[0]->item_id, 'qty' => $l[1], 'unit_id' => $units[$l[2]], 'rate' => $l[3]], $lines)], $by);
        $buy('নমুনা প্রকাশনী', 40, [[$maths, '30', 'piece', '150'], [$english, '60', 'piece', '140'], [$science, '25', 'piece', '160'], [$story, '10', 'piece', '90']], 'none');
        $buy('নমুনা কাগজ ও কলম', 35, [[$copy, '20', 'dozen', '384'], [$pen, '10', 'box', '200'], [$pencil, '12', 'box', '84'], [$colour, '8', 'piece', '75'], [$ruler, '40', 'piece', '8']], 'none');

        // The next edition of the first book, with stock of its own.
        $new = BookShelf::edition($shop, $maths, $item('সহজ গণিত ৬ষ্ঠ '.$year, '165', '198'), ['kind' => 'book', 'author' => 'নমুনা লেখক ক', 'publisher' => 'নমুনা প্রকাশনী', 'class_key' => 'c6', 'subject' => 'গণিত', 'year' => $year, 'edition' => '২য় সংস্করণ', 'printed_paisa' => 22000], $by);
        $buy('নমুনা প্রকাশনী', 15, [[$new, '50', 'piece', '165']], 'none');

        $sell = fn (int $ago, array $lines) => SalesService::createSale($shop, ['voucher_date' => $day($ago), 'party_id' => null, 'notes' => 'নমুনা', 'items' => array_map(fn (array $l) => ['item_id' => (string) $l[0]->item_id, 'qty' => $l[1], 'unit_id' => $units['piece'], 'stock_location_id' => $store, 'rate' => $l[2]], $lines),
            'payments' => [['account_id' => $cash, 'amount' => (string) array_sum(array_map(fn (array $l) => (int) $l[1] * (int) $l[2], $lines))]]], $by);
        $sell(12, [[$new, '2', '198'], [$english, '2', '170'], [$copy, '6', '40'], [$pen, '10', '5']]);
        $sell(4, [[$science, '1', '195'], [$pencil, '4', '10'], [$ruler, '2', '15']]);
        $sell(1, [[$story, '1', '125'], [$pen, '20', '5'], [$copy, '12', '40']]);

        foreach ([[$pen, 'কলম', 'blue'], [$pencil, 'পেন্সিল', 'amber'], [$copy, 'খাতা', 'green'], [$ruler, 'স্কেল', 'gray']] as [$good, $label, $colourKey]) {
            SmallKeys::save($shop, null, $good->item->fresh(['baseUnit', 'packUnit']), ['unit_id' => $units['piece'], 'label' => $label, 'colour' => $colourKey], $by);
        }
    }
}
