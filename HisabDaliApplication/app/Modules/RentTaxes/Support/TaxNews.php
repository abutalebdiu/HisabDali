<?php

namespace App\Modules\RentTaxes\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentTaxes\Models\RentTaxPart;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M55.06 Notices for the days of holding tax and land tax: 15 and 3 days
 * before (RentSettings tax_days) and one the day after, each once, in the
 * app only. A notice names no sum, no house and no office. A job that did
 * not run for some days catches up, but never tells two steps at once. Added
 * by hand (batch 34).
 */
final class TaxNews
{
    /** Days after the last day while the late notice may still go out. */
    private const LATE_DAYS = 7;

    /** @return int parts told of */
    public static function run(): int
    {
        $today = CarbonImmutable::parse(RentSettings::today());
        $told = 0;
        $parts = RentTaxPart::query()->withoutGlobalScope('business')->whereBetween('due_on', [$today->subDays(self::LATE_DAYS)->toDateString(), $today->addDays(60)->toDateString()])->with(['voucher', 'tax'])->orderBy('due_on')->get()->groupBy('business_id');

        foreach (Business::query()->whereIn('id', $parts->keys())->whereNotIn('status', ['suspended', 'closed'])->get() as $business) {
            $settings = RentSettings::of($business);

            if (! $settings['tax_remind'] || ! in_array('M55', $business->enabledModules(), true)) {
                continue;
            }

            foreach ($parts[(string) $business->getKey()]->reject(fn (RentTaxPart $p) => $p->isPaid())->groupBy(fn (RentTaxPart $p) => (string) self::step($p, $today, array_values((array) $settings['tax_days']))) as $step => $due) {
                try {
                    // First the mark, so that two jobs at once tell of it once.
                    $mine = $step === '' ? collect() : $due->filter(fn (RentTaxPart $p) => DB::table('rent_tax_parts')->where('id', $p->getKey())->whereNull($step)->update([$step => now()]) === 1);
                    $mine->isEmpty() || self::tell($business, $step, $mine->first());
                    $told += $mine->count();
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }

        return $told;
    }

    /** Which notice is due now, as the column that remembers it; null = none. @param list<int> $days */
    private static function step(RentTaxPart $part, CarbonImmutable $today, array $days): ?string
    {
        $left = (int) $today->diffInDays(CarbonImmutable::parse($part->due_on->toDateString()), false);

        return match (true) {
            $left < 0 => 'told_late_at',
            $left <= (int) ($days[1] ?? 3) => 'told_second_at',
            $left <= (int) ($days[0] ?? 15) => 'told_first_at',
            default => null,
        };
    }

    private static function tell(Business $business, string $step, RentTaxPart $part): void
    {
        $texts = [];
        $now = app()->getLocale();
        $own = in_array($part->tax->kind, ['holding', 'land'], true) ? $part->tax->kind : 'other';

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = __('rent_taxes.notice.title_'.$own);
                $texts['body'][$locale] = __('rent_taxes.notice.'.($step === 'told_late_at' ? 'late' : 'before'), ['date' => Display::date($part->due_on)]);
            }
        } finally {
            app()->setLocale($now);
        }

        Notify::send($business, null, 'rent.tax', $texts + ['_dedupe' => $part->getKey().':'.$step.':'.$part->due_on->toDateString()], route('panel.rent_taxes.index', absolute: false));
    }
}
