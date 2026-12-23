<?php

namespace App\Modules\ChargingGarage\Support;

use App\Models\Business;
use App\Modules\Budgets\Support\Months;
use App\Modules\ChargingGarage\Models\ChargingBill;
use App\Modules\ChargingGarage\Models\ChargingLog;
use App\Modules\ChargingGarage\Models\ChargingVehicle;
use App\Modules\Parties\Models\Party;
use App\Modules\Receivables\Support\DuesBook;
use App\Modules\Stock\Support\Num;

/** M40.04 What each customer had in a month, and who owes the garage. Reads only. Added by hand (batch 26). */
final class MonthSheet
{
    /** Vehicles that came once without a customer; vehicles of the business. */
    public const ONCE = 'once';

    public const OWN = 'own';

    /**
     * @return array{rows: list<array{key: string, party: ?Party, vehicles: string, charged: int, parked: int, units: int, nights_paisa: int, month_paisa: int, total: int, paid: int, due: int}>, sums: array<string, int>}
     */
    public static function of(Business $business, string $month): array
    {
        $id = (string) $business->getKey();
        [$first, $last] = [Months::first($month), Months::last($month)];
        $rows = [];
        $at = function (string $key) use (&$rows): void {
            $rows[$key] ??= ['key' => $key, 'party' => null, 'vehicles' => [], 'charged' => 0, 'parked' => 0, 'units' => 0, 'nights_paisa' => 0, 'month_paisa' => 0, 'paid' => 0];
        };
        $logs = ChargingLog::query()->withoutGlobalScope('business')->standing()->where('charging_logs.business_id', $id)->whereBetween('night_on', [$first, $last])->where('state', '!=', ChargingLog::ABSENT)->leftJoin('vouchers as v', 'v.id', '=', 'charging_logs.voucher_id')->toBase()
            ->selectRaw("coalesce(charging_logs.party_id::text, case when bill_by = 'own' then 'own' else 'once' end) as who, charging_vehicle_id, max(vehicle_name) as name, count(*) filter (where state = 'charged') as charged, count(*) filter (where state = 'parked') as parked, coalesce(sum(units), 0) as units, sum(amount_paisa) as paisa, coalesce(sum(v.paid_paisa), 0) as paid")
            ->groupByRaw('1, 2')->orderBy('name')->get();

        foreach ($logs as $log) {
            $at($log->who);
            $log->who === self::ONCE || $rows[$log->who]['vehicles'][(string) $log->charging_vehicle_id] = $log->name;
            $rows[$log->who]['charged'] += (int) $log->charged;
            $rows[$log->who]['parked'] += (int) $log->parked;
            $rows[$log->who]['units'] += Num::parse((string) $log->units, Num::QTY);
            $rows[$log->who]['nights_paisa'] += (int) $log->paisa;
            $rows[$log->who]['paid'] += (int) $log->paid;
        }

        foreach (ChargingBill::query()->withoutGlobalScope('business')->standing()->where('business_id', $id)->where('month_on', $first)->with(['voucher', 'vehicle'])->get() as $bill) {
            $who = (string) $bill->party_id;
            $at($who);
            $rows[$who]['vehicles'][(string) $bill->charging_vehicle_id] = $bill->vehicle->name;
            $rows[$who]['month_paisa'] += $bill->amount_paisa;
            $rows[$who]['paid'] += $bill->paidPaisa();
        }

        $parties = Party::query()->withoutGlobalScope('business')->whereIn('id', array_diff(array_keys($rows), [self::ONCE, self::OWN]))->get()->keyBy(fn (Party $p) => (string) $p->getKey());
        $rows = array_map(function (array $r) use ($parties) {
            $total = $r['nights_paisa'] + $r['month_paisa'];

            return ['party' => $parties->get($r['key']), 'vehicles' => implode(', ', $r['vehicles']), 'total' => $total, 'due' => $total - $r['paid']] + $r;
        }, array_values($rows));
        // Customers by name, then those that came once, then the own ones.
        usort($rows, fn (array $a, array $b) => [array_search($a['key'], [self::ONCE, self::OWN], true) === false ? 0 : ($a['key'] === self::ONCE ? 1 : 2), (string) $a['party']?->name] <=> [array_search($b['key'], [self::ONCE, self::OWN], true) === false ? 0 : ($b['key'] === self::ONCE ? 1 : 2), (string) $b['party']?->name]);
        $sums = [];

        foreach (['charged', 'parked', 'units', 'nights_paisa', 'month_paisa', 'total', 'paid', 'due'] as $key) {
            $sums[$key] = (int) array_sum(array_column($rows, $key));
        }

        return ['rows' => $rows, 'sums' => $sums];
    }

    /**
     * Customers of the garage and what they owe (all of it, also from other
     * sales), by age as on the page of dues (M13.04). Below zero they paid
     * ahead.
     *
     * @return array{rows: list<array<string, mixed>>, totals: array<string, mixed>, ahead: list<array<string, mixed>>}
     */
    public static function dues(Business $business): array
    {
        $id = (string) $business->getKey();
        $ours = ChargingVehicle::query()->withoutGlobalScope('business')->where('business_id', $id)->whereNotNull('party_id')->distinct()->pluck('party_id')->map(fn ($p) => (string) $p)->flip();
        $all = $ours->isEmpty() ? [] : array_values(array_filter(DuesBook::rows($id, ChargingSettings::today()), fn (array $r) => $r['group'] === 'customer' && $ours->has($r['party_id'])));
        $found = DuesBook::filter($all, ['side' => DuesBook::RECEIVE, 'sort' => 'oldest_first']);

        return ['rows' => $found['rows'], 'totals' => $found['totals'][DuesBook::RECEIVE], 'ahead' => array_values(array_filter($all, fn (array $r) => $r['side'] === DuesBook::PAY))];
    }
}
