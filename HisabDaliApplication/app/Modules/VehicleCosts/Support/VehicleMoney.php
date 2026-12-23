<?php

namespace App\Modules\VehicleCosts\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\ChartTemplates;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M37.05 What each vehicle cost and brought in, always from the ledger by
 * asset_id, in paisa. Lines that close a year never count.
 *
 *     VehicleMoney::of($business, $assetIds, '2026-12-01', '2026-12-31')
 *     // asset id => ['income' => …, 'cost' => …, 'by' => [['side' => 'cost', 'kind' => 'repair', 'code' => '5160', 'name' => 'মেরামত', 'paisa' => …], …]]
 *     VehicleMoney::kinds($row)   // ['repair' => …, 'fuel' => …, …, 'deposit' => …]
 *
 * Income is what was agreed (the due of a day, a bill, freight), less what
 * was let off; money not handed in yet is with the driver or the customer.
 * The kind of a line comes from its account, then from the name of a
 * heading of the business's own (settings accounts and words). The cost of
 * a planned service (M33.03) is a repair, whatever its heading. Reads only.
 * Added by hand (batch 24).
 */
final class VehicleMoney
{
    /** @var array<string, array<string, int>> codes of each chart */
    private static array $charts = [];

    /**
     * @param  list<string>  $assetIds
     * @return array<string, array{income: int, cost: int, by: list<array{side: string, kind: string, code: string, name: string, paisa: int}>}> every id has a row
     */
    public static function of(Business $business, array $assetIds, string $from, string $to): array
    {
        $out = array_fill_keys($assetIds, ['income' => 0, 'cost' => 0, 'by' => []]);

        if ($assetIds === []) {
            return [];
        }

        $rows = self::base($business, $from, $to)->whereIn('ll.asset_id', $assetIds)
            ->groupByRaw('1, 2, 3, 4, 5, 6, 7, 8')
            ->selectRaw("ll.asset_id, a.code, a.account_type, a.name_bn, a.name_en, split_part(coalesce(v.voucher_type, ''), '_', 1) as source, ".self::isRepair().' as repair, '.self::isFuel().' as fuel, sum(ll.debit) - sum(ll.credit) as net', [...self::repairBindings($business), (string) $business->getKey()])
            ->get();
        $template = ChartTemplates::templateFor($business->type);

        foreach ($rows as $row) {
            if (($net = (int) $row->net) === 0) {
                continue;
            }

            $side = $row->account_type === 'income' ? 'income' : 'cost';
            $paisa = $side === 'income' ? -$net : $net;
            $kind = self::kind($side, (string) $row->code, $row->name_bn.' '.$row->name_en, (string) $row->source, (bool) $row->repair, $template, (bool) $row->fuel);
            $id = (string) $row->asset_id;
            $key = $kind.'|'.$row->code;
            $out[$id][$side] += $paisa;
            $out[$id]['by'][$key] ??= ['side' => $side, 'kind' => $kind, 'code' => (string) $row->code, 'name' => (string) (app()->getLocale() === 'en' ? $row->name_en : $row->name_bn), 'paisa' => 0];
            $out[$id]['by'][$key]['paisa'] += $paisa;
        }

        return array_map(function (array $r) {
            $by = array_values($r['by']);
            usort($by, fn (array $a, array $b) => $b['paisa'] <=> $a['paisa']);

            return ['income' => $r['income'], 'cost' => $r['cost'], 'by' => $by];
        }, $out);
    }

    /** The sums of a row by kind; every kind has a value. @param array{by: list<array<string, mixed>>} $row @return array<string, int> */
    public static function kinds(array $row): array
    {
        $out = array_fill_keys([...VehicleCostSettings::COSTS, ...VehicleCostSettings::INCOMES], 0);

        foreach ($row['by'] as $line) {
            // Depreciation (M33.05, batch 25) is there only when some was posted.
            $out[$line['kind']] = ($out[$line['kind']] ?? 0) + $line['paisa'];
        }

        return $out;
    }

