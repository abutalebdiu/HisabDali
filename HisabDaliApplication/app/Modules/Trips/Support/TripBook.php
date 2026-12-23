<?php

namespace App\Modules\Trips\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Trips\Models\Trip;
use App\Modules\Trips\Models\TripEntry;
use App\Modules\Trips\Models\TripLoad;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

/**
 * M39.04 The only writer of trip_entries: the freight of a load, money of
 * its customer in and out, less paid than agreed, and the fares of a bus.
 * Each is a voucher of its own and one row that says which load it is for.
 *
 *  - The trip is locked first, so a freight is written once however often
 *    the button is pressed, and nobody takes more than is owed.
 *  - Money before the freight is in the books is an advance: at most what
 *    the load may come to.
 *  - A mistake is taken back with a reason (reverse), never changed.
 *
 * Added by hand (batch 24).
 */
final class TripBook
{
    /** Types a trip's own page may take back. */
    public const OWN = ['trip_freight', 'trip_receipt', 'trip_reduction', 'expense', 'staff_advance', 'staff_settlement'];

    /** The freight of every load that is not in the books; the caller holds the lock. @throws TripException load_weight */
    public static function freights(Trip $row, string $day, string $userId): int
    {
        $loads = $row->loads()->with('party')->get();
        $money = TripMoney::ofLoads($loads->map(fn (TripLoad $l) => (string) $l->getKey())->all());
        $count = 0;

        foreach ($loads as $load) {
            if (! $money[(string) $load->getKey()]['posted']) {
                self::write($row, $load, $day, 0, null, null, $userId);
                $count++;
            }
        }

        return $count;
    }

    /**
     * The freight of one load, before the trip is over; what is paid at once may come with it.
     *
     * @throws TripException state, posted, load_weight, paid_more
     */
    public static function freight(Trip $trip, TripLoad $load, string $day, int $paid, ?string $accountId, ?string $key, string $userId): TripEntry
    {
        return DB::transaction(function () use ($trip, $load, $day, $paid, $accountId, $key, $userId) {
            $row = Trips::in($trip, Trip::ACTIVE, Trip::COMPLETED);

            if ($before = self::before($row, $key)) {
                return $before;
            }

            $load = Loads::fresh($row, $load);

            if (TripMoney::ofLoads([(string) $load->getKey()])[(string) $load->getKey()]['posted']) {
                throw new TripException('posted', [], 'load');
            }

            return self::write($row, $load, $day, $paid, $accountId, $key, $userId);
        });
    }

    /** Money of the customer: an advance, or what is owed. @throws TripException state, amount, take_more */
    public static function receive(Trip $trip, TripLoad $load, string $day, int $amount, string $accountId, string $key, string $userId): TripEntry
    {
        return DB::transaction(function () use ($trip, $load, $day, $amount, $accountId, $key, $userId) {
            $row = Trips::in($trip, Trip::PLANNED, Trip::ACTIVE, Trip::COMPLETED);

            if ($before = self::before($row, $key)) {
                return $before;
            }

            $load = Loads::fresh($row, $load);
            $money = TripMoney::ofLoads([(string) $load->getKey()])[(string) $load->getKey()];
            $most = $money['posted'] ? $money['owed'] : (Freight::guess($load) === null ? null : Freight::guess($load) - $money['paid']);

            if ($most !== null && $amount > $most) {
                throw new TripException($most <= 0 ? 'nothing_owed' : 'take_more', ['amount' => Money::show(max(0, $most))], 'amount');
            }

            return self::move($row, $load, TripEntry::RECEIPT, $day, $amount, $accountId, $key, $userId);
        });
    }

    /** Paid too much, or the load is off: money goes back to the customer. @throws TripException amount, back_more */
    public static function refund(Trip $trip, TripLoad $load, string $day, int $amount, string $accountId, string $key, string $userId): TripEntry
    {
        return DB::transaction(function () use ($trip, $load, $day, $amount, $accountId, $key, $userId) {
            $row = Trips::lock($trip);

            if ($before = self::before($row, $key)) {
                return $before;
            }

            $load = Loads::fresh($row, $load);
            $most = -TripMoney::ofLoads([(string) $load->getKey()])[(string) $load->getKey()]['owed'];

            if ($amount > $most) {
                throw new TripException($most <= 0 ? 'nothing_back' : 'back_more', ['amount' => Money::show(max(0, $most))], 'amount');
            }

            return self::move($row, $load, TripEntry::REFUND, $day, $amount, $accountId, $key, $userId);
        });
    }

