<?php

namespace App\Modules\BrickSales\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Display;
use Symfony\Component\HttpFoundation\Response;

/** M72.04 Bricks sold by class, month or buyer as a table: on the page, on paper and in Excel. Cost and what is left over only for who may see costs. Added by hand (batch 43). */
final class SalePapers
{
    public const KEY = 'commerce.brick.sales';

    private const MONEY = ['rate', 'sum', 'cost', 'left', 'owed'];

    /** @return list<array<string, mixed>> */
    public static function columns(string $by, bool $costs): array
    {
        $keys = ['name', 'qty', 'rate', 'sum', ...($costs ? ['cost', 'left'] : []), ...($by === 'buyer' ? ['owed'] : [])];

        return array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('brick_sales.columns.'.($k === 'name' ? $by : $k)), 'money' => in_array($k, self::MONEY, true), 'align' => $k === 'name' ? 'left' : 'right'], $keys);
    }

    /** @param array<string, mixed> $r a row of SoldBricks, or the sum of all @return array<string, string> */
    public static function row(array $r, bool $costs): array
    {
        $out = ['name' => (string) ($r['name'] ?? __('brick_sales.all')), 'qty' => Display::quantity($r['qty']), 'rate' => $r['rate'] === null ? '' : Fmt::money($r['rate']), 'sum' => Fmt::money($r['sum'])];

        return $out + ($costs ? ['cost' => Fmt::money($r['cost']), 'left' => Fmt::money($r['left'])] : []) + ['owed' => Fmt::money($r['owed'])];
    }

    /** @param array<string, mixed> $f of SoldBricks::figures() */
    public static function respond(Business $b, User $user, ReportPeriod $period, string $by, array $f, bool $costs, string $format): Response
    {
        return ReportExport::respond($b, $user, ReportRegistry::find(self::KEY), $period, self::columns($by, $costs), array_map(fn (array $r) => self::row($r, $costs), $f['rows']), self::row(array_diff_key($f, ['rows' => 1]), $costs), $format, true,
            array_filter([(string) __('brick_sales.by') => (string) __('brick_sales.tabs.'.$by), (string) __('brick_sales.hire_title') => $f['hire'] === 0 ? null : Fmt::money($f['hire']), (string) __('brick_sales.right_title') => ! $costs || $f['right'] === 0 ? null : Fmt::money($f['right'])]));
    }
}
