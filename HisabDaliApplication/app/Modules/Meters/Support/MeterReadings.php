<?php

namespace App\Modules\Meters\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\Meters\Models\Meter;
use App\Modules\Meters\Models\MeterReading;
use App\Modules\RecurringBills\Models\RecurringBill;
use App\Modules\RecurringBills\Models\RecurringBillRun;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M13.14 Meter readings and prepaid recharges (SRS R1 Part 7 §7.5). Added
 * by hand. The one way readings and recharges are made:
 *
 *     $check = MeterReadings::preview($meter, '2027-01-10', 12445000, false); // units, estimate, problems
 *     [$reading, $warnings] = MeterReadings::record($business, $meter, $data, $userId);
 *     $reading = MeterReadings::recharge($business, $meter, $data, $userId);
 *     MeterReadings::delete($reading, $userId);                               // the newest reading only
 *
 *  - BR-M13.14-01 units = this reading − the previous one (this reading
 *    alone when meter_reset); estimate = round₂(units × price) + fixed
 *    charge, plus VAT. Stored on the row, so a later price change leaves
 *    the history alone. Sub-meter units are compared with the main meter's
 *    units of the same period (MSG-M13.14-02, a warning only).
 *  - BR-M13.14-02 units above 3 × the average of the last three periods
 *    need the "ঠিক আছে" tick (MSG-M13.14-01).
 *  - BR-M13.14-03 a reading posts nothing. With a linked variable M13.13
 *    bill the estimate becomes that bill's amount suggestion: the open run
 *    that has no amount yet gets meta.estimated_paisa, and the template's
 *    estimated_paisa (the suggestion of the next runs) is set too. A
 *    recharge posts an ordinary `expense` (EX) voucher through
 *    CategoryVouchers::record (Vouchers::create): Dr the bill's heading or
 *    5290 / Cr the payment account.
 */
final class MeterReadings
{
    /**
     * Work out a reading before it is saved.
     *
     * @return array{last: ?MeterReading, previous: ?int, units: ?int, estimate: ?int, average: ?int, unusual: bool, problem: ?string, problem_params: array<string, mixed>}
     */
    public static function preview(Meter $meter, string $date, int $valueMilli, bool $reset): array
    {
        $last = self::lastReading($meter);
        $previous = $last ? Num::parse((string) $last->reading_value, Num::QTY) : null;
        $problem = null;
        $params = [];

        if ($last && $date === $last->reading_on->toDateString()) {
            $problem = 'validation.unique';
            $params = ['attribute' => __('meter_readings.fields.reading_on')];
        } elseif ($last && $date < $last->reading_on->toDateString()) {
            $problem = 'meters.errors.before_last';
            $params = ['date' => Display::date($last->reading_on)];
        } elseif (! $reset && $previous !== null && $valueMilli < $previous) {
            $problem = 'meters.msg.reading_lower';
        }

        $units = $problem === null ? MeterMath::units($previous, $valueMilli, $reset) : null;
        $average = MeterMath::average(self::earlierUnits($meter));

        return [
            'last' => $last,
            'previous' => $previous,
            'units' => $units,
            'estimate' => MeterMath::estimate($units, $meter->unit_price !== null ? (string) $meter->unit_price : null, (int) $meter->fixed_charge_paisa, (string) $meter->vat_percent),
            'average' => $average,
            'unusual' => MeterMath::unusual($units, $average, (float) MeterSettings::get('unusual_factor')),
            'problem' => $problem,
            'problem_params' => $params,
        ];
    }

