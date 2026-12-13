<?php

namespace App\Modules\LocationReports\Support;

use App\Models\Business;
use App\Models\Union;
use App\Models\Upazila;
use App\Models\Village;
use App\Modules\CoreReports\Support\SalesReport;
use App\Modules\Parties\Models\Party;
use App\Modules\ProfitLoss\Support\ProfitFormat;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesSettings;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M23.04 RPT-14 Sales and receivables by area (SRS R1 Part 5a FR-M23.04-11,
 * -12, BR-M23.04-06). Added by hand. Read only, no formula of its own:
 *
 *   net sales    RPT-08 voucher rows of the period (SalesReport::voucherRows,
 *                returns and reversals included), added up per area of the
 *                voucher's party; sales without a party go to "নগদ ক্রেতা".
 *   money owed   the party's 1100 balance on the period's end date
 *                (Σ debit − credit of 1100 lines with entry_date ≤ to, as
 *                SalesBook::receivables does without a date), per area.
 *   buyers       distinct parties with a sale row in the period.
 *
 * STAND-IN (OI-36): parties keep only a "village" text, no location_id. A
 * party's area is that text matched to a village of the business's own
 * upazila (name_bn or name_en, case and spaces ignored). Matched: the
 * village and every place above it. Not matched but filled: at level
 * "village" the text itself is the area; at the higher levels "এলাকা জানা
 * নেই". Empty: "এলাকা জানা নেই" (counted for MSG-M23.04-06). A party's area
 * is read as it is now (FR-M23.04-12 [PROPOSED]).
 *
 * Totals reconcile with RPT-08 net sales and the 1100 balance on the end
 * date: 1100 lines with no party go to "এলাকা জানা নেই" so nothing is lost.
 * Money is paisa (int).
 */
final class SalesByArea
{
    public const UNKNOWN = '~unknown';

    public const CASH = '~cash';

    /** @return list<string> */
    public static function levels(): array
    {
        return array_values(array_intersect((array) LocationReportSettings::get('business_levels'), ['village', 'union', 'upazila', 'district']));
    }

    public static function level(?string $asked): string
    {
        $levels = self::levels();

        if (is_string($asked) && in_array($asked, $levels, true)) {
            return $asked;
        }

        $default = (string) LocationReportSettings::get('business_default_level');

        return in_array($default, $levels, true) ? $default : ($levels[0] ?? 'village');
    }

    /**
     * @return array{rows: list<array{key: string, label: string, buyers: int, net: int, owed: ?int, parties: int, no_address: int}>,
     *               totals: array{buyers: int, net: int, owed: int}, unknown_parties: int}
     */
    public static function build(Business $business, string $from, string $to, string $level): array
    {
        $businessId = (string) $business->getKey();

        // 1. RPT-08 voucher rows of the period, returns and reversals included (FR-M23.02-01).
        $voucherRows = SalesReport::voucherRows($businessId, $from, $to, [
            'group_by' => 'voucher', 'party_id' => null, 'item_id' => null, 'item_type' => null,
            'operation_id' => null, 'settlement' => 'all', 'include_returns' => true, 'hide_reversed' => false,
        ]);

        $sales = [];
        $buyers = [];
        $cash = 0;
        $cashRows = 0;

        foreach ($voucherRows as $row) {
            if ($row['party_id'] === null) {
                $cash += (int) $row['net'];
                $cashRows++;

                continue;
            }

            $sales[$row['party_id']] = ($sales[$row['party_id']] ?? 0) + (int) $row['net'];

            if ($row['voucher_type'] === 'sale' && $row['entry_kind'] === 'original') {
                $buyers[$row['party_id']] = true;
            }
        }

        // 2. 1100 balance on the end date per party (null key: lines with no party).
        $owed = self::owedOn($businessId, $to);

        // 3. Area of each party.
        $partyIds = array_values(array_unique([...array_keys($sales), ...array_filter(array_keys($owed), fn ($k) => $k !== '')]));
        $parties = $partyIds === [] ? collect() : Party::withoutGlobalScope('business')
            ->where('business_id', $businessId)->whereIn('id', $partyIds)->get(['id', 'village']);
        $resolver = self::resolver($business);

        $groups = [];
        $touch = function (string $key, string $label) use (&$groups) {
            $groups[$key] ??= ['key' => $key, 'label' => $label, 'buyers' => 0, 'net' => 0, 'owed' => 0, 'parties' => 0, 'no_address' => 0];
        };

        foreach ($parties as $party) {
            $id = (string) $party->getKey();
            $village = trim((string) $party->village);
            [$key, $label] = $village === '' ? [self::UNKNOWN, ''] : $resolver($village, $level);
            $touch($key, $label);
            $groups[$key]['net'] += $sales[$id] ?? 0;
            $groups[$key]['owed'] += $owed[$id] ?? 0;
            $groups[$key]['buyers'] += isset($buyers[$id]) ? 1 : 0;
            $groups[$key]['parties']++;
            $groups[$key]['no_address'] += $village === '' ? 1 : 0;
        }

        if (($owed[''] ?? 0) !== 0) {
            $touch(self::UNKNOWN, '');
            $groups[self::UNKNOWN]['owed'] += $owed[''];
        }

        $special = [];
        if (isset($groups[self::UNKNOWN])) {
            $special[] = ['label' => __('location_reports.area.unknown_area')] + $groups[self::UNKNOWN];
            unset($groups[self::UNKNOWN]);
        }

        if ($cashRows > 0) {
            $special[] = ['key' => self::CASH, 'label' => __('location_reports.area.cash_buyer'), 'buyers' => 0, 'net' => $cash, 'owed' => null, 'parties' => 0, 'no_address' => 0];
        }

        $rows = array_values($groups);
        usort($rows, fn ($a, $b) => [$b['net'], $b['owed'], $a['label']] <=> [$a['net'], $a['owed'], $b['label']]);
        $rows = [...$rows, ...$special];

        return [
            'rows' => $rows,
            'totals' => [
                'buyers' => count($buyers),
                'net' => array_sum(array_column($rows, 'net')),
                'owed' => array_sum(array_map(fn ($r) => (int) ($r['owed'] ?? 0), $rows)),
            ],
            'unknown_parties' => (int) collect($rows)->where('key', self::UNKNOWN)->sum('no_address'),
        ];
    }