    /** Ids of all vehicles with money in these days, whatever their state. @return list<string> */
    public static function active(Business $business, string $from, string $to): array
    {
        return self::base($business, $from, $to)->join('assets as s', 's.id', '=', 'll.asset_id')->where('s.asset_type', 'vehicle')->distinct()->pluck('ll.asset_id')->map(fn ($id) => (string) $id)->all();
    }

    /** What drivers were let off without a vehicle on it: it lowers no vehicle's income, so the page says it. */
    public static function looseLetOffs(Business $business, string $from, string $to): int
    {
        return (int) self::base($business, $from, $to)->whereNull('ll.asset_id')->where('a.code', '4960')->where('v.voucher_type', 'daily_waiver')->selectRaw('sum(ll.debit) - sum(ll.credit) as net')->value('net');
    }

    /** Income and expense lines of a business between two days. */
    public static function base(Business $business, string $from, string $to): Builder
    {
        return DB::table('ledger_lines as ll')
            ->join('accounts as a', 'a.id', '=', 'll.account_id')
            ->join('ledger_entries as e', 'e.id', '=', 'll.entry_id')
            ->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->where('ll.business_id', $business->getKey())
            ->whereBetween('ll.entry_date', [$from, $to])
            ->whereIn('a.account_type', ['income', 'expense'])
            ->where('ll.is_closing', false);
    }

    /** SQL: the voucher is the cost of a planned service or of a repair. Bind repairBindings(). */
    public static function isRepair(): string
    {
        return "(coalesce(v.voucher_type, '') = 'vehicle_parts' or coalesce(v.id in (select voucher_id from asset_service_logs where business_id = ? and voucher_id is not null), false)"
            .' or coalesce(v.id in (select expense_voucher_id from vehicle_jobs where business_id = ? and expense_voucher_id is not null), false))';
    }

    /** SQL: nothing but fuel of the fuel book is in the voucher (M40.02, batch 25). Bind the business. */
    public static function isFuel(): string
    {
        return "(coalesce(v.voucher_type, '') = 'vehicle_fuel' or coalesce(v.id in (select voucher_id from fuel_fills where business_id = ? and voucher_whole and voucher_id is not null), false))";
    }

    /** @return list<string> */
    public static function repairBindings(Business $business): array
    {
        return [(string) $business->getKey(), (string) $business->getKey()];
    }

    /** repair, fuel, papers, accident, other, depreciation; deposit, rent, trip, ticket, other_income. */
    public static function kind(string $side, string $code, string $name, string $source, bool $repair, string $template, bool $fuel = false): string
    {
        if ($side === 'income') {
            return match (true) {
                $code === '4951', $code === '4960' && $source === 'rental' => 'rent',
                // Batch 26 (M40.03): tickets of a bus, less what was let off.
                $code === '4953', $code === '4960' && $source === 'bus' => VehicleCostSettings::TICKET,
                $code === '4952', $code === '4960' && $source === 'trip' => 'trip',
                $code === '4950', $code === '4960' => 'deposit',
                default => 'other_income',
            };
        }

        if (in_array($code, ['5955', '5960'], true)) {
            return 'accident';
        }
        // What it lost in value, and what was left when it went (M33.05, batch 25): a cost of the vehicle, but not of its km (PerKm).
        if (in_array($code, ['5970', '5975'], true)) {
            return VehicleCostSettings::WEAR;
        }
        if ($repair) {
            return 'repair';
        }
        // The fuel book knows what it wrote, whatever the heading (a chart without one for fuel takes transport).
        if ($fuel) {
            return 'fuel';
        }

        $known = ((array) VehicleCostSettings::get('accounts'))[$template] ?? [];

        if (isset($known[$code])) {
            return $known[$code];
        }

        // The headings of the chart itself say what they are; only those a business made are read by their name.
        self::$charts[$template] ??= array_flip(array_column(ChartTemplates::accounts($template), 'code'));

        if (isset(self::$charts[$template][$code])) {
            return 'other';
        }

        foreach ((array) VehicleCostSettings::get('words') as $kind => $words) {
            if (Str::contains(mb_strtolower($name), array_map(mb_strtolower(...), $words))) {
                return (string) $kind;
            }
        }

        return 'other';
    }
}
