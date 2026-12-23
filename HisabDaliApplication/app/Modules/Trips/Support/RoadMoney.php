<?php

namespace App\Modules\Trips\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Ledger\Support\Money;
use App\Modules\PettyCash\Support\StaffCash;
use App\Modules\Trips\Models\Trip;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M39.04 Money the driver takes along for the road, and what became of it.
 * It is the cash advance of staff (PettyCash, account 1130 by party) with
 * the trip and the vehicle on it, so nothing of it is a cost before it is
 * spent, and the page "cash with staff" shows the driver too.
 *
 *     RoadMoney::give($trip, ['amount' => 500000, 'account_id' => …, 'day' => …, 'key' => …], $userId)
 *     RoadMoney::settle($trip, $costs, ['returned' => 40000, 'account_id' => …, …], $userId)
 *
 * One form settles all open advances of the trip, the oldest first. What was
 * spent goes to the costs of the trip. Spent more than he had: the rest is
 * paid to him from the account chosen. Spent less and not brought back: it
 * stays with him, for a later form. Added by hand (batch 24).
 */
final class RoadMoney
{
    /** @param array{amount: int, account_id: string, day: string, key: string} $data @throws TripException state, no_driver, form */
    public static function give(Trip $trip, array $data, string $userId): Voucher
    {
        if (! Str::isUuid($data['key']) || $data['amount'] <= 0) {
            throw new TripException('form', [], 'road_amount');
        }

        return DB::transaction(function () use ($trip, $data, $userId) {
            $row = Trips::in($trip, Trip::PLANNED, Trip::ACTIVE);
            $party = $row->driver?->party_id ?? throw new TripException('no_driver', [], 'road_amount');

            return StaffCash::advance(Business::query()->findOrFail($row->business_id), [
                'party_id' => (string) $party, 'amount_paisa' => $data['amount'], 'from_account_id' => $data['account_id'], 'given_on' => $data['day'],
                'purpose' => __('trips.road.purpose', ['trip' => $row->operation->code], 'bn'), 'client_uuid' => strtolower($data['key']), 'operation_id' => (string) $row->getKey(), 'asset_id' => (string) $row->asset_id,
            ], $userId);
        });
    }

    /**
     * @param  array<string, array{amount: int, note: ?string}>  $costs  by TripSettings::COSTS
     * @param  array{day: string, returned: int, account_id: ?string, key: string}  $data
     * @return array{spent: int, returned: int, extra: int, left: int} extra = paid to the driver, left = still with him
     *
     * @throws TripException road_none, no_costs, road_back, road_account, form
     */
    public static function settle(Trip $trip, array $costs, array $data, string $userId): array
    {
        if (! Str::isUuid($data['key'])) {
            throw new TripException('form');
        }

        return DB::transaction(function () use ($trip, $costs, $data, $userId) {
            $row = Trips::lock($trip);
            $key = strtolower($data['key']);

            if (Voucher::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('client_uuid', $key)->exists()) {
                return ['spent' => 0, 'returned' => 0, 'extra' => 0, 'left' => self::left($row)];
            }

            $open = self::open($row);
            $have = (int) $open->sum('open_paisa');

            if ($have <= 0) {
                throw new TripException('road_none', [], 'settle');
            }

            $lines = TripCosts::lines(Business::query()->findOrFail($row->business_id), $costs);
            $spent = array_sum(array_column($lines, 'amount_paisa'));
            $returned = $data['returned'];

            if ($spent + $returned <= 0) {
                throw new TripException('no_costs', [], 'settle');
            }

            if ($returned > max(0, $have - $spent)) {
                throw new TripException('road_back', ['amount' => Money::show(max(0, $have - $spent))], 'returned');
            }

            $extra = max(0, $spent - $have);

            if ($returned + $extra > 0 && blank($data['account_id'] ?? null)) {
                throw new TripException('road_account', [], 'settle_account_id');
            }

            $back = $returned;
            $last = $open->count() - 1;

            foreach ($open->values() as $i => $advance) {
                // The last one takes everything that is left over.
                [$part, $lines] = self::take($lines, $i === $last ? PHP_INT_MAX : (int) $advance->open_paisa);
                $used = array_sum(array_column($part, 'amount_paisa'));
                $bring = min($back, max(0, (int) $advance->open_paisa - $used));

                if ($used + $bring === 0) {
                    break;
                }

                StaffCash::settle($advance, [
                    'lines' => array_map(fn (array $l) => ['account_id' => $l['account_id'], 'amount_paisa' => $l['amount_paisa'], 'note' => $l['description']], $part),
                    'returned_paisa' => $bring, 'extra_paisa' => max(0, $used - (int) $advance->open_paisa), 'return_account_id' => $data['account_id'] ?? null, 'settled_on' => $data['day'],
                    'note' => $row->operation->code, 'client_uuid' => $i === 0 ? $key : null,
                ], $userId);
                $back -= $bring;
            }

            return ['spent' => $spent, 'returned' => $returned, 'extra' => $extra, 'left' => self::left($row)];
        });
    }

    /** Advances of the trip with money still with the driver, oldest first, each with open_paisa. @return Collection<int, Voucher> */
    public static function open(Trip $trip): Collection
    {
        return self::all($trip)->filter(fn (Voucher $v) => $v->open_paisa > 0)->values();
    }

    /** All that were given and not taken back, each with open_paisa. @return Collection<int, Voucher> */
    public static function all(Trip $trip): Collection
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $trip->business_id)->where('operation_id', $trip->getKey())->where('voucher_type', 'staff_advance')->where('status', Voucher::POSTED)
            ->with('party')->orderBy('voucher_date')->orderBy('created_at')->orderBy('number')->get()->each(fn (Voucher $v) => $v->setAttribute('open_paisa', StaffCash::advanceOpen($v)));
    }

    public static function left(Trip $trip): int
    {
        return (int) self::open($trip)->sum('open_paisa');
    }

    /**
     * Lines worth at most so much, and the rest; a line that does not fit is cut in two.
     *
     * @param  list<array{account_id: string, amount_paisa: int, description: string}>  $lines
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private static function take(array $lines, int $most): array
    {
        $part = [];

        while ($lines !== [] && $most > 0) {
            $line = array_shift($lines);
            $now = min($most, $line['amount_paisa']);
            $part[] = ['amount_paisa' => $now] + $line;
            $most -= $now;

            if ($now < $line['amount_paisa']) {
                array_unshift($lines, ['amount_paisa' => $line['amount_paisa'] - $now] + $line);
            }
        }

        return [$part, $lines];
    }
}
