<?php

namespace App\Modules\DairyMilk\Support;

use App\Models\Business;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\DairyCows\Support\DairySettings;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Notifications\Support\Notify;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M58.02 In the evening, in the app only and once a day: the milk of the
 * morning or of the evening is not written yet. Only for a farm that has cows
 * in milk, wrote milk in the last two weeks and did not switch the notice
 * off. Added by hand (batch 35).
 */
final class MilkNews
{
    private const USED_DAYS = 14;

    /** @return int businesses told */
    public static function run(): int
    {
        $told = 0;
        Cows::flush();

        Business::query()->whereNotIn('status', ['suspended', 'closed'])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M58')->where('enabled', true))
            ->orderBy('id')->chunkById(100, function ($businesses) use (&$told) {
                foreach ($businesses as $b) {
                    try {
                        $told += DairySettings::of($b)['notice'] === 1 && self::tell($b) ? 1 : 0;
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        return $told;
    }

    public static function tell(Business $b): bool
    {
        $day = LivestockSettings::today();
        $missing = self::missing($b, $day);

        if ($missing === []) {
            return false;
        }

        $texts = [];

        foreach (['bn', 'en'] as $locale) {
            $texts['title'][$locale] = (string) __('dairy_milk.notice.title', [], $locale);
            $texts['body'][$locale] = (string) __('dairy_milk.notice.'.(count($missing) > 1 ? 'both' : $missing[0]), [], $locale);
        }

        return Notify::send($b, null, 'dairy.milk', $texts + ['_dedupe' => $b->getKey().':'.$day], route('panel.dairy_milk.index', ['day' => $day, 'time' => $missing[0]], absolute: false)) > 0;
    }

    /** Times of the day for which no cow has a figure. @return list<string> */
    public static function missing(Business $b, string $day): array
    {
        $ids = Cows::milking($b)->map(fn (LivestockUnit $u) => (string) $u->getKey())->all();
        $since = CarbonImmutable::parse($day)->subDays(self::USED_DAYS)->toDateString();

        if ($ids === [] || ! DB::table('livestock_records')->where('business_id', $b->getKey())->where('kind', 'milk')->whereNull('cancelled_at')->where('done_on', '>=', $since)->exists()) {
            return [];
        }

        $now = array_column(MilkFigures::days($b, null, $day, $day), $day);

        return array_values(array_filter(MilkFigures::TIMES, fn (string $t) => array_filter($now, fn (array $v) => $v[$t] !== null) === []));
    }
}
