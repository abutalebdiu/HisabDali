<?php

namespace App\Modules\BuyerAdvances\Support;

use App\Models\Business;
use App\Modules\BuyerAdvances\Models\BuyerAdvance;
use App\Modules\FatSales\Support\FatSaleSettings;
use App\Modules\Notifications\Support\Notify;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/** M59.04 The day before booked animals are taken: one notice in the app for all, once, with no name and no sum. Added by hand (batch 36). */
final class BookingNews
{
    /** @return int businesses told */
    public static function run(): int
    {
        if ((int) FatSaleSettings::get('notice') !== 1) {
            return 0;
        }

        $told = 0;
        $day = CarbonImmutable::parse(FatSaleSettings::today())->addDay()->toDateString();
        $rows = DB::table('buyer_advances')->where('state', BuyerAdvance::OPEN)->where('take_on', $day)->groupBy('business_id')->selectRaw('business_id, count(*) as n')->pluck('n', 'business_id');

        foreach (Business::query()->whereIn('id', $rows->keys())->whereNotIn('status', ['suspended', 'closed'])->orderBy('id')->get() as $b) {
            try {
                $texts = [];

                foreach (['bn', 'en'] as $locale) {
                    $n = (string) $rows[$b->getKey()];
                    $texts['title'][$locale] = (string) __('buyer_advances.notice.title', [], $locale);
                    $texts['body'][$locale] = (string) __('buyer_advances.notice.body', ['n' => $locale === 'bn' ? strtr($n, array_combine(range(0, 9), mb_str_split('০১২৩৪৫৬৭৮৯'))) : $n], $locale);
                }

                $told += Notify::send($b, null, 'cattle.booking', $texts + ['_dedupe' => $b->getKey().':'.$day], route('panel.buyer_advances.index', absolute: false)) > 0 ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }
}
