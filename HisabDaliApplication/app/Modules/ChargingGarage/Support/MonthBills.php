<?php

namespace App\Modules\ChargingGarage\Support;

use App\Models\Business;
use App\Modules\Budgets\Support\Months;
use App\Modules\ChargingGarage\Models\ChargingBill;
use App\Modules\ChargingGarage\Models\ChargingLog;
use App\Modules\ChargingGarage\Models\ChargingRate;
use App\Modules\ChargingGarage\Models\ChargingVehicle;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M40.04 The bills of customers who pay by the month: a list of proposals,
 * made into bills by one press, each a voucher of its own, once a month for a
 * vehicle. What is taken off for days it did not come is typed by a person.
 * The only writer of charging_bills but for ChargingKeeper. Added by hand
 * (batch 26).
 */
final class MonthBills
{
    /**
     * Vehicles that pay by the month and have no bill of it yet.
     *
     * @return list<array{vehicle: ChargingVehicle, price: ?int, nights: int, absent: int, since: ?string}>
     */
    public static function waiting(Business $business, string $month): array
    {
        [$first, $last] = [Months::first($month), Months::last($month)];
        $vehicles = self::query($business, $month)->with('party')->orderBy('name')->get();

        if ($vehicles->isEmpty()) {
            return [];
        }

        [$start, $end] = [Rates::book($business, $first), Rates::book($business, $last)];
        $nights = self::nights($business, $month);
        $pick = fn (array $book, ChargingVehicle $v) => Rates::pick($book, ChargingRate::MONTH, $v->kind, (string) $v->getKey());

        return $vehicles->map(fn (ChargingVehicle $v) => [
            'vehicle' => $v, 'price' => $pick($start, $v) ?? $pick($end, $v), 'nights' => $nights[(string) $v->getKey()]['came'] ?? 0, 'absent' => $nights[(string) $v->getKey()]['absent'] ?? 0,
            'since' => $v->since_on->toDateString() > $first ? $v->since_on->toDateString() : null,
        ])->values()->all();
    }

    public static function waitingCount(Business $business, string $month): int
    {
        return self::query($business, $month)->count();
    }

    /** Bills of a month that stand. @return Collection<int, ChargingBill> */
    public static function made(Business $business, string $month): Collection
    {
        return ChargingBill::query()->withoutGlobalScope('business')->standing()->where('business_id', $business->getKey())->where('month_on', Months::first($month))->with(['vehicle', 'party', 'voucher'])->get()->sortBy(fn (ChargingBill $b) => $b->vehicle->name)->values();
    }

    /**
     * Each bill on its own, so one that is wrong does not hold up the others.
     *
     * @param  array<string, array{price: ?int, less: int, reason: ?string}>  $rows  by id of the vehicle, in paisa
     * @return array{made: list<ChargingBill>, before: int, errors: array<string, array{0: string, 1: string}>} errors: id => [field, words]
     */
    public static function many(Business $business, string $month, string $day, array $rows, bool $paid, ?string $accountId, ?string $userId): array
    {
        $out = ['made' => [], 'before' => 0, 'errors' => []];
        $vehicles = ChargingVehicle::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', array_keys($rows))->get()->keyBy(fn ($v) => (string) $v->getKey());

        foreach ($rows as $id => $row) {
            if (($vehicle = $vehicles->get($id)) === null) {
                continue;
            }

            try {
                $bill = self::make($business, $vehicle, $month, $day, $row, $paid, $accountId, $userId);
                $bill === null ? $out['before']++ : $out['made'][] = $bill;
            } catch (ChargingException|VoucherException|PostingException $e) {
                $out['errors'][$id] = [$e instanceof ChargingException ? $e->field : 'price', Bill::words($e)];
            }
        }

        return $out;
    }

