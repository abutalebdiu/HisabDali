<?php

namespace App\Modules\CropReports\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\Assets\Support\AreaUnits;
use App\Modules\CropCycles\Support\CropCycleSummary;
use App\Modules\CropCycles\Support\CropSeasons;
use App\Modules\ProfitLoss\Support\ProfitFormat;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Stock\Support\Costing;
use App\Modules\Stock\Support\Num;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M23.01 RPT-12 The crop cycle summary sheet (FR-M23.01-08, BR-M23.01-04
 * and -05). Added by hand; reads only. Returns display strings in blocks:
 * header, yield, money (only when $money), borga, footer. The figures are
 * those of CropResults (stand-in for CropResultService) and M13.06; the
 * sheet adds no formula. Never shows a phone number, and no party name but
 * the landlord of a borga cycle.
 */
final class CycleSummary
{
    public static function build(Business $business, Operation $cycle, bool $money, bool $costLines, string $userName): array
    {
        $bid = (string) $business->getKey();
        $id = (string) $cycle->getKey();
        $units = CropResults::units($business);
        $asOf = CarbonImmutable::now('Asia/Dhaka');
        $kg = fn (int $milli) => CropResultsTable::qty($milli, $units);

        return ProfitService::snapshot(function () use ($business, $bid, $id, $cycle, $units, $asOf, $kg, $money, $costLines, $userName) {
            $h = Costing::harvested($id);
            $area = $cycle->area_dec !== null ? Num::parse((string) $cycle->area_dec, 4) : 0;
            $held = ProfitService::stockHeld($bid, [$id])[$id] ?? [];
            $dates = DB::table('harvests')->where('operation_id', $id)->where('status', 'posted')
                ->distinct()->orderBy('harvested_on')->pluck('harvested_on')
                ->map(fn ($d) => Display::date(CarbonImmutable::parse((string) $d)))->unique()->values()->all();
            $byProducts = DB::table('harvests as h')->join('items as i', 'i.id', '=', 'h.item_id')
                ->where('h.operation_id', $id)->where('h.status', 'posted')->where('h.line_role', 'by_product')
                ->groupBy('i.id', 'i.name')->selectRaw('i.name, SUM(h.qty_base) AS q')->get()
                ->map(fn ($r) => ['name' => (string) $r->name, 'qty' => $kg(Num::parse((string) $r->q, 3))])->all();
            $sold = -Num::parse((string) (DB::table('stock_movements')->where('operation_id', $id)
                ->whereIn('movement_type', ['sale_out', 'sale_return_in'])->sum('qty_base') ?? '0'), 3);
            $planned = Costing::planned($business, $cycle);
            $leftQty = array_sum(array_column($held, 'qty'));
            $final = $cycle->status === 'completed' && $held === [];

            $out = [
                'header' => [
                    'business' => (string) $business->name,
                    'title' => (string) $cycle->title,
                    'code' => (string) $cycle->code,
                    'crop' => mb_trim(($cycle->crop?->label() ?? '').($cycle->variety ? ' · '.$cycle->variety->label() : ''), ' ·'),
                    'plot' => $cycle->asset()->withoutGlobalScope('business')->value('name'),
                    'area' => $cycle->area_dec !== null ? AreaUnits::show((float) $cycle->area_dec, $business) : '—',
                    'season' => trim(CropSeasons::label($cycle->season_key, $cycle->crop?->key).' '.CropSeasons::yearLabel($cycle->crop_year)),
                    'status' => (string) __('operations.status.'.$cycle->status),
                    'ended' => $cycle->ends_on ? Display::date($cycle->ends_on) : null,
                    'started' => $cycle->starts_on ? Display::date($cycle->starts_on) : null,
                    'harvest_dates' => $dates,
                ],
                'yield' => [
                    'harvested' => $h > 0,
                    'h' => $kg($h),
                    'per_area' => ($v = CropResults::yieldPerArea($h, $area, $units['factor6'])) !== null && ! $units['area_is_base'] ? $kg($v) : null,
                    'per_decimal' => ($v = CropResults::yieldPerDecimal($h, $area)) !== null ? Display::quantity($v / 1000).' '.__('crop_reports.kg') : null,
                    'plan_pct' => $planned && $h > 0 ? Display::number((int) round($h * 100 / $planned)) : null,
                    'by_products' => $byProducts,
                    'sold' => $sold > 0 ? $kg($sold) : null,
                    'left' => $leftQty > 0 ? $kg($leftQty) : null,
                ],
                'money' => null,
                'borga' => self::borga($business, $cycle, $h, $money ? Costing::cycleCost($business, $id) : null, $units, $kg),
                'footer' => [
                    'mark' => $final ? __('crop_reports.mark.final') : __('crop_reports.mark.running'),
                    'as_of' => Display::digits($asOf->format('d-m-Y H:i')),
                    'by' => $userName,
                ],
                'units' => $units,
            ];

            if ($money) {
                $c = Costing::cycleCost($business, $id);
                $life = ProfitService::sections($bid, '1900-01-01', $asOf->toDateString(), ['operation_id' => $id]);
                $totals = ProfitService::totals($bid, '1900-01-01', $asOf->toDateString(), ['operation_id' => $id]);
                $lines = [];

                if ($costLines) {
                    foreach (CropCycleSummary::cost($cycle)['by_account'] as $line) {
                        $lines[] = [
                            'name' => $line['name'],
                            'amount' => ProfitFormat::money($line['amount']),
                            'pct' => $c > 0 ? Display::number((int) round($line['amount'] * 100 / $c)) : null,
                        ];
                    }
                }

                $out['money'] = [
                    'cost' => ProfitFormat::money($c),
                    'per_unit' => ($v = CropResults::costPerUnit($c, $h, $units['display_milli'])) !== null ? ProfitFormat::money($v) : null,
                    'per_area' => ($v = CropResults::costPerArea($c, $area, $units['factor6'])) !== null ? ProfitFormat::money($v) : null,
                    'lines' => $lines,
                    'sales' => ProfitFormat::money($totals['income']),
                    'profit' => ProfitFormat::money($totals['profit']),
                    'profit_negative' => $totals['profit'] < 0,
                    // FR-M08.04-10 parts, from the M13.06 sections of the cycle; they add up to the profit.
                    'parts' => [
                        'sales' => ProfitFormat::money($life['income']['total']),
                        'cogs' => ProfitFormat::money($life['cogs']['total']),
                        'share_loss' => ProfitFormat::money($life['share_loss_count']['total']),
                        'left_on_cycle' => ProfitFormat::money($life['running']['total'] + $life['moved_to_stock']['total']),
                    ],
                    'left_value' => $held !== [] ? ProfitFormat::money(array_sum(array_column($held, 'value'))) : null,
                ];
            }

            return $out;
        });
    }

    /** Borga block (BR-M23.01-05), or null for a cycle without a landlord share. */
    private static function borga(Business $business, Operation $cycle, int $h, ?int $c, array $units, callable $kg): ?array
    {
        $pct = $cycle->field('share_pct');

        if (! $cycle->party_id || $pct === null || (float) $pct <= 0) {
            return null;
        }

        $due = Num::mulDiv($h, Num::parse((string) $pct, 2), 10000);
        $given = -Num::parse((string) (DB::table('stock_movements')->where('operation_id', $cycle->getKey())
            ->where('movement_type', 'landlord_share_out')->sum('qty_base') ?? '0'), 3);
        $own = $h - $due;

        return [
            'landlord' => (string) $cycle->party()->withoutGlobalScope('business')->value('name'),
            'pct' => Display::number(rtrim(rtrim((string) $pct, '0'), '.')),
            'due' => $kg($due),
            'given' => $kg(max(0, $given)),
            'still' => $kg(max(0, $due - $given)),
            'own' => $kg(max(0, $own)),
            'own_per_unit' => $c !== null && $own > 0 ? ProfitFormat::money((int) CropResults::costPerUnit($c, $own, $units['display_milli'])) : null,
        ];
    }
}
