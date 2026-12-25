<?php

namespace App\Modules\RentTerms\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentTerms\Models\RentAgreement;
use App\Modules\Reports\Support\ModuleSwitch;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M55.02 In the morning: a term that ends (60, 30 and 7 days before) and a
 * rise that is near (30 days before), once each, to whoever may see
 * agreements. A notice names nobody and no sum, and there is no SMS. Added
 * by hand (batch 34).
 */
final class TermNews
{
    /** @return int agreements told of */
    public static function run(): int
    {
        $today = CarbonImmutable::parse(RentSettings::today());
        $steps = array_map(intval(...), (array) RentSettings::get('term_steps'));
        rsort($steps);
        $rises = $today->addDays((int) RentSettings::get('rise_days'))->toDateString();
        $told = 0;

        RentAgreement::query()->withoutGlobalScope('business')->where('status', RentAgreement::OPEN)
            ->where(fn ($q) => $q->whereBetween('ends_on', [$today->toDateString(), $today->addDays($steps[0] ?? 0)->toDateString()])->orWhere(fn ($q) => $q->where('rise_on', '<=', $rises)->where(fn ($q) => $q->whereNull('told_rise_on')->orWhereColumn('told_rise_on', '<', 'rise_on'))))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('rent_tenancies as t')->whereColumn('t.id', 'rent_agreements.tenancy_id')->whereNull('t.until_on'))
            ->chunkById(200, function ($rows) use (&$told, $steps, $rises) {
                $businesses = Business::query()->whereIn('id', $rows->pluck('business_id')->unique())->where('status', 'active')->get()->keyBy(fn (Business $b) => (string) $b->getKey());

                foreach ($rows as $row) {
                    $business = $businesses[(string) $row->business_id] ?? null;

                    if ($business === null || ! ModuleSwitch::on($business, 'home.rent')) {
                        continue;
                    }

                    try {
                        $told += self::term($business, $row, $steps) + self::rise($business, $row, $rises);
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        return $told;
    }

    /** @param list<int> $steps the longest first */
    private static function term(Business $business, RentAgreement $row, array $steps): int
    {
        $left = $row->ends_on === null ? -1 : Agreements::daysLeft($row);
        // The nearest step that is reached: 45 days left is the step of 60.
        $step = collect($steps)->filter(fn (int $s) => $left >= 0 && $left <= $s)->min();

        // First the mark, so that two jobs at once tell of it once.
        if ($step === null || DB::table('rent_agreements')->where('id', $row->getKey())->where(fn ($q) => $q->whereNull('told_step')->orWhere('told_step', '>', $step))->update(['told_step' => $step]) !== 1) {
            return 0;
        }

        return self::tell($business, $row, 'term', $row->ends_on->toDateString().':'.$step);
    }

    private static function rise(Business $business, RentAgreement $row, string $until): int
    {
        $on = $row->rise_on?->toDateString();

        if ($on === null || $on > $until || DB::table('rent_agreements')->where('id', $row->getKey())->where(fn ($q) => $q->whereNull('told_rise_on')->orWhere('told_rise_on', '<', $on))->update(['told_rise_on' => $on]) !== 1) {
            return 0;
        }

        return self::tell($business, $row, 'rise', $on);
    }

    private static function tell(Business $business, RentAgreement $row, string $what, string $mark): int
    {
        $text = fn (string $k) => ['bn' => (string) __('rent_agreements.notice.'.$what.'_'.$k, [], 'bn'), 'en' => (string) __('rent_agreements.notice.'.$what.'_'.$k, [], 'en')];
        Notify::send($business, null, 'rent.'.$what, ['title' => $text('title'), 'body' => $text('body'), '_dedupe' => $row->getKey().':'.$mark], route('panel.rent_agreements.show', $row, absolute: false));

        return 1;
    }
}
