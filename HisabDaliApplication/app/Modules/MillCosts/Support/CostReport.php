<?php

namespace App\Modules\MillCosts\Support;

use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M61.05 Costs of a time on paper, in Excel and as CSV: the sums by button first, then each entry. Added by hand (batch 37). */
final class CostReport
{
    public const KEY = 'agri.rice_mill.costs';

    /** @param Collection<int, Voucher> $costs @param array<string, mixed> $figures of Costs::figures() @param array<string, string> $rooms @param array<string, string> $filters */
    public static function respond(Business $b, User $user, ReportPeriod $period, Collection $costs, array $figures, array $rooms, array $filters, string $format): Response
    {
        $rows = [];

        // Without a filter the sums by button stand on top; they are those of the ledger.
        if ($filters === []) {
            foreach ($figures['kinds'] as $kind => $parts) {
                foreach ($parts as $part => $paisa) {
                    $rows[] = ['what' => __('mill_costs.kinds.'.$kind), 'part' => __('mill_costs.parts.'.$part), 'words' => __('mill_costs.sum_of'), 'sum' => Fmt::money($paisa)];
                }
            }
        }

        foreach ($costs as $v) {
            $rows[] = ['day' => Fmt::date($v->voucher_date->toDateString()), 'what' => self::what($v), 'part' => Costs::place($v, $rooms), 'who' => (string) $v->party?->name, 'words' => (string) $v->notes, 'number' => $v->number, 'owed' => (int) $v->due_paisa === 0 ? '' : Fmt::money((int) $v->due_paisa), 'sum' => Fmt::money((int) $v->total_paisa)];
        }

        $keys = ['day', 'what', 'part', 'who', 'words', 'number', 'owed', 'sum'];

        return ReportExport::respond($b, $user, ReportRegistry::find(self::KEY), $period,
            array_map(fn (string $k) => ['key' => $k, 'label' => __('mill_costs.columns.'.$k), 'money' => in_array($k, ['owed', 'sum'], true), 'align' => in_array($k, ['owed', 'sum'], true) ? 'right' : 'left'], $keys),
            array_map(fn (array $r) => $r + array_fill_keys($keys, ''), $rows), ['day' => __('mill_costs.total'), 'sum' => Fmt::money((int) $costs->sum('total_paisa'))], $format, true, $filters);
    }

    /** The button, and for "other" the heading. */
    public static function what(Voucher $v): string
    {
        $kind = (string) data_get($v->meta, 'mill_cost.kind');

        return $kind === 'other' ? (string) $v->lines->firstWhere('line_kind', VoucherLine::ACCOUNT)?->account?->label() : (string) __('mill_costs.kinds.'.$kind);
    }
}