    /** Less is paid than was agreed. @throws TripException state, not_posted, reason, reduce_more */
    public static function reduce(Trip $trip, TripLoad $load, string $day, int $amount, string $reason, string $key, string $userId): TripEntry
    {
        $reason = trim($reason);

        if (mb_strlen($reason) < (int) TripSettings::get('reason_min')) {
            throw new TripException('reason', [], 'why');
        }

        return DB::transaction(function () use ($trip, $load, $day, $amount, $reason, $key, $userId) {
            $row = Trips::in($trip, Trip::ACTIVE, Trip::COMPLETED);

            if ($before = self::before($row, $key)) {
                return $before;
            }

            $load = Loads::fresh($row, $load);
            $money = TripMoney::ofLoads([(string) $load->getKey()])[(string) $load->getKey()];

            if (! $money['posted']) {
                throw new TripException('not_posted', [], 'amount');
            }

            if ($amount > $money['freight'] - $money['reduced']) {
                throw new TripException('reduce_more', ['amount' => Money::show($money['freight'] - $money['reduced'])], 'amount');
            }

            $voucher = self::voucher($row, 'trip_reduction', $day, $load, $reason, [
                ['line_kind' => 'account', 'account_id' => (string) SystemAccounts::ensure((string) $row->business_id, TripSettings::REDUCTION)->getKey(), 'amount_paisa' => $amount],
            ], $userId);

            return self::row($row, $load, TripEntry::REDUCTION, $voucher, $key, $userId);
        });
    }

    /**
     * Fares of a bus, handed in at once: tickets x fare, or one sum.
     *
     * @param  array{day: string, label: ?string, tickets: ?int, fare: ?int, amount: ?int, account_id: string, key: string}  $data  sums in paisa
     *
     * @throws TripException state, kind_load, fare
     */
    public static function fare(Trip $trip, array $data, string $userId): TripEntry
    {
        return DB::transaction(function () use ($trip, $data, $userId) {
            $row = Trips::in($trip, Trip::ACTIVE, Trip::COMPLETED);

            if ($before = self::before($row, $data['key'])) {
                return $before;
            }

            if ($row->kind !== Trip::FARE) {
                throw new TripException('kind_load', [], 'fare');
            }

            $counted = ($data['tickets'] ?? 0) > 0 && ($data['fare'] ?? 0) > 0;
            $amount = $counted ? $data['tickets'] * $data['fare'] : (int) ($data['amount'] ?? 0);

            if ($amount <= 0) {
                throw new TripException('fare', [], 'fare_amount');
            }

            $voucher = self::voucher($row, 'trip_freight', $data['day'], null, $data['label'], [
                ['line_kind' => 'account', 'account_id' => self::income($row), 'amount_paisa' => $amount],
                ['line_kind' => 'payment', 'account_id' => $data['account_id'], 'amount_paisa' => $amount],
            ], $userId);

            return self::row($row, null, TripEntry::FARE, $voucher, $data['key'], $userId, ['label' => $data['label'], 'tickets' => $counted ? $data['tickets'] : null, 'fare_paisa' => $counted ? $data['fare'] : null]);
        });
    }

    /** Any voucher of the trip is taken back, with a reason. @throws TripException not_ours */
    public static function reverse(Trip $trip, Voucher $voucher, string $reason, string $userId): void
    {
        DB::transaction(function () use ($trip, $voucher, $reason, $userId) {
            $row = Trips::lock($trip);

            if ((string) $voucher->operation_id !== (string) $row->getKey() || ! in_array($voucher->voucher_type, self::OWN, true)) {
                throw new TripException('not_ours', [], 'reason');
            }

            Vouchers::reverse($voucher, $reason, $userId);
        });
    }

