<?php

namespace App\Modules\SalonCommission\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Budgets\Support\Months as MonthDays;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\SalonServices\Models\SalonStaff;
use App\Modules\VehicleCosts\Support\VehicleCostReport;
use Symfony\Component\HttpFoundation\Response;

/** M42.04 Commission on paper, in Excel and as CSV, through the one way of every report (ReportExport). Added by hand (batch 26). */
final class CommissionReport
{
    public const MONTH = 'service.salon.commission_month';

    public const STAFF = 'service.salon.commission_staff';

    private const LEFT = ['name', 'day', 'bill', 'what', 'why', 'way'];

    /** @param list<array<string, mixed>> $rows as Sheets::month() */
    public static function month(Business $business, User $user, string $month, array $rows, bool $closed, string $format): Response
    {
        $money = ['net', 'services', 'goods', 'back', 'changes', 'carried', 'total'];

        return self::send(self::MONTH, $business, $user, $month, ['name', 'count', ...$money, 'way'], array_map(fn (array $r) => ['name' => $r['name'], 'count' => Fmt::count($r['count']), 'way' => __('salon_commission.by.'.$r['by'])] + array_map(Fmt::money(...), array_intersect_key($r, array_flip($money))), $rows),
            ['name' => __('salon_commission.columns.all'), 'count' => Fmt::count(array_sum(array_column($rows, 'count')))] + array_combine($money, array_map(fn (string $m) => Fmt::money(array_sum(array_column($rows, $m))), $money)), $format, [__('salon_commission.columns.state') => __($closed ? 'salon_commission.month.closed' : 'salon_commission.month.open')]);
    }

    /** @param list<array<string, mixed>> $lines @param array<string, mixed>|null $sum one row of Sheets::month() */
    public static function staff(Business $business, User $user, SalonStaff $staff, string $month, array $lines, iterable $changes, ?array $sum, bool $closed, string $format): Response
    {
        $rows = array_map(fn (array $l) => ['day' => Fmt::date($l['day']), 'bill' => (string) $l['bill_number'], 'what' => self::what($l), 'net' => Fmt::money(self::sign($l) * $l['net_paisa']), 'why' => Rules::why($l['rules']), 'amount' => Fmt::money(self::sign($l) * $l['amount_paisa'])], $lines);

        foreach ($changes as $change) {
            $rows[] = ['day' => '', 'bill' => '', 'what' => __('salon_commission.by_hand'), 'net' => '', 'why' => (string) $change->reason, 'amount' => Fmt::money($change->amount_paisa)];
        }
        if (($sum['carried'] ?? 0) !== 0) {
            $rows[] = ['day' => '', 'bill' => '', 'what' => __('salon_commission.columns.carried'), 'net' => '', 'why' => '', 'amount' => Fmt::money(-$sum['carried'])];
        }

        return self::send(self::STAFF, $business, $user, $month, ['day', 'bill', 'what', 'net', 'why', 'amount'], $rows, ['day' => __('salon_commission.columns.all'), 'amount' => Fmt::money((int) ($sum['total'] ?? 0))], $format,
            [__('salon_commission.columns.name') => $staff->name, __('salon_commission.columns.state') => __($closed ? 'salon_commission.month.closed' : 'salon_commission.month.open')]);
    }

    /** "ফেসিয়াল", "শ্যাম্পু (পণ্য)", "ফেরত: ফেসিয়াল". @param array<string, mixed> $line */
    public static function what(array $line): string
    {
        $what = $line['goods'] ? __('salon_commission.of_goods', ['what' => $line['what']]) : (string) $line['what'];

        $kind = $line['kind'] === 'back' && $line['amount_paisa'] < 0 ? 'again' : $line['kind'];

        return $kind === 'bill' ? $what : (string) __('salon_commission.line_'.$kind, ['what' => $what]);
    }

    /** @param array<string, mixed> $line */
    public static function sign(array $line): int
    {
        return $line['kind'] === 'back' ? -1 : 1;
    }

    /** @param list<string> $columns @param list<array<string, string>> $rows @param array<string, string> $totals @param array<string, string> $filters */
    private static function send(string $key, Business $business, User $user, string $month, array $columns, array $rows, array $totals, string $format, array $filters): Response
    {
        abort_unless(in_array($format, ['pdf', 'xlsx', 'csv'], true), 404);
        $cols = array_map(fn (string $c) => ['key' => $c, 'label' => (string) __('salon_commission.columns.'.$c), 'money' => ! in_array($c, [...self::LEFT, 'count'], true), 'align' => in_array($c, self::LEFT, true) ? 'left' : 'right'], $columns);

        return ReportExport::respond($business, $user, ReportRegistry::find($key), VehicleCostReport::period($month, 1), $cols, $rows, $rows === [] ? null : $totals, $format, true, [__('salon_commission.columns.month') => MonthDays::label($month)] + $filters);
    }
}
