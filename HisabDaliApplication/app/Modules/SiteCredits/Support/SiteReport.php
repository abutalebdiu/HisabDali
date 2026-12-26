<?php

namespace App\Modules\SiteCredits\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Symfony\Component\HttpFoundation\Response;

/** M64.02 Dues by site, the statement of a site or a customer, and goods and money by month, on paper and in Excel. Added by hand (batch 38). */
final class SiteReport
{
    public const DUES = 'commerce.hardware.site_dues';

    public const STATEMENT = 'commerce.hardware.site_statement';

    public const MONTHS = 'commerce.hardware.site_months';

    /** @param list<array<string, mixed>> $customers of SiteBook::customers() @param array<string, string> $filters */
    public static function dues(Business $b, User $user, array $customers, array $filters, string $format): Response
    {
        $rows = [];

        foreach ($customers as $c) {
            foreach ($c['sites'] as $r) {
                $rows[] = ['customer' => $c['party']->name, 'site' => $r['site']->name, 'goods' => Fmt::money($r['of']['goods']), 'paid' => Fmt::money($r['of']['paid']), 'left' => Fmt::money($r['of']['left']), 'since' => $r['of']['oldest'] === null ? '' : Fmt::date($r['of']['oldest'])];
            }
            $c['none'] === 0 || $rows[] = ['customer' => $c['party']->name, 'site' => __('site_credits.none_site'), 'goods' => '', 'paid' => '', 'left' => Fmt::money($c['none']), 'since' => ''];
        }

        return self::respond($b, $user, self::DUES, self::today(), ['customer', 'site', 'goods', 'paid', 'left', 'since'], $rows, ['customer' => __('site_credits.total'), 'left' => Fmt::money((int) array_sum(array_column($customers, 'owed')))], $filters, $format);
    }

    /** @param list<array<string, mixed>> $rows oldest first; with site: of a whole customer */
    public static function statement(Business $b, User $user, string $party, ?string $site, array $rows, int $left, string $format): Response
    {
        $keys = $site === null ? ['day', 'site', 'what', 'said', 'number', 'change', 'left'] : ['day', 'what', 'said', 'number', 'change', 'left'];
        $lines = array_map(fn (array $r) => ['day' => Fmt::date($r['day']), 'site' => $r['site'] ?? '', 'what' => $r['what'], 'said' => $r['said'], 'number' => (string) $r['number'], 'change' => Fmt::money($r['change']), 'left' => Fmt::money($r['left'])], $rows);
        $days = array_column($rows, 'day');

        return self::respond($b, $user, self::STATEMENT, ReportPeriod::make('custom', $days === [] ? Sites::today() : min($days), Sites::today()), $keys, $lines, ['day' => __('site_credits.total'), 'left' => Fmt::money($left)], array_filter([__('site_credits.customer') => $party, __('site_credits.site') => $site]), $format);
    }

    /** @param array<string, mixed> $months of SiteBook::months() @param array<string, string> $filters */
    public static function months(Business $b, User $user, ReportPeriod $p, array $months, array $filters, string $format): Response
    {
        $rows = array_map(fn (array $r) => ['month' => Fmt::month($r['month']), 'customer' => (string) $r['site']->party?->name, 'site' => $r['site']->name, 'goods' => Fmt::money($r['given']), 'back' => Fmt::money($r['back']), 'cash' => Fmt::money($r['cash'])], $months['rows']);

        return self::respond($b, $user, self::MONTHS, $p, ['month', 'customer', 'site', 'goods', 'back', 'cash'], $rows, ['month' => __('site_credits.total'), 'goods' => Fmt::money($months['given']), 'back' => Fmt::money($months['back']), 'cash' => Fmt::money($months['cash'])], $filters, $format);
    }

    private static function today(): ReportPeriod
    {
        return ReportPeriod::make('custom', Sites::today(), Sites::today());
    }

    /** @param list<string> $keys @param list<array<string, mixed>> $rows @param array<string, mixed>|null $totals @param array<string, string> $filters */
    private static function respond(Business $b, User $user, string $key, ReportPeriod $p, array $keys, array $rows, ?array $totals, array $filters, string $format): Response
    {
        $money = ['goods', 'paid', 'left', 'change', 'back', 'cash'];

        return ReportExport::respond($b, $user, ReportRegistry::find($key), $p, array_map(fn (string $k) => ['key' => $k, 'label' => __('site_credits.columns.'.$k), 'money' => in_array($k, $money, true), 'align' => in_array($k, $money, true) ? 'right' : 'left'], $keys), $rows, $totals, $format, true, $filters);
    }
}
