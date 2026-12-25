<?php

namespace App\Modules\MyDays\Support;

use App\Models\Business;
use App\Modules\MyDays\Models\MyDay;
use App\Modules\Notifications\Support\Notify;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M56.04 The notice of a special day, in the app only: on the day in the
 * morning and as many days before as the person picked, each once. It says
 * that a day comes, never whose or which; several days at the same step are
 * one notice. A morning the job did not run is caught up the next one, while
 * the day is still to come. Added by hand (batch 34).
 */
final class DayNews
{
    /** @return int notices written */
    public static function run(?string $today = null): int
    {
        $from = CarbonImmutable::parse($today ?? Days::today());
        $ahead = max(0, ...array_map('intval', (array) Days::get('remind')));
        $told = 0;

        MyDay::query()->withoutGlobalScope('business')->where('remind', '!=', '')
            ->whereIn('business_id', Business::query()->where('status', 'active')->select('id'))
            ->where(function ($q) use ($from, $ahead) {
                for ($i = 0; $i <= $ahead; $i++) {
                    $on = $from->addDays($i);
                    $q->orWhere(fn ($w) => $w->where('month', $on->month)->when($on->month === 2 && $on->day === 28 && ! $on->isLeapYear(),
                        fn ($x) => $x->whereIn('day', [28, 29]), fn ($x) => $x->where('day', $on->day)));
                }
            })
            ->orderBy('business_id')->get()->groupBy('business_id')
            ->each(function (Collection $rows, string $id) use ($from, &$told) {
                try {
                    $told += self::tell($id, $rows, $from);
                } catch (Throwable $e) {
                    // The others go on; tomorrow this one is tried again.
                    report($e);
                }
            });

        return $told;
    }

    /** @param Collection<int, MyDay> $rows */
    private static function tell(string $businessId, Collection $rows, CarbonImmutable $from): int
    {
        $business = Business::query()->findOrFail($businessId);

        return DB::transaction(function () use ($business, $rows, $from) {
            $steps = [];

            foreach ($rows as $row) {
                $on = Days::next($row->month, $row->day, $from);
                $left = (int) $from->diffInDays($on);
                $reached = array_filter($row->reminds(), fn (int $d) => $d >= $left);

                if ($reached === []) {
                    continue;
                }
                $step = min($reached);
                // Two runs at once: only one of them changes the row.
                $mine = DB::table('my_days')->where('id', $row->getKey())
                    ->where(fn ($q) => $q->whereNull('told_for')->orWhere('told_for', '!=', $on->toDateString())->orWhere('told_step', '>', $step))
                    ->update(['told_for' => $on->toDateString(), 'told_step' => $step]);

                $mine === 0 || $steps[$left === 0 ? 'today' : ($left === 1 ? 'tomorrow' : 'soon')] = true;
            }

            $told = 0;

            foreach (array_keys($steps) as $when) {
                $text = fn (string $key) => ['bn' => (string) __('my_days.notice.'.$key, [], 'bn'), 'en' => (string) __('my_days.notice.'.$key, [], 'en')];
                $told += Notify::send($business, null, 'my.day', ['title' => $text('title'), 'body' => $text($when), '_dedupe' => $business->getKey().':day:'.$from->toDateString().':'.$when,
                    '_push_dedupe' => $business->getKey().':day:'.$from->toDateString()], route('panel.my_days.index', absolute: false));
            }

            return $told;
        });
    }
}
