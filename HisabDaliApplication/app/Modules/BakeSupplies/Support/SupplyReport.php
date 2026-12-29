<?php

namespace App\Modules\BakeSupplies\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\BakeSupplies\Models\BakeOutlet;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Display;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M67.04 Dues of shops, the account of one, and what was given and came back, on paper and in Excel. Added by hand (batch 40). */
final class SupplyReport
{
    public const DUES = 'commerce.bakery.outlet_dues';

    public const STATEMENT = 'commerce.bakery.outlet_statement';

    public const SUMMARY = 'commerce.bakery.outlet_goods';

    /** @param Collection<int, BakeOutlet> $outlets @param array<string, array<string, mixed>> $dues of SupplyBook::dues() */
    public static function dues(Business $b, User $user, Collection $outlets, array $dues, string $format): Response
    {
        $shops = $outlets->filter(fn (BakeOutlet $o) => $o->isShop());
        $rows = $shops->map(fn (BakeOutlet $o) => ['outlet' => $o->label(), 'owed' => Fmt::money($dues[(string) $o->getKey()]['owed']), 'late' => Fmt::money($dues[(string) $o->getKey()]['late']), 'over' => $dues[(string) $o->getKey()]['over'] > 0 ? Fmt::count($dues[(string) $o->getKey()]['over']) : ''])->values()->all();
        $sum = fn (string $k) => Fmt::money((int) $shops->sum(fn (BakeOutlet $o) => $dues[(string) $o->getKey()][$k]));

        return self::respond($b, $user, self::DUES, ReportPeriod::make('custom', SupplySettings::today(), SupplySettings::today()), ['outlet', 'owed', 'late', 'over'], $rows, ['outlet' => __('bake_supplies.total'), 'owed' => $sum('owed'), 'late' => $sum('late')], [], $format);
    }

    /** @param list<array<string, mixed>> $rows of the days, oldest first @param array<string, int> $sums of SupplyBook::account() */
    public static function statement(Business $b, User $user, BakeOutlet $outlet, ReportPeriod $p, array $rows, array $sums, string $format): Response
    {
        $lines = [['day' => '', 'what' => __('bake_supplies.account.before'), 'said' => '', 'number' => '', 'change' => '', 'left' => Fmt::money($sums['before'])], ...array_map(fn (array $r) => ['day' => Fmt::date($r['day']), 'what' => $r['what'], 'said' => $r['said'], 'number' => (string) $r['number'], 'change' => Fmt::money($r['change']), 'left' => Fmt::money($r['left'])], $rows)];

        return self::respond($b, $user, self::STATEMENT, $p, ['day', 'what', 'said', 'number', 'change', 'left'], $lines, ['day' => __('bake_supplies.total'), 'left' => Fmt::money($sums['after'])], [__('bake_outlets.singular') => $outlet->label()], $format);
    }

    /** @param list<array<string, mixed>> $rows of SupplyBook::summary() */
    public static function summary(Business $b, User $user, ReportPeriod $p, array $rows, string $by, string $format): Response
    {
        $keys = $by === 'good' ? ['good', 'given', 'back', 'waste', 'share', 'net'] : ['outlet', 'given_sum', 'back_sum', 'share', 'net'];
        $lines = array_map(fn (array $r) => [$by => $r['name'], 'given' => Fmt::qty($r['given'], $r['unit']), 'back' => Fmt::qty($r['back'], $r['unit']), 'waste' => Fmt::qty($r['waste'], $r['unit']), 'given_sum' => Fmt::money($r['given_sum']), 'back_sum' => Fmt::money($r['back_sum']), 'net' => Fmt::money($r['net']), 'share' => self::share($r['share'])], $rows);
        $sum = fn (string $k) => Fmt::money(array_sum(array_column($rows, $k)));

        return self::respond($b, $user, self::SUMMARY, $p, $keys, array_map(fn (array $l) => array_intersect_key($l, array_flip($keys)), $lines), [$by => __('bake_supplies.total'), 'net' => $sum('net')] + ($by === 'good' ? [] : ['given_sum' => $sum('given_sum'), 'back_sum' => $sum('back_sum')]), [], $format);
    }

    /** "৮.৫%", empty when nothing was given. */
    public static function share(?float $share): string
    {
        return $share === null ? '' : Display::number(rtrim(rtrim(number_format($share, 1, '.', ''), '0'), '.')).'%';
    }

    /** @param list<string> $keys @param list<array<string, mixed>> $rows @param array<string, mixed>|null $totals @param array<string, string> $filters */
    private static function respond(Business $b, User $user, string $key, ReportPeriod $p, array $keys, array $rows, ?array $totals, array $filters, string $format): Response
    {
        $money = ['owed', 'late', 'change', 'left', 'given_sum', 'back_sum', 'net'];

        return ReportExport::respond($b, $user, ReportRegistry::find($key), $p, array_map(fn (string $k) => ['key' => $k, 'label' => __('bake_supplies.columns.'.$k), 'money' => in_array($k, $money, true), 'align' => in_array($k, [...$money, 'over', 'given', 'back', 'waste', 'share'], true) ? 'right' : 'left'], $keys), $rows, $totals, $format, true, $filters);
    }
}