    /**
     * 1100 balance per party on a date: party id => paisa, '' for lines with
     * no party. Same sum as SalesBook::receivables with entry_date ≤ $to.
     *
     * @return array<string, int>
     */
    public static function owedOn(string $businessId, string $to): array
    {
        $accountId = SalesBook::accountId($businessId, SalesSettings::account('receivable'));

        if ($accountId === null) {
            return [];
        }

        return DB::table('ledger_lines')
            ->where('business_id', $businessId)
            ->where('account_id', $accountId)
            ->where('entry_date', '<=', $to)
            ->groupBy('party_id')
            ->select('party_id', DB::raw('COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0) AS owed'))
            ->get()
            ->mapWithKeys(fn ($r) => [(string) ($r->party_id ?? '') => (int) $r->owed])
            ->filter(fn ($v) => $v !== 0)
            ->all();
    }

    /**
     * fn (village text, level) => [group key, label]. Villages of the
     * business's upazila are read once.
     */
    public static function resolver(Business $business): \Closure
    {
        $upazila = Upazila::findByDistrictKey($business->district, $business->upazila);
        $index = [];

        if ($upazila !== null) {
            $unionIds = Union::query()->where('upazila_id', $upazila->getKey())->pluck('id')->all();
            $villages = $unionIds === [] ? collect() : Village::query()->whereIn('union_id', $unionIds)
                ->orderByRaw("case when status = 'active' then 0 else 1 end")->get();

            foreach ($villages as $v) {
                foreach ([$v->name_bn, $v->name_en] as $name) {
                    $k = self::norm((string) $name);
                    if ($k !== '' && ! isset($index[$k])) {
                        $index[$k] = $v;
                    }
                }
            }
        }

        return function (string $text, string $level) use ($index): array {
            $village = $index[self::norm($text)] ?? null;

            if ($village === null) {
                return $level === 'village' ? ['text:'.self::norm($text), $text] : [self::UNKNOWN, ''];
            }

            if ($level === 'village') {
                return ['village:'.$village->getKey(), LocationTree::label($village)];
            }

            $place = $village->union?->current();

            while ($place !== null && $place::LEVEL !== $level) {
                $place = $place->parentLocation()?->current();
            }

            return $place ? [$level.':'.$place->getKey(), LocationTree::label($place)] : [self::UNKNOWN, ''];
        };
    }

    /** Display rows and totals for the shared table (money as text, counts in the page's digits). */
    public static function present(array $data): array
    {
        $rows = array_map(fn (array $r) => [
            'area' => $r['label'],
            'buyers' => Display::number($r['buyers']),
            'net' => ProfitFormat::money((int) $r['net']),
            'owed' => $r['owed'] === null ? '—' : ProfitFormat::money((int) $r['owed']),
        ], $data['rows']);

        $totals = [
            'area' => __('location_reports.area.total'),
            'buyers' => Display::number($data['totals']['buyers']),
            'net' => ProfitFormat::money($data['totals']['net']),
            'owed' => ProfitFormat::money($data['totals']['owed']),
        ];

        return [$rows, $totals];
    }

    /** @return list<array{key: string, label: string, money?: bool, align?: string}> */
    public static function columns(string $level): array
    {
        return [
            ['key' => 'area', 'label' => __('location_reports.levels.'.$level)],
            ['key' => 'buyers', 'label' => __('location_reports.area.buyers'), 'align' => 'right'],
            ['key' => 'net', 'label' => __('location_reports.area.net_sales'), 'money' => true],
            ['key' => 'owed', 'label' => __('location_reports.area.dues_column'), 'money' => true],
        ];
    }

    private static function norm(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));
    }
}
