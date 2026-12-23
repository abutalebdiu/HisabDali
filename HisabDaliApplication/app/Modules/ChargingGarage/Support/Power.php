<?php

namespace App\Modules\ChargingGarage\Support;

use App\Models\Business;
use App\Modules\Budgets\Support\Months;
use App\Modules\ChargingGarage\Models\ChargingBill;
use App\Modules\ChargingGarage\Models\ChargingLog;
use App\Modules\ChargingGarage\Models\ChargingPowerBill;
use App\Modules\Ledger\Support\Money;
use App\Modules\Meters\Models\Meter;
use App\Modules\Meters\Models\MeterReading;
use App\Modules\RecurringBills\Models\RecurringBillRun;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M40.04 The electricity of the garage against what charging brought in,
 * month by month. The units come from the meter (M13.14) by the day of its
 * reading; the bill is, in this order, what was typed here from the paper,
 * the bill of the meter (M13.13), the recharges of a prepaid meter, or the
 * estimate of the meter, and it says which. No price of electricity is known
 * here. Units that no sub-meter measured are never called a loss as long as
 * some vehicles were charged without reading one. Books nothing; the only
 * writer of charging_power_bills. Added by hand (batch 26).
 */
final class Power
{
    /**
     * Units in thousandths, money in paisa; null = not known.
     *
     * @return list<array{month: string, units: ?int, from: ?string, to: ?string, bill: ?int, bill_from: ?string, sold: int, sub: ?int, charges: int, unread: int, income: int, gap: ?int, all_read: bool, profit: ?int, income_unit: ?int, cost_unit: ?int, income_charge: ?int}> newest first
     */
    public static function months(Business $business, string $first, string $last): array
    {
        $meter = ChargingSettings::meter($business);
        $range = [Months::first($first), Months::last($last)];
        [$read, $sub] = $meter === null ? [[], []] : [self::readings([(string) $meter->getKey()], $range), self::readings(Meter::query()->withoutGlobalScope('business')->where('parent_meter_id', $meter->getKey())->pluck('id')->all(), $range)];
        $bills = self::bills($business, $meter, $range, $read);
        $sold = self::sold($business, $range);
        $rows = [];

        for ($month = $last; $month >= $first; $month = Months::add($month, -1)) {
            $typed = $bills['typed'][$month]['units'] ?? null;
            $units = $typed ?? $read[$month]['units'] ?? null;
            [$bill, $from] = $bills['sum'][$month] ?? [null, null];
            $of = $sold[$month] ?? ['units' => 0, 'charges' => 0, 'unread' => 0, 'income' => 0];
            $rows[] = [
                'month' => $month, 'units' => $units, 'from' => $typed === null ? ($read[$month]['from'] ?? null) : null, 'to' => $typed === null ? ($read[$month]['to'] ?? null) : null, 'bill' => $bill, 'bill_from' => $from,
                'sold' => $of['units'], 'sub' => $sub[$month]['units'] ?? null, 'charges' => $of['charges'], 'unread' => $of['unread'], 'income' => $of['income'],
                'gap' => $units === null ? null : $units - $of['units'], 'all_read' => $of['charges'] > 0 && $of['unread'] === 0,
                'profit' => $bill === null ? null : $of['income'] - $bill,
                'income_unit' => $units ? Num::mulDiv($of['income'], 1000, $units) : null, 'cost_unit' => $units && $bill !== null ? Num::mulDiv($bill, 1000, $units) : null, 'income_charge' => $of['charges'] > 0 ? Num::mulDiv($of['income'], 1, $of['charges']) : null,
            ];
        }

        return $rows;
    }

