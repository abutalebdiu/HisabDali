<?php

namespace App\Modules\ConBills\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\ConBills\Models\ConSecurity;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M45.05 In the app only, never an SMS, and without a sum: a bank guarantee
 * whose last day comes near (the contractor's own number of days before,
 * then 7 days before), and once a month how many retentions and securities
 * should have come back by now. Added by hand (batch 28).
 */
final class BillNews
{
    /** @return int notices written */
    public static function run(): int
    {
        $today = BillSettings::today();
        $told = 0;
        $ids = ConSecurity::query()->withoutGlobalScope('business')->select('business_id')->whereNull('closed_on')->union(ConProject::query()->withoutGlobalScope('business')->select('business_id')->where('defects_until', '<', $today))->pluck('business_id')->unique();

        foreach (Business::query()->where('status', 'active')->whereIn('id', $ids)->orderBy('id')->get() as $business) {
            // One business that fails does not hold up the others.
            try {
                $told += BillSettings::of($business)['security_notice'] ? self::guarantees($business, $today) + self::late($business, $today) : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }

    private static function guarantees(Business $business, string $today): int
    {
        $first = BillSettings::of($business)['guarantee_days'];
        $steps = array_values(array_unique([min($first, (int) BillSettings::get('last_step_days')), $first]));
        $until = CarbonImmutable::parse($today)->addDays($first)->toDateString();
        $n = 0;

        foreach (ConSecurity::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form', 'guarantee')->whereNull('closed_on')->whereBetween('ends_on', [$today, $until])->with('project')->orderBy('ends_on')->get() as $row) {
            $left = (int) CarbonImmutable::parse($today)->diffInDays($row->ends_on->toDateString());
            // The nearest step that is reached: told once, also when the job missed the very day.
            $step = collect($steps)->first(fn (int $s) => $left <= $s);
            $words = self::words(fn () => [(string) __('con_bills.news.guarantee_title'), (string) __('con_bills.news.guarantee', ['project' => $row->project->name, 'day' => Display::date($row->ends_on), 'n' => Display::number($left)])]);
            $n += Notify::send($business, null, 'con.guarantee_end', $words + ['_dedupe' => $row->getKey().':'.$row->ends_on->format('ymd').':'.$step, '_subject_type' => 'con_security', '_subject_id' => (string) $row->getKey()], route('panel.con_bills.securities', absolute: false)) > 0 ? 1 : 0;
        }

        return $n;
    }

    /** Once a month: how many should have come back. */
    private static function late(Business $business, string $today): int
    {
        $n = count(array_filter(SecurityList::retentions($business, ConProject::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('defects_until', '<', $today)), fn (array $r) => $r['late']));
        $money = ConSecurity::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form', 'money')->where('ends_on', '<', $today)->whereIn('voucher_id', DB::table('vouchers')->where('business_id', $business->getKey())->where('status', Voucher::POSTED)->select('id'))->get();
        $n += count(array_filter(Securities::heldMany($money), fn (int $held) => $held > 0));

        if ($n === 0) {
            return 0;
        }

        $words = self::words(fn () => [(string) __('con_bills.news.late_title'), (string) __('con_bills.news.late', ['n' => Display::number($n)])]);

        return Notify::send($business, null, 'con.retention_due', $words + ['_dedupe' => $business->getKey().':'.substr($today, 0, 7)], route('panel.con_bills.securities', absolute: false)) > 0 ? 1 : 0;
    }

    /** Title and text in both languages. @param \Closure(): array{0: string, 1: string} $say @return array{title: array<string, string>, body: array<string, string>} */
    private static function words(\Closure $say): array
    {
        $texts = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                [$texts['title'][$locale], $texts['body'][$locale]] = $say();
            }
        } finally {
            app()->setLocale($now);
        }

        return $texts;
    }
}
