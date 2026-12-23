<?php

namespace App\Modules\LaundryTrips\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\LaundryBills\Models\LaundryBill;
use App\Modules\LaundryBills\Support\Bills;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryTrips\Models\LaundryTrip;
use App\Modules\LaundryTrips\Models\LaundryTripReceipt;
use App\Modules\Ledger\Support\Money;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M43.04 Money that was taken at the door. Until the counter presses "টাকা
 * বুঝে নিলাম" it is with the person who went, and nothing of it is in the
 * books. That press makes the bill (or a collection against it) through
 * LaundryBills in the same transaction. A difference between what was noted
 * and what was handed in stays on the list until somebody writes how it was
 * settled. Added by hand (batch 27).
 */
final class TripMoney
{
    /** Trips the counter still has to look at: money not handed in or not settled, or clothes brought without a bill. @return Builder<LaundryTrip> */
    public static function open(Business $business): Builder
    {
        return Trips::query($business)->where('kind', LaundryTrip::BRING)->where('state', LaundryTrip::DONE)
            ->where(fn ($q) => $q->where('open_money', true)->orWhereHas('order', fn ($o) => $o->whereNull('bill_id')->where('total_paisa', '>', 0)->where('state', '!=', LaundryOrder::CANCELLED)));
    }

    /**
     * By person: what is still in hand. Amounts below 0 (the counter got more than was noted) stand beside, they are not taken off.
     *
     * @return list<array{who: string, name: ?string, hand: int, trips: Collection<int, LaundryTrip>}>
     */
    public static function people(Business $business): array
    {
        $trips = self::open($business)->with(['order.operation', 'receipts'])->orderBy('done_at')->limit(500)->get();

        return $trips->groupBy(fn (LaundryTrip $t) => $t->who() === '' && $t->worker_name !== null ? 'n:'.$t->worker_name : $t->who())
            ->map(fn (Collection $of, string $who) => ['who' => $who, 'name' => $of->last()->worker_name, 'hand' => (int) $of->where('open_money', true)->sum(fn (LaundryTrip $t) => max(0, $t->inHand())), 'trips' => $of->values()])
            ->sortBy(fn (array $p) => (string) $p['name'])->values()->all();
    }

    /** Still with this person. "p:…" or "m:…" */
    public static function hand(Business $business, string $who): int
    {
        return (int) Trips::query($business)->where('open_money', true)->where(str_starts_with($who, 'p:') ? 'worker_id' : 'membership_id', substr($who, 2))->get()->sum(fn (LaundryTrip $t) => max(0, $t->inHand()));
    }

    /**
     * The counter takes the money (0: nothing was given, only the bill is made). What a customer without an account leaves
     * unpaid needs a name and a mobile: they come from the trip.
     *
     * @param  array<string, mixed>  $data  override_reason, new_name, new_mobile
     * @return array{trip: LaundryTrip, made: LaundryBill|Voucher|null}
     *
     * @throws TripException state, nothing_open|\App\Modules\LaundryBills\Support\BillException|\Throwable
     */
    public static function receive(LaundryTrip $trip, int $paisa, ?string $accountId, string $key, string $userId, array $data = []): array
    {
        return DB::transaction(function () use ($trip, $paisa, $accountId, $key, $userId, $data) {
            [$row, $order] = self::locked($trip);
            $before = $row->receipts()->where('form_key', $key)->first();

            if ($before !== null) {
                return ['trip' => $row, 'made' => $before->voucher];
            }

            $billed = $order->isBilled();

            if ($paisa === 0 && $billed) {
                throw new TripException('nothing_open', [], 'amount');
            }

            $due = Bills::figures($order)['due'];

            // More than the order costs belongs to the customer: that is settled with them, not booked by itself.
            if ($paisa > $due) {
                throw new TripException($due === 0 ? 'nothing_due' : 'too_much', ['due' => Money::show($due), 'number' => $order->number()], 'amount');
            }

            $payments = $paisa === 0 ? [] : [['account_id' => $accountId, 'amount' => Money::toTaka($paisa)]];
            $made = Bills::take($order, $payments, $userId, array_filter(['new_name' => $data['new_name'] ?? $row->customer_name, 'new_mobile' => $data['new_mobile'] ?? $row->mobile, 'override_reason' => $data['override_reason'] ?? null], filled(...)) + ['form_key' => $key, 'auto_pay' => false]);
            $voucherId = $made instanceof LaundryBill ? $made->voucher_id : $made?->getKey();
            (new LaundryTripReceipt)->forceFill(['trip_id' => $row->getKey(), 'business_id' => $row->business_id, 'amount_paisa' => $paisa, 'voucher_id' => $voucherId, 'form_key' => $key, 'received_at' => now(), 'received_by' => $userId])->save();
            $received = $row->received_paisa + $paisa;
            $row->forceFill(['received_paisa' => $received, 'open_money' => $row->taken_paisa !== $received && $row->settled_at === null])->save();
            Audit::record('service.laundry.trip.received', $row, summary: __('laundry_trips.audit.received', ['no' => $row->no, 'sum' => Money::toTaka($paisa)], 'bn'), business: (string) $row->business_id);

            return ['trip' => $row, 'made' => $made];
        });
    }

    /**
     * What was noted and what came in are not the same, and it is clear why: the difference goes from the list. The books
     * are not touched: the order shows what the customer still owes.
     *
     * @throws TripException nothing_open, why
     */
    public static function settle(LaundryTrip $trip, string $note, string $userId): LaundryTrip
    {
        return DB::transaction(function () use ($trip, $note, $userId) {
            [$row] = self::locked($trip);
            $note = trim($note);

            if (! $row->open_money) {
                throw new TripException('nothing_open', [], 'settle_note');
            }

            if (mb_strlen($note) < 3) {
                throw new TripException('why', [], 'settle_note');
            }

            $row->forceFill(['open_money' => false, 'settle_note' => mb_substr($note, 0, 200), 'settled_at' => now(), 'settled_by' => $userId])->save();
            Audit::record('service.laundry.trip.settled', $row, summary: __('laundry_trips.audit.settled', ['no' => $row->no], 'bn'), meta: ['noted' => Money::toTaka($row->taken_paisa), 'received' => Money::toTaka($row->received_paisa), 'reason' => $row->settle_note], business: (string) $row->business_id);

            return $row;
        });
    }

    /** Short or over, in plain words; "" when both are the same or nothing came in yet. */
    public static function gap(LaundryTrip $trip): string
    {
        $hand = $trip->inHand();

        return $hand === 0 || $trip->received_paisa === 0 ? '' : (string) __($hand > 0 ? 'laundry_trips.money.less' : 'laundry_trips.money.more', ['sum' => Money::show(abs($hand)), 'taken' => Money::show($trip->taken_paisa)]);
    }

    /** The order, then the trip. @return array{0: LaundryTrip, 1: LaundryOrder} */
    private static function locked(LaundryTrip $trip): array
    {
        $order = LaundryOrder::query()->withoutGlobalScope('business')->whereKey($trip->order_id)->lockForUpdate()->first();
        $row = LaundryTrip::query()->withoutGlobalScope('business')->whereKey($trip->getKey())->lockForUpdate()->firstOrFail();

        if ($order === null || $row->isFetch() || $row->state !== LaundryTrip::DONE) {
            throw new TripException('state', ['number' => $row->number(), 'state' => __('laundry_trips.states.'.$row->state)], 'amount');
        }

        return [$row, $order];
    }
}
