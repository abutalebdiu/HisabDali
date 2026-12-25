<?php

namespace App\Modules\FamilyYear\Support;

use App\Models\Business;
use App\Models\JournalEntry;
use App\Modules\Family\Support\Family;
use App\Modules\Family\Support\FamilyRights;
use App\Modules\FamilyYear\Models\FamilyYearPlan;
use App\Modules\Home\Support\Home;
use App\Modules\Notifications\Support\Notify;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Throwable;

/**
 * M53.03 "A heading of the year's budget is nearly used up." Works like the
 * alerts of the monthly budget (Budgets\Support\Alerts) and beside them: a
 * look after an entry was saved for good and the answer has gone, and once a
 * day for what slipped through (a cost marked later for somebody). One notice
 * for a line and a level, in the app only; it names no heading, no person and
 * no sum. Who passes both levels at once hears the second only.
 *
 * Added by hand (batch 33).
 */
final class YearAlerts
{
    /** AppServiceProvider: look at the plan of the year after each entry. */
    public static function watch(): void
    {
        Event::listen('eloquent.created: '.JournalEntry::class, function (JournalEntry $entry) {
            if ($entry->entry_kind === JournalEntry::REVERSAL || ($day = $entry->entry_date) === null) {
                return;
            }

            [$business, $day] = [(string) $entry->business_id, CarbonImmutable::parse($day)->toDateString()];

            if (! Home::is($business)) {
                return; // a shop has no year plan of a family: it is not even asked
            }

            DB::afterCommit(fn () => defer(fn () => self::look($business, $day), 'family-year-look:'.$business.':'.substr($day, 0, 7))->always());
        });
    }

    /** Every family with a plan that runs. @return int notices */
    public static function run(): int
    {
        $told = 0;
        $first = CarbonImmutable::parse(Family::today())->startOfMonth();

        FamilyYearPlan::query()->withoutGlobalScope('business')->where('starts_on', '<=', $first->toDateString())->where('starts_on', '>', $first->subMonths(12)->toDateString())
            ->orderBy('id')->chunkById(200, function ($plans) use (&$told) {
                foreach ($plans as $plan) {
                    $told += self::quietly(fn () => ($business = Business::query()->find($plan->business_id)) === null ? 0 : self::check($business, $plan));
                }
            });

        return $told;
    }

    /** One small question for a business without a plan. */
    public static function look(string $businessId, string $day): int
    {
        return self::quietly(function () use ($businessId, $day) {
            if (! DB::table('family_year_plans')->where('business_id', $businessId)->exists() || ($business = Business::query()->find($businessId)) === null || ($plan = YearPlans::on($business, $day)) === null) {
                return 0;
            }

            return self::check($business, $plan);
        });
    }

    /** @return int notices */
    public static function check(Business $business, FamilyYearPlan $plan): int
    {
        // A year that is over warns nobody any more.
        if (! Family::on($business) || in_array($business->status, ['suspended', 'closed'], true) || $plan->lastDay()->toDateString() < Family::today()) {
            return 0;
        }

        $before = DB::table('family_year_alerts')->where('plan_id', $plan->getKey())->get(['line_id', 'level'])->mapWithKeys(fn ($a) => [$a->line_id.'|'.$a->level => true])->all();
        $told = 0;

        foreach (YearSheet::of($business, $plan, self::everything())['rows'] as $row) {
            if ($row['state'] === 'ok' || isset($before[$row['id'].'|'.$row['state']]) || ($row['state'] === YearSheet::FIRST && isset($before[$row['id'].'|'.YearSheet::SECOND]))) {
                continue;
            }

            $told += self::tell($business, $plan, $row['id'], $row['state']);
        }

        return $told;
    }

    /** After a plan was changed: levels that are not reached any more may be told again; marks of lines that are gone go too. */
    public static function again(Business $business, FamilyYearPlan $plan): void
    {
        if (! DB::table('family_year_alerts')->where('plan_id', $plan->getKey())->exists()) {
            return;
        }

        $states = array_column(YearSheet::of($business, $plan, self::everything())['rows'], 'state', 'id');

        foreach (DB::table('family_year_alerts')->where('plan_id', $plan->getKey())->get(['id', 'line_id', 'level']) as $alert) {
            $state = $states[$alert->line_id] ?? null;

            if ($state === null || $state === 'ok' || ($state === YearSheet::FIRST && $alert->level === YearSheet::SECOND)) {
                DB::table('family_year_alerts')->where('id', $alert->id)->delete();
            }
        }
    }

    // ------------------------------------------------------------- inside

    private static function tell(Business $business, FamilyYearPlan $plan, string $line, string $level): int
    {
        return DB::transaction(function () use ($business, $plan, $line, $level) {
            $id = (string) Str::uuid7();

            // Two people at once: the unique index lets one of them through.
            if (DB::table('family_year_alerts')->insertOrIgnore(['id' => $id, 'business_id' => $business->getKey(), 'plan_id' => $plan->getKey(), 'line_id' => $line, 'level' => $level, 'told_at' => now()]) === 0) {
                return 0;
            }

            $text = fn (string $key) => ['bn' => (string) __('family_year.notice.'.$key, [], 'bn'), 'en' => (string) __('family_year.notice.'.$key, [], 'en')];
            Notify::send($business, null, 'family.year', ['title' => $text('title'), 'body' => $text($level === YearSheet::SECOND ? 'over' : 'near'), '_dedupe' => $id, '_push_dedupe' => $business->getKey().':family-year:'.Family::today()],
                route('panel.family_year.index', ['plan' => $plan->getKey()], absolute: false));

            return 1;
        });
    }

    /** The look of the program itself: no reader, all of the costs. */
    private static function everything(): FamilyRights
    {
        return new FamilyRights(FamilyRights::ALL, false, null);
    }

    /** A budget must never stand in the way of anything. @param callable(): int $look */
    private static function quietly(callable $look): int
    {
        try {
            return DB::transaction($look);
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }
}