    /**
     * Money of one customer for several loads, the oldest freight first.
     *
     * @param  list<string>  $loadIds  whose freight is in the books
     * @return int how many loads it paid for
     *
     * @throws TripException nothing_owed, take_more
     */
    public static function spread(Business $business, string $partyId, array $loadIds, string $day, int $amount, string $accountId, string $key, string $userId): int
    {
        if (! Str::isUuid($key) || $amount <= 0) {
            throw new TripException('form', [], 'amount');
        }

        return DB::transaction(function () use ($business, $partyId, $loadIds, $day, $amount, $accountId, $key, $userId) {
            $loads = TripLoad::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $partyId)->whereIn('id', $loadIds)->with('trip')->get();
            // Always in one order, so two people cannot wait for each other.
            $trips = $loads->pluck('trip')->unique(fn (Trip $t) => $t->getKey())->sortBy(fn (Trip $t) => (string) $t->getKey())->mapWithKeys(fn (Trip $t) => [(string) $t->getKey() => Trips::lock($t)]);

            if (TripEntry::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', self::part($key, 0))->exists()) {
                return 0;
            }

            $money = TripMoney::ofLoads($loads->map(fn (TripLoad $l) => (string) $l->getKey())->all());
            $open = $loads->filter(fn (TripLoad $l) => $money[(string) $l->getKey()]['owed'] > 0)->sortBy(fn (TripLoad $l) => [$money[(string) $l->getKey()]['on'], (string) $l->getKey()])->values();
            $owed = (int) $open->sum(fn (TripLoad $l) => $money[(string) $l->getKey()]['owed']);

            if ($amount > $owed) {
                throw new TripException($owed === 0 ? 'nothing_owed' : 'take_more', ['amount' => Money::show($owed)], 'amount');
            }

            $left = $amount;
            $n = 0;

            foreach ($open as $load) {
                if ($left <= 0) {
                    break;
                }

                $part = min($left, $money[(string) $load->getKey()]['owed']);
                self::move($trips[(string) $load->operation_id], $load, TripEntry::RECEIPT, $day, $part, $accountId, self::part($key, $n), $userId);
                $left -= $part;
                $n++;
            }

            return $n;
        });
    }

    // ------------------------------------------------------------------ steps

    private static function write(Trip $row, TripLoad $load, string $day, int $paid, ?string $accountId, ?string $key, string $userId): TripEntry
    {
        $sum = Freight::of($load);

        if ($sum === null || $sum <= 0) {
            throw new TripException('load_weight', ['name' => (string) $load->party?->name, 'challan' => $load->challan_no], 'weights.'.$load->getKey());
        }

        // What was paid in advance already stands on 1100.
        $most = $sum - TripMoney::ofLoads([(string) $load->getKey()])[(string) $load->getKey()]['paid'];

        if ($paid > max(0, $most)) {
            throw new TripException('take_more', ['amount' => Money::show(max(0, $most))], 'paid');
        }

        $voucher = self::voucher($row, 'trip_freight', $day, $load, $load->challan_no.($load->goods === null ? '' : ', '.$load->goods), array_values(array_filter([
            ['line_kind' => 'account', 'account_id' => self::income($row), 'amount_paisa' => $sum],
            $paid > 0 ? ['line_kind' => 'payment', 'account_id' => $accountId, 'amount_paisa' => $paid] : null,
        ])), $userId);

        return self::row($row, $load, TripEntry::FREIGHT, $voucher, $key, $userId);
    }

    /** One payment line, in or out. */
    private static function move(Trip $row, TripLoad $load, string $kind, string $day, int $amount, string $accountId, string $key, string $userId): TripEntry
    {
        if ($amount <= 0) {
            throw new TripException('amount', [], 'amount');
        }

        $voucher = self::voucher($row, 'trip_receipt', $day, $load, $load->challan_no, [['line_kind' => 'payment', 'account_id' => $accountId, 'amount_paisa' => $amount]], $userId, ['kind' => $kind]);

        return self::row($row, $load, $kind, $voucher, $key, $userId);
    }

    /** @param list<array<string, mixed>> $lines @param array<string, mixed> $meta */
    private static function voucher(Trip $row, string $type, string $day, ?TripLoad $load, ?string $note, array $lines, string $userId, array $meta = []): Voucher
    {
        return Vouchers::create(Business::query()->findOrFail($row->business_id), $type, [
            'voucher_date' => $day, 'party_id' => $load?->party_id, 'operation_id' => $row->getKey(), 'asset_id' => $row->asset_id,
            'notes' => mb_substr($row->operation->code.(blank($note) ? '' : ': '.$note), 0, 200), 'meta' => $meta + array_filter(['load_id' => $load === null ? null : (string) $load->getKey()]),
        ], $lines, $userId);
    }

    /** @param array<string, mixed> $more */
    private static function row(Trip $row, ?TripLoad $load, string $kind, Voucher $voucher, ?string $key, string $userId, array $more = []): TripEntry
    {
        $entry = new TripEntry;
        $entry->forceFill($more + ['operation_id' => $row->getKey(), 'business_id' => $row->business_id, 'load_id' => $load?->getKey(), 'kind' => $kind, 'voucher_id' => $voucher->getKey(), 'form_key' => $key === null ? null : strtolower($key), 'created_by' => $userId])->save();

        return $entry->setRelation('voucher', $voucher);
    }

    /** The same form sent again. @throws TripException form */
    private static function before(Trip $row, ?string $key): ?TripEntry
    {
        if ($key === null) {
            return null;
        }

        if (! Str::isUuid($key)) {
            throw new TripException('form');
        }

        return TripEntry::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('form_key', strtolower($key))->with('voucher')->first();
    }

    private static function income(Trip $row): string
    {
        return (string) SystemAccounts::ensure((string) $row->business_id, TripSettings::INCOME)->getKey();
    }

    /** A key for each voucher of one form. */
    private static function part(string $key, int $n): string
    {
        return $n === 0 ? strtolower($key) : Uuid::uuid5(strtolower($key), (string) $n)->toString();
    }
}
