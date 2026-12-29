<?php

namespace App\Modules\FactoryCosts\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** M70.04 Cost by product on paper, in Excel and as CSV; what names no order stands in rows of its own. Added by hand (batch 42). */
final class CostReport
{
    public const KEY = 'commerce.factory.product_costs';

    private const MONEY = ['materials', 'waste', 'wages', 'open', 'others', 'shared', 'total', 'one'];

    /** @param array<string, mixed> $r of ProductCosts::report() */
    public static function products(Business $b, User $user, ?ReportPeriod $p, array $r, string $format): Response
    {
        $keys = ['good', 'qty', ...array_filter(self::MONEY, fn (string $k) => $k !== 'shared' || $r['share'] !== ProductCosts::NONE)];
        $rows = array_map(fn (array $x) => ['good' => $x['item']->name, 'qty' => Fmt::qty($x['good'], $x['item']->unitSymbol()), 'one' => $x['one'] === null ? '' : Fmt::money($x['one'])] + array_map(fn (string $k) => Fmt::money((int) $x[$k]), array_combine($m = ['materials', 'waste', 'wages', 'open', 'others', 'shared', 'total'], $m)), $r['products']);
        $rest = $r['pool'] - $r['shared'];
        $c = $r['common'];

        if ($rest !== 0) {
            $rows[] = ['good' => __('factory_costs.common.apart'), 'wages' => Fmt::money($c['wages'] + $c['hand']), 'open' => Fmt::money($c['open']), 'others' => Fmt::money($c['others']), 'total' => Fmt::money($rest)];
        }

        $all = array_map(fn (string $k) => Fmt::money((int) $r['sums'][$k] + ($rest === 0 ? 0 : match ($k) {
            'wages' => $c['wages'] + $c['hand'], 'open' => $c['open'], 'others' => $c['others'], 'total' => $rest, default => 0
        })), array_combine($m = ['materials', 'waste', 'wages', 'open', 'others', 'shared', 'total'], $m));

        return ReportExport::respond($b, $user, ReportRegistry::find(self::KEY), $p ?? self::allTime($b),
            array_map(fn (string $k) => ['key' => $k, 'label' => __('factory_costs.columns.'.$k), 'money' => in_array($k, self::MONEY, true), 'align' => $k === 'good' ? 'left' : 'right'], array_values($keys)),
            array_map(fn (array $x) => $x + array_fill_keys($keys, ''), $rows), ['good' => __('factory_costs.total')] + $all, $format, true, [__('factory_costs.fields.share') => __('factory_costs.sharing.'.$r['share'])]);
    }

    /** From the first day something was made or written. */
    private static function allTime(Business $b): ReportPeriod
    {
        $today = Costs::today();
        $first = DB::table('ledger_lines')->where('business_id', $b->getKey())->min('entry_date');

        return ReportPeriod::make('custom', $first === null ? $today : CarbonImmutable::parse((string) $first)->toDateString(), $today);
    }
}
