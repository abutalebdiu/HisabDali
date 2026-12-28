<?php

namespace App\Modules\PriceChanges\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Modules\PriceChanges\Models\PriceChange;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M64.04 Planned prices come true by themselves in the first hour of their
 * day; in the morning one line in the app says of how many goods, no names
 * and no sums. Safe to run again: a change is put on once, a day is told
 * once. Added by hand (batch 39).
 */
final class ChangeNews
{
    /** @return array{done: int, told: int} */
    public static function run(): array
    {
        $now = CarbonImmutable::now('Asia/Dhaka');
        $done = 0;

        // The older day first, so that a price of today comes after the one of yesterday.
        $due = PriceChange::query()->withoutGlobalScope('business')->where('state', PriceChange::PLANNED)->where('holds_from', '<=', $now->toDateString())->orderBy('holds_from')->orderBy('created_at')->get();
        $shops = Business::query()->whereIn('id', $due->pluck('business_id')->unique())->whereNotIn('status', ['suspended', 'closed'])->get()->keyBy(fn (Business $b) => (string) $b->getKey());

        foreach ($due as $row) {
            // One that fails does not hold up the others.
            try {
                $b = $shops->get((string) $row->business_id);
                $done += $b !== null && ModuleSwitch::on($b, 'M64') && PriceChanges::comeTrue($b, $row) ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return ['done' => $done, 'told' => self::tellAll($now)];
    }

    private static function tellAll(CarbonImmutable $now): int
    {
        [$from, $before] = (array) ChangeSettings::get('news_hours');

        if ($now->hour < $from || $now->hour >= $before) {
            return 0;
        }

        $told = 0;
        $rows = DB::table('price_changes as c')->join('price_change_lines as l', 'l.price_change_id', '=', 'c.id')->where('c.state', PriceChange::APPLIED)->where('c.by_itself', true)->where('c.applied_at', '>=', $now->startOfDay()->utc())->groupBy('c.business_id')->selectRaw('c.business_id, count(distinct l.item_id) as n')->get();

        foreach ($rows as $row) {
            try {
                $b = Business::query()->whereNotIn('status', ['suspended', 'closed'])->find($row->business_id);
                $told += $b !== null && self::tell($b, (int) $row->n, $now->toDateString()) ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }

    private static function tell(Business $b, int $n, string $day): bool
    {
        $texts = [];
        $locale = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $in) {
                app()->setLocale($in);
                $texts['title'][$in] = (string) __('price_changes.news.title');
                $texts['body'][$in] = (string) trans_choice('price_changes.news.body', $n, ['n' => Display::number($n)]);
            }
        } finally {
            app()->setLocale($locale);
        }

        return Notify::send($b, null, 'price_change.applied', $texts + ['_dedupe' => $b->getKey().':'.$day], route('panel.price_changes.index', absolute: false)) > 0;
    }
}