    /**
     * Save a reading. $data: reading_on, reading_value (thousandths),
     * meter_reset, confirm_unusual, client_uuid. Returns the reading and
     * the warnings to show (sub_over_main, bill_estimate).
     *
     * @return array{0: MeterReading, 1: array<string, mixed>}
     *
     * @throws MeterException
     */
    public static function record(Business $business, Meter $meter, array $data, ?string $userId): array
    {
        return DB::transaction(function () use ($business, $meter, $data, $userId) {
            $meter = self::lock($business, $meter);

            if (! $meter->active) {
                throw new MeterException('meters.errors.meter_off', [], 'meter_id');
            }

            $date = (string) $data['reading_on'];
            $value = (int) $data['reading_value'];
            $reset = (bool) ($data['meter_reset'] ?? false);
            $check = self::preview($meter, $date, $value, $reset);

            if ($check['problem'] !== null) {
                throw new MeterException($check['problem'], $check['problem_params'], $check['problem'] === 'validation.unique' ? 'reading_on' : 'reading_value');
            }

            if ($check['unusual'] && empty($data['confirm_unusual'])) {
                throw new MeterException('meters.msg.unusual', self::unusualParams($meter, $check), 'confirm_unusual');
            }

            $reading = new MeterReading;
            $reading->forceFill([
                'business_id' => $business->getKey(),
                'meter_id' => $meter->getKey(),
                'entry_kind' => MeterReading::READING,
                'reading_on' => $date,
                'reading_value' => Num::format($value, Num::QTY),
                'previous_value' => $check['previous'] !== null ? Num::format($check['previous'], Num::QTY) : null,
                'meter_reset' => $reset,
                'units_used' => $check['units'] !== null ? Num::format($check['units'], Num::QTY) : null,
                'estimate_paisa' => $check['estimate'],
                'meta' => array_filter([
                    'unit_price' => $meter->unit_price !== null ? (string) $meter->unit_price : null,
                    'fixed_charge_paisa' => (int) $meter->fixed_charge_paisa,
                    'vat_percent' => (string) $meter->vat_percent,
                    'average_units' => $check['average'] !== null ? Num::format($check['average'], Num::QTY) : null,
                    'unusual_confirmed' => $check['unusual'] ? true : null,
                ], fn ($v) => $v !== null),
                'created_by' => $userId,
            ]);
            if (! empty($data['client_uuid'])) {
                $reading->client_uuid = strtolower((string) $data['client_uuid']);
            }
            $reading->save();

            Audit::record('core.ledger.meter.read', $reading,
                summary: __('meters.audit.read', [
                    'name' => $meter->name,
                    'value' => Num::format($value, Num::QTY),
                    'units' => $check['units'] !== null ? Num::format($check['units'], Num::QTY) : '—',
                ], 'bn'),
                meta: array_filter(['units_used' => $reading->units_used, 'estimate_paisa' => $check['estimate'], 'unusual_confirmed' => $check['unusual'] ?: null]),
                business: $business);

            $warnings = [];
            $main = $meter->parent_meter_id ? Meter::withoutGlobalScope('business')->find($meter->parent_meter_id) : $meter;
            if ($main && ($sub = self::subCheck($main)) && $sub['over']) {
                $warnings['sub_over_main'] = $sub;
            }
            if ($check['estimate'] !== null && ($bill = self::suggestOnBill($meter, $reading))) {
                $warnings['bill_estimate'] = $bill;
            }

            return [$reading, $warnings];
        });
    }

