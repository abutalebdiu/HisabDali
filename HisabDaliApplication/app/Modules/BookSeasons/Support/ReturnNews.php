<?php

namespace App\Modules\BookSeasons\Support;

use App\Models\Business;
use App\Modules\BookSeasons\Models\PublisherTerm;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M66.04 One line in the app some days before the last day on which a
 * publisher takes books of a purchase back, when some of them are still here.
 * How many publishers, no names and no sums. A day is told once. Added by
 * hand (batch 40).
 */
final class ReturnNews
{
    /** @return int businesses told */
    public static function run(): int
    {
        [$from, $before] = (array) SeasonSettings::get('news_hours');
        $now = CarbonImmutable::now('Asia/Dhaka');

        if ($now->hour < $from || $now->hour >= $before) {
            return 0;
        }

        $told = 0;
        $businesses = Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereIn('id', DB::table('publisher_terms')->whereNotNull('return_days')->select('business_id'))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M66')->where('enabled', true))->get();

        foreach ($businesses as $business) {
            // One business that fails does not hold up the others.
            try {
                $n = self::ending($business, $now->addDays((int) SeasonSettings::get('notice_days')));
                $told += $n > 0 && self::tell($business, $n, $now->toDateString()) ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }

    /** Publishers with a purchase whose last day is that day and of which something can still go back. */
    private static function ending(Business $b, CarbonImmutable $last): int
    {
        return Terms::all($b)->filter(function (PublisherTerm $t) use ($b, $last) {
            $bought = $t->return_days === null ? null : $last->subDays($t->return_days)->toDateString();

            // Only then the goods of the publisher are looked at one by one.
            if ($bought === null || ($party = $t->party) === null || ! DB::table('vouchers')->where('business_id', $b->getKey())->where('voucher_type', 'purchase')->where('status', 'posted')->where('party_id', $t->party_id)->where('voucher_date', $bought)->exists()) {
                return false;
            }

            return collect(ReturnOffer::of($b, $party)->goods)->contains(fn (array $g) => collect($g['parts'])->contains(fn (array $p) => $p['day'] === $bought));
        })->count();
    }

    private static function tell(Business $business, int $n, string $day): bool
    {
        $texts = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = (string) __('publisher_returns.news.title');
                $texts['body'][$locale] = (string) __('publisher_returns.news.body', ['n' => Display::number($n), 'days' => Display::number(SeasonSettings::get('notice_days'))]);
            }
        } finally {
            app()->setLocale($now);
        }

        return Notify::send($business, null, 'publisher_return.soon', $texts + ['_dedupe' => $business->getKey().':'.$day], route('panel.publisher_returns.create', absolute: false)) > 0;
    }
}