    /** What stands on the paper of the electricity office for a month; without a sum the row goes. */
    public static function type(Business $business, string $month, ?int $paisa, ?int $units, ?string $userId): void
    {
        DB::transaction(function () use ($business, $month, $paisa, $units, $userId) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $row = ChargingPowerBill::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('month_on', Months::first($month))->first();
            $old = $row?->only(['amount_paisa', 'units']) ?? [];

            if ($paisa === null) {
                if ($row !== null) {
                    Audit::record('transport.charging.power.removed', $row, summary: __('charging.audit.power_removed', ['month' => $month], 'bn'), business: $business);
                    $row->delete();
                }

                return;
            }

            $row ??= new ChargingPowerBill;
            $row->forceFill(['business_id' => $business->getKey(), 'month_on' => Months::first($month), 'amount_paisa' => $paisa, 'units' => $units === null ? null : Num::format($units, Num::QTY), 'updated_by' => $userId])->save();
            Audit::record('transport.charging.power.typed', $row, summary: __('charging.audit.power', ['month' => $month, 'amount' => Money::show($paisa)], 'bn'), changes: Audit::compare($old, $row->only(['amount_paisa', 'units'])), business: $business);
        });
    }

    public static function typed(Business $business, string $month): ?ChargingPowerBill
    {
        return ChargingPowerBill::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('month_on', Months::first($month))->first();
    }

    // ------------------------------------------------------------------ steps

    /** Units and estimates by the month of the reading. @param list<string> $meters @param array{0: string, 1: string} $range @return array<string, array{units: int, estimate: ?int, from: ?string, to: string}> */
    private static function readings(array $meters, array $range): array
    {
        if ($meters === []) {
            return [];
        }

        $rows = MeterReading::query()->withoutGlobalScope('business')->whereIn('meter_id', $meters)->where('entry_kind', MeterReading::READING)->where('reading_on', '<=', $range[1])->orderBy('meter_id')->orderBy('reading_on')->get(['meter_id', 'reading_on', 'units_used', 'estimate_paisa']);
        [$out, $before] = [[], []];

        foreach ($rows as $row) {
            $day = $row->reading_on->toDateString();
            $since = $before[$row->meter_id] ?? null;
            $before[$row->meter_id] = $day;

            if ($day < $range[0] || $row->units_used === null) {
                continue;
            }

            $month = substr($day, 0, 7);
            $out[$month] ??= ['units' => 0, 'estimate' => null, 'from' => $since, 'to' => $day];
            $out[$month]['units'] += Num::parse((string) $row->units_used, Num::QTY);
            $row->estimate_paisa === null || $out[$month]['estimate'] = (int) $out[$month]['estimate'] + (int) $row->estimate_paisa;
            $out[$month]['to'] = max($out[$month]['to'], $day);
        }

        return $out;
    }

    /**
     * @param  array{0: string, 1: string}  $range
     * @param  array<string, array{units: int, estimate: ?int, from: ?string, to: string}>  $read
     * @return array{sum: array<string, array{0: int, 1: string}>, typed: array<string, array{units: ?int}>} sum: month => [paisa, typed|bill|recharge|estimate]
     */
    private static function bills(Business $business, ?Meter $meter, array $range, array $read): array
    {
        [$sum, $typed] = [[], []];

        foreach ($read as $month => $row) {
            $row['estimate'] === null || $sum[$month] = [$row['estimate'], 'estimate'];
        }

        if ($meter?->isPrepaid()) {
            $recharges = MeterReading::query()->withoutGlobalScope('business')->where('meter_id', $meter->getKey())->where('entry_kind', MeterReading::RECHARGE)->whereBetween('reading_on', $range)
                ->whereExists(fn ($q) => $q->selectRaw('1')->from('vouchers')->whereColumn('vouchers.id', 'meter_readings.voucher_id')->where('vouchers.status', 'posted'))->toBase()
                ->selectRaw("to_char(reading_on, 'YYYY-MM') as month, sum(amount_paisa) as paisa")->groupByRaw("to_char(reading_on, 'YYYY-MM')")->pluck('paisa', 'month');

            foreach ($recharges as $month => $paisa) {
                $sum[$month] = [(int) $paisa, 'recharge'];
            }
        } elseif ($meter?->recurring_bill_id !== null) {
            $runs = RecurringBillRun::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('recurring_bill_id', $meter->recurring_bill_id)->where('status', '!=', RecurringBillRun::SKIPPED)->whereNotNull('amount_paisa')->whereBetween('bill_date', $range)->toBase()
                ->selectRaw("to_char(bill_date, 'YYYY-MM') as month, sum(amount_paisa) as paisa")->groupByRaw("to_char(bill_date, 'YYYY-MM')")->pluck('paisa', 'month');

            foreach ($runs as $month => $paisa) {
                $sum[$month] = [(int) $paisa, 'bill'];
            }
        }

        foreach (ChargingPowerBill::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereBetween('month_on', $range)->get() as $row) {
            $month = $row->month_on->format('Y-m');
            $sum[$month] = [$row->amount_paisa, 'typed'];
            $typed[$month] = ['units' => $row->units === null ? null : Num::parse((string) $row->units, Num::QTY)];
        }

        return ['sum' => $sum, 'typed' => $typed];
    }

    /** What was charged, and the income of nights and of bills of the month. @param array{0: string, 1: string} $range @return array<string, array{units: int, charges: int, unread: int, income: int}> */
    private static function sold(Business $business, array $range): array
    {
        $out = ChargingLog::query()->withoutGlobalScope('business')->standing()->where('business_id', $business->getKey())->whereBetween('night_on', $range)->toBase()
            ->selectRaw("to_char(night_on, 'YYYY-MM') as month, coalesce(sum(units), 0) as units, count(*) filter (where state = ?) as charges, count(*) filter (where state = ? and units is null) as unread, sum(amount_paisa) as income", [ChargingLog::CHARGED, ChargingLog::CHARGED])
            ->groupByRaw("to_char(night_on, 'YYYY-MM')")->get()->mapWithKeys(fn ($r) => [$r->month => ['units' => Num::parse((string) $r->units, Num::QTY), 'charges' => (int) $r->charges, 'unread' => (int) $r->unread, 'income' => (int) $r->income]])->all();
        $bills = ChargingBill::query()->withoutGlobalScope('business')->standing()->where('business_id', $business->getKey())->whereBetween('month_on', $range)->toBase()
            ->selectRaw("to_char(month_on, 'YYYY-MM') as month, sum(amount_paisa) as paisa")->groupByRaw("to_char(month_on, 'YYYY-MM')")->pluck('paisa', 'month');

        foreach ($bills as $month => $paisa) {
            $out[$month] ??= ['units' => 0, 'charges' => 0, 'unread' => 0, 'income' => 0];
            $out[$month]['income'] += (int) $paisa;
        }

        return $out;
    }
}