    /**
     * A prepaid recharge. $data: amount_paisa, units_added (thousandths or
     * null), recharged_on, payment_account_id, token_no.
     *
     * @throws MeterException
     */
    public static function recharge(Business $business, Meter $meter, array $data, ?string $userId, string $origin = 'web'): MeterReading
    {
        return DB::transaction(function () use ($business, $meter, $data, $userId, $origin) {
            $meter = self::lock($business, $meter);

            if (! $meter->active || ! $meter->isPrepaid()) {
                throw new MeterException('meters.errors.not_prepaid', [], 'amount');
            }

            $amount = (int) $data['amount_paisa'];
            if ($amount <= 0) {
                throw new MeterException('meters.errors.amount', [], 'amount');
            }

            $accountId = self::rechargeAccountId($business, $meter);
            if ($accountId === null) {
                throw new MeterException('meters.errors.no_recharge_account', ['code' => (string) MeterSettings::get('recharge_account')], 'amount');
            }

            $token = ($data['token_no'] ?? '') !== '' ? (string) $data['token_no'] : null;
            $units = $data['units_added'] ?? null;

            $voucher = CategoryVouchers::record($business, 'expense', [
                'voucher_date' => (string) $data['recharged_on'],
                'party_id' => $meter->recurringBill?->party_id,
                'receipt_no' => $token,
                'notes' => __('meters.recharge_note', ['name' => $meter->name], 'bn'),
                'lines' => [['account_id' => $accountId, 'amount_paisa' => $amount, 'description' => mb_substr(__('meters.recharge_line', ['name' => $meter->name], 'bn'), 0, 200)]],
                'payments' => [['account_id' => (string) $data['payment_account_id'], 'amount_paisa' => $amount]],
            ], $userId, $origin);

            // The voucher's meter dimension (SRS "Voucher dimension").
            $meta = (array) $voucher->meta;
            $meta['meter_id'] = (string) $meter->getKey();
            if ($token !== null) {
                $meta['token_no'] = $token;
            }
            $voucher->forceFill(['meta' => $meta])->save();

            $row = new MeterReading;
            $row->forceFill([
                'business_id' => $business->getKey(),
                'meter_id' => $meter->getKey(),
                'entry_kind' => MeterReading::RECHARGE,
                'reading_on' => (string) $data['recharged_on'],
                'units_added' => $units !== null ? Num::format((int) $units, Num::QTY) : null,
                'amount_paisa' => $amount,
                'token_no' => $token,
                'voucher_id' => $voucher->getKey(),
                'created_by' => $userId,
            ]);
            if (! empty($data['client_uuid'])) {
                $row->client_uuid = strtolower((string) $data['client_uuid']);
            }
            $row->save();

            Audit::record('core.ledger.meter.recharged', $row,
                summary: __('meters.audit.recharged', ['name' => $meter->name, 'amount' => Money::show($amount), 'number' => $voucher->number], 'bn'),
                meta: ['voucher_id' => $voucher->getKey(), 'amount_paisa' => $amount],
                business: $business);

            return $row;
        });
    }

    /** Delete the newest reading of its meter (a typing mistake). Recharges are reversed on their voucher instead. */
    public static function delete(MeterReading $reading, ?string $userId): void
    {
        DB::transaction(function () use ($reading) {
            $meter = Meter::withoutGlobalScope('business')->whereKey($reading->meter_id)->lockForUpdate()->firstOrFail();
            $last = self::lastReading($meter);

            if ($reading->isRecharge() || ! $last || (string) $last->getKey() !== (string) $reading->getKey()) {
                throw new MeterException('meters.errors.only_last', [], 'reading');
            }

            // Batch 34 (M55.04): its units stand on the bill of a tenant, and would be charged a second time.
            if (\App\Modules\RentBills\Support\RentBills::holdsReading((string) $reading->business_id, (string) $reading->getKey())) {
                throw new MeterException('rent_charges.errors.reading_billed', [], 'reading');
            }

            $label = $reading->reading_on->toDateString();
            Audit::record('core.ledger.meter.reading_deleted', $reading,
                summary: __('meters.audit.deleted', ['name' => $meter->name, 'date' => $label, 'value' => (string) $reading->reading_value], 'bn'),
                changes: ['before' => $reading->only(['reading_on', 'reading_value', 'meter_reset', 'units_used', 'estimate_paisa'])],
                business: $meter->business_id);

            $reading->delete();
        });
    }

    /**
     * MSG-M13.14-02: the units of a main meter's newest period against the
     * sum of its sub-meters' units read in the same period
     * (after the main meter's previous reading, up to its newest).
     *
     * @return array{main: int, subs: int, over: bool, from: ?string, to: string}|null
     */
    public static function subCheck(Meter $main): ?array
    {
        $rows = MeterReading::withoutGlobalScope('business')->where('meter_id', $main->getKey())
            ->where('entry_kind', MeterReading::READING)->orderByDesc('reading_on')->limit(2)->get();
        $latest = $rows->first();

        if (! $latest || $latest->units_used === null) {
            return null;
        }

        $subIds = Meter::withoutGlobalScope('business')->where('parent_meter_id', $main->getKey())->pluck('id');
        if ($subIds->isEmpty()) {
            return null;
        }

        $from = $rows->get(1)?->reading_on?->toDateString();
        $to = $latest->reading_on->toDateString();

        $subs = MeterReading::withoutGlobalScope('business')->whereIn('meter_id', $subIds)
            ->where('entry_kind', MeterReading::READING)->whereNotNull('units_used')
            ->when($from, fn ($q) => $q->where('reading_on', '>', $from))
            ->where('reading_on', '<=', $to)->pluck('units_used')
            ->sum(fn ($u) => Num::parse((string) $u, Num::QTY));

        $mainUnits = Num::parse((string) $latest->units_used, Num::QTY);

        return ['main' => $mainUnits, 'subs' => (int) $subs, 'over' => $subs > $mainUnits, 'from' => $from, 'to' => $to];
    }