    /** It was written wrongly; the month can be billed again. @throws ChargingException|VoucherException|PostingException */
    public static function undo(ChargingBill $bill, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($bill, $reason, $userId) {
            GarageVehicles::lock($bill->vehicle);
            $row = ChargingBill::query()->withoutGlobalScope('business')->whereKey($bill->getKey())->lockForUpdate()->with(['voucher', 'vehicle'])->firstOrFail();

            if ($row->isUndone()) {
                throw new ChargingException('undone', [], 'reason');
            }

            if ($row->voucher?->isPosted()) {
                // ChargingKeeper marks the row.
                Vouchers::reverse($row->voucher, $reason, $userId);
            } else {
                $row->forceFill(['undone_at' => now(), 'undone_by' => $userId, 'undo_reason' => mb_substr($reason, 0, 250)])->save();
                Audit::record('transport.charging.month.undone', $row, summary: __('charging.audit.month_undone', ['name' => $row->vehicle->name, 'month' => self::inBangla($row->month())], 'bn'), meta: ['reason' => $reason], business: (string) $row->business_id);
            }
        });
        $bill->refresh();
    }

    // ------------------------------------------------------------------ steps

    /** @param array{price: ?int, less: int, reason: ?string} $row @return ?ChargingBill null = it was there already */
    private static function make(Business $business, ChargingVehicle $vehicle, string $month, string $day, array $row, bool $paid, ?string $accountId, ?string $userId): ?ChargingBill
    {
        return DB::transaction(function () use ($business, $vehicle, $month, $day, $row, $paid, $accountId, $userId) {
            $vehicle = GarageVehicles::lock($vehicle);
            $first = Months::first($month);

            if (ChargingBill::query()->withoutGlobalScope('business')->standing()->where('charging_vehicle_id', $vehicle->getKey())->where('month_on', $first)->exists()) {
                return null;
            }

            if ($vehicle->isOwn() || $month > Months::now() || $day > ChargingSettings::today() || $day < $first || ! self::query($business, $month)->whereKey($vehicle->getKey())->exists()) {
                throw new ChargingException('month', [], 'price');
            }

            $list = Rates::ofMonth($business, $vehicle, $first, Months::last($month));
            $price = $row['price'] ?? $list ?? throw new ChargingException('no_month_price', [], 'price');
            $less = $row['less'];
            $reason = trim((string) $row['reason']);

            if ($price <= 0) {
                throw new ChargingException('no_month_price', [], 'price');
            }
            if ($less > $price) {
                throw new ChargingException('less_more', ['amount' => Money::show($price)], 'less');
            }
            if (($less > 0 || ($list !== null && $price !== $list)) && mb_strlen($reason) < (int) ChargingSettings::get('reason_min')) {
                throw new ChargingException('month_reason', [], 'reason');
            }

            $nights = self::nights($business, $month)[(string) $vehicle->getKey()]['came'] ?? 0;
            $bill = new ChargingBill;
            $bill->forceFill(['business_id' => $business->getKey(), 'charging_vehicle_id' => $vehicle->getKey(), 'party_id' => $vehicle->party_id, 'month_on' => $first, 'nights' => $nights, 'price_paisa' => $price, 'less_paisa' => $less,
                'reason' => $reason === '' ? null : mb_substr($reason, 0, 200), 'amount_paisa' => $price - $less, 'created_by' => $userId])->save();
            $bill->setRelation('vehicle', $vehicle)->setRelation('party', $vehicle->party);
            $words = ['name' => $vehicle->name, 'month' => self::inBangla($month)];

            if ($bill->amount_paisa > 0) {
                $line = __('charging.lines.month', $words, 'bn').($less > 0 ? ' ('.__('charging.lines.less', ['price' => Money::show($price), 'less' => Money::show($less)], 'bn').')' : '');
                $voucher = Bill::write($business, (string) $vehicle->party_id, $day, [[$line, $bill->amount_paisa]], $paid ? $bill->amount_paisa : 0, $accountId, $vehicle->optionLabel(), ['charging_bill_id' => (string) $bill->getKey()], $userId);
                $bill->forceFill(['voucher_id' => $voucher->getKey()])->save();
                $bill->setRelation('voucher', $voucher);
            }
            if ($less > 0 || $bill->voucher_id === null || $price !== $list) {
                Audit::record('transport.charging.month.made', $bill, summary: __('charging.audit.month', $words, 'bn'), meta: array_filter(['price' => Money::toTaka($price), 'less' => Money::toTaka($less), 'reason' => $bill->reason]), business: $business);
            }

            return $bill;
        });
    }

    /** Vehicles of customers that pay by the month in this month (now, or in a night of it) and have no bill. */
    private static function query(Business $business, string $month): Builder
    {
        [$first, $last] = [Months::first($month), Months::last($month)];

        return ChargingVehicle::query()->withoutGlobalScope('business')->where('charging_vehicles.business_id', $business->getKey())->whereNotNull('charging_vehicles.party_id')
            ->where(fn ($q) => $q->where(fn ($now) => $now->where('bill_by', ChargingRate::MONTH)->where('since_on', '<=', $last)->where(fn ($l) => $l->whereNull('left_on')->orWhere('left_on', '>', $first)))
                ->orWhereExists(fn ($l) => $l->selectRaw('1')->from('charging_logs as g')->whereColumn('g.charging_vehicle_id', 'charging_vehicles.id')->whereNull('g.undone_at')->where('g.bill_by', ChargingLog::MONTH)->where('g.state', '!=', ChargingLog::ABSENT)->whereBetween('g.night_on', [$first, $last])))
            ->whereNotExists(fn ($b) => $b->selectRaw('1')->from('charging_bills as b')->whereColumn('b.charging_vehicle_id', 'charging_vehicles.id')->whereNull('b.undone_at')->where('b.month_on', $first));
    }

    /** @return array<string, array{came: int, absent: int}> by vehicle */
    private static function nights(Business $business, string $month): array
    {
        return ChargingLog::query()->withoutGlobalScope('business')->standing()->where('business_id', $business->getKey())->whereNotNull('charging_vehicle_id')->whereBetween('night_on', [Months::first($month), Months::last($month)])->toBase()
            ->selectRaw("charging_vehicle_id, count(distinct night_on) filter (where state <> 'absent') as came, count(distinct night_on) filter (where state = 'absent') as absent")->groupBy('charging_vehicle_id')->get()
            ->mapWithKeys(fn ($r) => [(string) $r->charging_vehicle_id => ['came' => (int) $r->came, 'absent' => (int) $r->absent]])->all();
    }

    /** The words of the books are Bangla, whoever writes. */
    private static function inBangla(string $month): string
    {
        $now = app()->getLocale();

        try {
            app()->setLocale('bn');

            return Months::label($month);
        } finally {
            app()->setLocale($now);
        }
    }
}
