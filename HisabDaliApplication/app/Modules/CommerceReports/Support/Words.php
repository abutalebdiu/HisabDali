<?php

namespace App\Modules\CommerceReports\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Modules\CoreReports\Support\Fmt;
use App\Support\Display;
use App\Support\Site\Locations;
use App\Support\Site\SampleCatalog;

/** M23.05 The names in the reports: a state, a district, a day, a carrier, a length of time. Added by hand (batch 16). */
final class Words
{
    public static function state(string $state): string
    {
        return (string) __('seller_orders.options.state.'.$state);
    }

    public static function district(string $key): string
    {
        $row = Locations::districts()[$key] ?? null;

        return $row === null ? ($key === '' ? (string) __('commerce_reports.no_district') : $key) : SampleCatalog::t($row);
    }

    /** @return array<string, string> */
    public static function districts(): array
    {
        return array_map(fn (array $d) => SampleCatalog::t($d), Locations::districts());
    }

    /** @param list<string> $states @return array<string, string> */
    public static function states(array $states): array
    {
        return array_combine($states, array_map(self::state(...), $states));
    }

    public static function carrier(string $kind, string $name): string
    {
        return $kind === 'pickup' ? (string) __('commerce_reports.pickup') : ($name !== '' ? $name : (string) __('seller_order.carriers.'.$kind));
    }

    /** Minutes → "৫ ঘণ্টা ৩০ মিনিট"; null when it never happened. */
    public static function time(?int $minutes): string
    {
        if ($minutes === null) {
            return (string) __('commerce_reports.none_yet');
        }

        $days = intdiv($minutes, 1440);
        $hours = intdiv($minutes % 1440, 60);
        $left = $minutes % 60;
        $parts = $days > 0 ? ['days' => $days, 'hours' => $hours] : ['hours' => $hours, 'minutes' => $left];
        $words = [];

        foreach (array_filter($parts) as $unit => $n) {
            $words[] = trans_choice('commerce_reports.time.'.$unit, $n, ['n' => Fmt::count($n)]);
        }

        return $words === [] ? trans_choice('commerce_reports.time.minutes', 0, ['n' => Fmt::count(0)]) : implode(' ', $words);
    }

    /** "১২.৫%"; nothing when there is nothing to divide by. */
    public static function percent(int $part, int $whole): string
    {
        return $whole < 1 ? '' : Display::digits(rtrim(rtrim(number_format($part * 100 / $whole, 1, '.', ''), '0'), '.')).'%';
    }

    /** Names of sellers. @param list<string> $ids @return array<string, string> */
    public static function sellers(array $ids): array
    {
        return Business::query()->whereKey(array_values(array_unique(array_filter($ids))))->pluck('name', 'id')->all();
    }

    /** @return array<string, string> */
    public static function categories(): array
    {
        return ProductCategory::query()->with('parent')->get()->mapWithKeys(fn (ProductCategory $c) => [(string) $c->getKey() => $c->parent === null ? $c->label() : $c->parent->label().' › '.$c->label()])->sort()->all();
    }
}