    /** id of the heading a recharge posts to: the linked bill's heading, else 5290 (BR-M13.14-03). */
    public static function rechargeAccountId(Business $business, Meter $meter): ?string
    {
        $base = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('status', Account::ACTIVE)->where('account_type', 'expense')->where('is_category', true);

        $bill = $meter->recurringBill;
        if ($bill && $bill->expense_account_id && (clone $base)->whereKey($bill->expense_account_id)->exists()) {
            return (string) $bill->expense_account_id;
        }

        $id = (clone $base)->where('code', (string) MeterSettings::get('recharge_account'))->value('id');

        return $id ? (string) $id : null;
    }

    /** The values of MSG-M13.14-01 in display form. */
    public static function unusualParams(Meter $meter, array $check): array
    {
        return [
            'units' => Display::quantity(Num::format((int) $check['units'], Num::QTY)),
            'avg' => Display::quantity(Num::format((int) $check['average'], Num::QTY)),
        ];
    }

    private static function lastReading(Meter $meter): ?MeterReading
    {
        return MeterReading::withoutGlobalScope('business')->where('meter_id', $meter->getKey())
            ->where('entry_kind', MeterReading::READING)->orderByDesc('reading_on')->first();
    }

    /** @return list<int> units (thousandths) of the last periods, newest first */
    private static function earlierUnits(Meter $meter): array
    {
        return MeterReading::withoutGlobalScope('business')->where('meter_id', $meter->getKey())
            ->where('entry_kind', MeterReading::READING)->whereNotNull('units_used')
            ->orderByDesc('reading_on')->limit((int) MeterSettings::get('unusual_periods'))
            ->pluck('units_used')->map(fn ($u) => Num::parse((string) $u, Num::QTY))->all();
    }

    /**
     * Give the estimate to the linked variable bill as its amount suggestion.
     *
     * @return array{bill: string, run: ?string, estimate: int}|null
     */
    private static function suggestOnBill(Meter $meter, MeterReading $reading): ?array
    {
        $estimate = (int) $reading->estimate_paisa;
        if (! $meter->recurring_bill_id || $estimate <= 0) {
            return null;
        }

        $bill = RecurringBill::withoutGlobalScope('business')->whereKey($meter->recurring_bill_id)
            ->where('active', true)->where('amount_kind', 'variable')->lockForUpdate()->first();
        if (! $bill) {
            return null;
        }

        $run = RecurringBillRun::withoutGlobalScope('business')->where('recurring_bill_id', $bill->getKey())
            ->open()->whereNull('amount_paisa')->orderBy('bill_date')->lockForUpdate()->first();

        if ($run) {
            $meta = (array) $run->meta;
            $meta['estimated_paisa'] = $estimate;
            $meta['meter_reading_id'] = (string) $reading->getKey();
            $run->forceFill(['meta' => $meta])->save();
        }

        $old = $bill->estimated_paisa;
        $bill->forceFill(['estimated_paisa' => $estimate])->save();

        Audit::record('core.ledger.meter.bill_estimate', $bill,
            summary: __('meters.audit.bill_estimate', ['bill' => $bill->name, 'amount' => Money::show($estimate)], 'bn'),
            changes: ['estimated_paisa' => ['old' => $old, 'new' => $estimate]],
            meta: array_filter(['meter_reading_id' => (string) $reading->getKey(), 'run_id' => $run ? (string) $run->getKey() : null]),
            business: $bill->business_id);

        return ['bill' => $bill->name, 'run' => $run?->optionLabel(), 'estimate' => $estimate];
    }

    private static function lock(Business $business, Meter $meter): Meter
    {
        /** @var Meter $locked */
        $locked = Meter::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->whereKey($meter->getKey())->lockForUpdate()->firstOrFail();

        return $locked;
    }
}
