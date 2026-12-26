<?php

namespace App\Modules\SalePlans\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\SalePlans\Models\SalePlan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/** M63.05 Once in the morning: how many instalments of customers are due today, late, or come in the days the shop wants to be reminded before. In the app only, with no name and no sum. Added by hand (batch 38). */
final class PlanNews
{
    /** @return int businesses told */
    public static function run(): int
    {
        $today = PlanSettings::today();
        $told = 0;
        $far = CarbonImmutable::parse($today)->addDays((int) PlanSettings::get('remind_max'))->toDateString();
        $ids = DB::table('sale_plans as p')->join('sale_plan_rows as r', 'r.plan_id', '=', 'p.id')->where('p.state', SalePlan::ACTIVE)->where('r.due_on', '<=', $far)->distinct()->pluck('p.business_id');

        Business::query()->whereIn('id', $ids)->whereNotIn('status', ['suspended', 'closed'])->orderBy('id')->chunkById(100, function ($businesses) use (&$told, $today) {
            foreach ($businesses as $b) {
                try {
                    $told += ModuleSwitch::on($b, 'M63') && self::tell($b, $today) ? 1 : 0;
                } catch (Throwable $e) {
                    report($e);
                }
            }
        });

        return $told;
    }

    public static function tell(Business $b, string $today): bool
    {
        $n = ['today' => 0, 'late' => 0, 'soon' => 0];
        $plans = SalePlans::query($b)->where('state', SalePlan::ACTIVE)->with(['sale', 'rows'])->get();
        $money = PlanMoney::of($plans, $today);

        foreach ($plans as $plan) {
            foreach ($money[(string) $plan->getKey()]['rows'] as $row) {
                $kind = $row['left'] === 0 ? null : ($row['days'] > 0 ? 'late' : ($row['days'] === 0 ? 'today' : (-$row['days'] <= $plan->remind_days ? 'soon' : null)));
                $kind === null || $n[$kind]++;
            }
        }

        if (array_sum($n) === 0) {
            return false;
        }

        $texts = [];

        foreach (['bn', 'en'] as $locale) {
            $say = fn (int $x) => $locale === 'bn' ? strtr((string) $x, array_combine(range(0, 9), mb_str_split('০১২৩৪৫৬৭৮৯'))) : (string) $x;
            $texts['title'][$locale] = (string) __('sale_plans.notice.title', [], $locale);
            $texts['body'][$locale] = implode(' ', array_map(fn (string $k) => (string) __('sale_plans.notice.'.$k, ['n' => $say($n[$k])], $locale), array_keys(array_filter($n))));
        }

        return Notify::send($b, null, 'phone_shop.plan_due', $texts + ['_dedupe' => $b->getKey().':'.$today], route('panel.sale_plans.index', absolute: false)) > 0;
    }
}
