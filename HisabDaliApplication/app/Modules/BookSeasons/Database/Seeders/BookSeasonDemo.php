<?php

namespace App\Modules\BookSeasons\Database\Seeders;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\BookGoods\Models\BookGood;
use App\Modules\BookSeasons\Models\BookSeason;
use App\Modules\BookSeasons\Support\PublisherReturns;
use App\Modules\BookSeasons\Support\ReturnOffer;
use App\Modules\BookSeasons\Support\SeasonPlan;
use App\Modules\BookSeasons\Support\SeasonSettings;
use App\Modules\BookSeasons\Support\Terms;
use App\Support\Display;
use Illuminate\Support\Str;

/** M66.04 An invented season, terms of one supplier and a small return for the sample book shop; called by BookShopDemoSeeder. Does nothing when a season is there. Added by hand (batch 40). */
final class BookSeasonDemo
{
    public static function fill(Business $b, string $userId): void
    {
        if (BookSeason::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->exists()) {
            return;
        }

        [$from, $to] = SeasonSettings::usual();
        $season = SeasonPlan::save($b, null, ['name' => 'নতুন বছর '.Display::digits(substr($to, 0, 4)).' (নমুনা)', 'starts_on' => $from, 'ends_on' => $to, 'note' => 'নমুনা: সংখ্যাগুলো বানানো'], $userId);
        $rows = BookGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('kind', BookGood::BOOKS)->whereNull('newer_item_id')->orderBy('created_at')->limit(4)->pluck('item_id');
        SeasonPlan::write($b, $season, $rows->mapWithKeys(fn ($id, int $i) => [(string) $id => ['qty' => (string) (60 - $i * 10), 'note' => null]])->all());

        // After a rollback the papers of an earlier run are still in the books: no second return.
        if (Voucher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('voucher_type', 'purchase_return')->where('notes', 'নমুনা ফেরত')->exists()) {
            return;
        }

        foreach (Terms::suppliers($b) as $party) {
            $offer = ReturnOffer::of($b, $party);
            $good = collect($offer->goods)->filter(fn (array $g) => $g['in_time'] >= 2000)->keys()->first();

            if ($good !== null) {
                Terms::save($b, $party, ['return_days' => 90, 'most_percent_bp' => 2000, 'words' => 'নমুনা শর্ত: বই ভালো থাকতে হবে'], $userId);
                PublisherReturns::write($b, $party, ['returned_on' => SeasonSettings::today(), 'form_key' => (string) Str::uuid(), 'note' => 'নমুনা ফেরত', 'qty' => [$good => 2000], 'late_ok' => true, 'over_ok' => true, 'rest' => 'keep', 'account_id' => null], $userId);

                break;
            }
        }
    }
}
