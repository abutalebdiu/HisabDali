<?php

namespace App\Modules\MilkRounds\Support;

use App\Models\Business;
use App\Modules\DairyCows\Support\DairySettings;
use App\Modules\DairyMilk\Support\MilkFigures;
use App\Modules\MilkCustomers\Models\MilkCustomer;
use App\Modules\MilkCustomers\Support\Customers;
use App\Modules\MilkCustomers\Support\MilkSettings;
use App\Modules\Notifications\Support\Notify;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M58.05 In the evening, in the app only and once a day: a round of today or
 * yesterday that has customers is not written. Only for a farm that wrote a
 * round in the last two weeks and did not switch the notice off; it names no
 * customer and no sum. Added by hand (batch 51).
 */
final class RoundNews
{
    public const TYPE = 'dairy.round';

    private const USED_DAYS = 14;

    /** @return int businesses told */
    public static function run(): int
    {
        $told = 0;

        Business::query()->whereNotIn('status', ['suspended', 'closed'])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M58')->where('enabled', true))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('milk_deliveries')->whereColumn('milk_deliveries.business_id', 'businesses.id')->where('day', '>=', CarbonImmutable::parse(MilkSettings::today())->subDays(self::USED_DAYS)->toDateString()))
            ->orderBy('id')->chunkById(100, function ($businesses) use (&$told) {
                foreach ($businesses as $b) {
                    try {
                        $told += DairySettings::of($b)['round_notice'] === 1 && self::tell($b) ? 1 : 0;
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        return $told;
    }

    public static function tell(Business $b): bool
    {
        $missing = self::missing($b);

        if ($missing === []) {
            return false;
        }

        $texts = [];

        foreach (['bn', 'en'] as $locale) {
            $which = array_map(fn (array $m) => (string) __('milk_rounds.notice.'.($m['day'] === MilkSettings::today() ? 'today' : 'yesterday').'.'.$m['time'], [], $locale), $missing);
            $texts['title'][$locale] = (string) __('milk_rounds.notice.title', [], $locale);
            $texts['body'][$locale] = (string) __('milk_rounds.notice.body', ['rounds' => implode(', ', $which)], $locale);
        }

        return Notify::send($b, null, self::TYPE, $texts + ['_dedupe' => $b->getKey().':'.MilkSettings::today()], route('panel.milk_rounds.index', $missing[0], absolute: false)) > 0;
    }

    /** Rounds of yesterday and today with somebody who takes milk then, and nothing written. @return list<array{day: string, time: string}> oldest first */
    public static function missing(Business $b): array
    {
        $today = MilkSettings::today();
        $days = [CarbonImmutable::parse($today)->subDay()->toDateString(), $today];
        $written = DB::table('milk_deliveries')->where('business_id', $b->getKey())->whereIn('day', $days)->distinct()->get(['day', 'time'])->map(fn (object $r) => substr((string) $r->day, 0, 10).' '.$r->time)->flip();
        $customers = Customers::all($b);
        $out = [];

        foreach ($days as $day) {
            $here = $customers->filter(fn (MilkCustomer $c) => $c->runsOn($day) && ! $c->pausedOn($day));

            foreach (MilkFigures::TIMES as $time) {
                ! isset($written[$day.' '.$time]) && $here->contains(fn (MilkCustomer $c) => $c->usual($time) > 0) && $out[] = ['day' => $day, 'time' => $time];
            }
        }

        return $out;
    }
}
