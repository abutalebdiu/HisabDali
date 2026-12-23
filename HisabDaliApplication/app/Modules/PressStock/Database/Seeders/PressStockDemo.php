<?php

namespace App\Modules\PressStock\Database\Seeders;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressJobs\Support\Jobs;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\PressRates\Support\Rates;
use App\Modules\PressStock\Models\PressUse;
use App\Modules\PressStock\Support\PaperUse;
use App\Modules\PressStock\Support\PressGoods;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** Local demo for M46.04, called by PressDemoSeeder: paper and ink of "রঙিন প্রেস" and what one job used. Quantities and prices are invented. Safe to run again. Added by hand (batch 29). */
final class PressStockDemo
{
    public static function fill(Business $business): void
    {
        $papers = Rates::of($business, 'papers');
        $of = fn (string $name) => $papers->firstWhere('name', $name);

        if (Unit::query()->whereIn('key', ['sheet', 'ream', 'kg'])->count() < 3 || ProductCategory::query()->doesntExist() || $of('নমুনা: অফসেট') === null || $of('নমুনা: আর্ট কার্ড') === null || PressUse::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $by = (string) $business->owner_id;
        $day = fn (int $ago) => CarbonImmutable::parse(PressSettings::today())->subDays($ago)->toDateString();
        $store = (string) Stores::ensureDefault($business)->getKey();
        $offset = PressGoods::ofPaper($business, $of('নমুনা: অফসেট'), 500, 2);
        $card = PressGoods::ofPaper($business, $of('নমুনা: আর্ট কার্ড'), 100, 1);
        $ink = PressGoods::add($business, ['kind' => 'ink', 'name' => 'নমুনা: কালো কালি', 'unit' => 'kg', 'low' => '1']);

        if (StockEntry::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->doesntExist()) {
            $line = fn (Item $item, string $qty, string $rate) => ['item_id' => (string) $item->getKey(), 'store_id' => $store, 'qty' => $qty, 'unit_id' => (string) $item->base_unit_id, 'rate' => $rate];
            OpeningStock::create($business, [$line($offset, '1620', '4'), $line($card, '150', '20'), $line($ink, '6', '600')], $day(20), userId: $by);
        }

        $job = Jobs::query($business)->where('state', PressJob::ACTIVE)->orderBy('serial')->first();
        // Used before and the tables made anew (a migration taken back): the goods are gone from the stock already.
        $used = Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('voucher_type', 'press_use')->exists();
        $job && ! $used && PaperUse::write($job, ['form_key' => (string) Str::uuid(), 'day' => $day(0), 'note' => 'নমুনা তথ্য', 'rows' => [
            ['item_id' => (string) $card->getKey(), 'qty' => '95', 'spoilt' => '4', 'spoilt_words' => 'রং মেলেনি'], ['item_id' => (string) $ink->getKey(), 'qty' => '0.2'],
        ]], $by);
    }
}
