<?php

namespace App\Modules\LaundryTrips\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryOrders\Models\LaundryPiece;
use App\Modules\LaundryOrders\Support\Orders;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Modules\LaundryPrices\Support\LaundryWords;
use App\Modules\LaundryTrips\Models\LaundryArea;
use App\Modules\LaundryTrips\Models\LaundryTrip;
use App\Modules\LaundryWork\Models\LaundryMove;
use App\Modules\LaundryWork\Support\Work;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M43.04 The only writer of laundry_trips: asked, on the way, done, nobody at
 * home, called off. What a trip costs goes to the order as its carry_paisa
 * (Orders::setCarry), as long as the order has no bill. Clothes handed over
 * at the door go through Work::give(); the money is TripMoney's.
 *
 * Locks: the order first, then the trip. Added by hand (batch 27).
 */
final class Trips
{
    /**
     * Somebody wants clothes fetched, or an order brought.
     *
     * @param  array<string, mixed>  $data  kind; order_id (bring), or party_id, or name and mobile (fetch); address, keep_address (write it down for the
     *                                      customer who has none); area_id; fee_paisa (null = by the area); day, from_time, to_time; who ("p:…", "m:…" or null); note; key
     *
     * @throws TripException
     */
    public static function ask(Business $business, array $data, string $userId): LaundryTrip
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            // One at a time in a business: the form and the running number.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['laundry.trip:'.$business->getKey()]);
            $key = is_string($data['key'] ?? null) && Str::isUuid($data['key']) ? $data['key'] : (string) Str::uuid();

            if (($before = self::query($business)->where('form_key', $key)->first()) !== null) {
                return $before;
            }

            $row = new LaundryTrip;
            $row->forceFill(['business_id' => $business->getKey(), 'kind' => ($data['kind'] ?? '') === LaundryTrip::BRING ? LaundryTrip::BRING : LaundryTrip::FETCH, 'form_key' => $key, 'created_by' => $userId]);
            $order = null;

            if (! $row->isFetch()) {
                $order = self::order($business, $data['order_id'] ?? null);
                $row->forceFill(['order_id' => $order->getKey(), 'party_id' => $order->party_id, 'customer_name' => $order->customer_name, 'mobile' => $order->mobile]);

                if (($other = self::query($business)->where('order_id', $order->getKey())->where('kind', LaundryTrip::BRING)->whereIn('state', LaundryTrip::OPEN)->first()) !== null) {
                    throw new TripException('one_bring', ['number' => $other->number()], 'order_id');
                }

                // Somebody who gave no mobile at the counter may give one for the way.
                $row->mobile === null && filled($data['mobile'] ?? null) && $row->forceFill(['mobile' => $data['mobile']]);
            } else {
                self::customer($business, $row, $data);
            }

            self::fill($business, $row, $data, $order);
            $row->forceFill(['no' => 1 + (int) self::query($business)->max('no'), 'sort' => 1 + (int) self::query($business)->where('day', $row->dayText())->max('sort')])->save();
            self::keepAddress($business, $row, $data);
            $order !== null && $row->fee_paisa > 0 && Orders::setCarry($order, $order->carry_paisa + $row->fee_paisa);
            Audit::record('service.laundry.trip.created', $row, summary: __('laundry_trips.audit.created', ['no' => $row->no, 'kind' => __('laundry_trips.kinds.'.$row->kind, [], 'bn')], 'bn'), business: $business);

            return $row;
        });
    }

    /** Another day, person, address or charge, while nobody was there yet. @param array<string, mixed> $data as ask(), without kind, order and key @throws TripException state */
    public static function change(LaundryTrip $trip, array $data): LaundryTrip
    {
        return self::within($trip, function (LaundryTrip $row, Business $business, ?LaundryOrder $order) use ($data) {
            self::from($row, ...LaundryTrip::OPEN);
            $before = self::facts($row);
            $fee = $row->fee_paisa;
            $row->order_id === null && self::customer($business, $row, $data);
            self::fill($business, $row, $data, $order);
            $row->save();
            self::keepAddress($business, $row, $data);
            self::fee($row, $order, $row->fee_paisa - $fee);

            if (($changes = Audit::compare($before, self::facts($row))) !== []) {
                Audit::record('service.laundry.trip.updated', $row, summary: __('laundry_trips.audit.changed', ['no' => $row->no], 'bn'), changes: $changes, business: $business);
            }
        });
    }

    /** The person leaves with it. @throws TripException state, not_ready */
    public static function start(LaundryTrip $trip): LaundryTrip
    {
        return self::within($trip, function (LaundryTrip $row, Business $business, ?LaundryOrder $order) {
            self::from($row, LaundryTrip::ASKED, LaundryTrip::NOT_HOME);

            if (! $row->isFetch() && $order?->state !== LaundryOrder::READY) {
                throw new TripException('not_ready', ['number' => $order?->number() ?? '']);
            }

            $row->forceFill(['state' => LaundryTrip::ON_WAY, 'started_at' => now()])->save();
        });
    }

    /** Nobody was there. @throws TripException state */
    public static function notHome(LaundryTrip $trip): LaundryTrip
    {
        return self::within($trip, function (LaundryTrip $row) {
            self::from($row, LaundryTrip::ASKED, LaundryTrip::ON_WAY);
            $row->forceFill(['state' => LaundryTrip::NOT_HOME, 'misses' => $row->misses + 1])->save();
        });
    }

    /** It is tried again, on this day. @throws TripException state, day */
    public static function again(LaundryTrip $trip, string $day): LaundryTrip
    {
        return self::within($trip, function (LaundryTrip $row) use ($day) {
            self::from($row, LaundryTrip::NOT_HOME);
            $row->forceFill(['state' => LaundryTrip::ASKED, 'day' => self::day($day)])->save();
        });
    }

    /** The clothes were fetched; now the order can be written. @throws TripException state, kind */
    public static function fetched(LaundryTrip $trip, string $userId): LaundryTrip
    {
        return self::within($trip, function (LaundryTrip $row) use ($userId) {
            self::from($row, ...LaundryTrip::OPEN);

            if (! $row->isFetch()) {
                throw new TripException('kind');
            }

            $row->forceFill(['state' => LaundryTrip::DONE, 'done_at' => now(), 'done_by' => $userId])->save();
        });
    }

    /**
     * The clothes were handed over at the door. Money is only noted: it stays with the person until the counter takes it.
     *
     * @param  list<string>  $pieceIds
     *
     * @throws TripException state, kind|\App\Modules\LaundryWork\Support\WorkException
     */
    public static function brought(LaundryTrip $trip, array $pieceIds, ?string $person, int $takenPaisa, string $userId): LaundryTrip
    {
        return self::within($trip, function (LaundryTrip $row, Business $business, ?LaundryOrder $order) use ($pieceIds, $person, $takenPaisa, $userId) {
            self::from($row, ...LaundryTrip::OPEN);

            if ($row->isFetch() || $order === null) {
                throw new TripException('kind');
            }

            if ($order->state === LaundryOrder::CANCELLED) {
                throw new TripException('order_over', ['number' => $order->number()]);
            }

            if ($takenPaisa > 0 && $row->who() === '') {
                throw new TripException('who_has_it', [], 'taken');
            }

            Work::give($order, $pieceIds, ['person' => $person, 'trip_id' => (string) $row->getKey(), 'unbilled' => true], $userId);
            $row->forceFill(['state' => LaundryTrip::DONE, 'done_at' => now(), 'done_by' => $userId, 'person' => self::text($person, 100), 'taken_paisa' => $takenPaisa, 'open_money' => $takenPaisa > 0])->save();
            Audit::record('service.laundry.trip.brought', $row, summary: __('laundry_trips.audit.brought', ['no' => $row->no, 'code' => $order->code()], 'bn'), business: $business);
        });
    }

    /** One step back after a wrong press. @throws TripException state, money, ordered|\App\Modules\LaundryWork\Support\WorkException */
    public static function back(LaundryTrip $trip, string $userId): LaundryTrip
    {
        return self::within($trip, function (LaundryTrip $row, Business $business, ?LaundryOrder $order) use ($userId) {
            if (in_array($row->state, [LaundryTrip::ON_WAY, LaundryTrip::NOT_HOME], true)) {
                $row->forceFill(['misses' => $row->state === LaundryTrip::NOT_HOME ? max(0, $row->misses - 1) : $row->misses, 'state' => LaundryTrip::ASKED, 'started_at' => null])->save();

                return;
            }

            self::from($row, LaundryTrip::DONE);

            if ($row->received_paisa > 0 || $row->settled_at !== null) {
                throw new TripException('money');
            }

            if ($row->isFetch() && $order !== null) {
                throw new TripException('ordered', ['number' => $order->number()]);
            }

            if (! $row->isFetch()) {
                $move = LaundryMove::query()->withoutGlobalScope('business')->where('trip_id', $row->getKey())->whereNull('undone_at')->first();
                $move !== null && Work::undo($order, $userId, (string) $move->getKey(), (string) $row->getKey());
            }

            $row->forceFill(['state' => LaundryTrip::ON_WAY, 'done_at' => null, 'done_by' => null, 'person' => null, 'taken_paisa' => 0, 'open_money' => false])->save();
            Audit::record('service.laundry.trip.step_back', $row, summary: __('laundry_trips.audit.back', ['no' => $row->no], 'bn'), business: $business);
        });
    }

    /** Not needed any more; its charge goes from the order. @throws TripException state */
    public static function cancel(LaundryTrip $trip, ?string $reason): LaundryTrip
    {
        return self::within($trip, function (LaundryTrip $row, Business $business, ?LaundryOrder $order) use ($reason) {
            self::from($row, ...LaundryTrip::OPEN);
            $row->forceFill(['state' => LaundryTrip::CANCELLED, 'cancel_reason' => self::text($reason, 200)])->save();
            self::fee($row, $order, -$row->fee_paisa);
            Audit::record('service.laundry.trip.cancelled', $row, summary: __('laundry_trips.audit.cancelled', ['no' => $row->no], 'bn'), business: $business);
        });
    }

    /** A fetch trip that waits for its order, for the form that writes one; else null. */
    public static function toOrder(Business $business, mixed $id): ?LaundryTrip
    {
        return is_string($id) && Str::isUuid($id) ? self::query($business)->whereKey($id)->where('kind', LaundryTrip::FETCH)->whereNull('order_id')->where('state', '!=', LaundryTrip::CANCELLED)->first() : null;
    }

    /**
     * The fetched clothes became an order: called in the transaction that writes the order. The charge of the way goes to
     * it. A trip that has its order already, or was called off, has nothing to add: the clothes are written all the same.
     */
    public static function ordered(string $tripId, LaundryOrder $order): void
    {
        $row = self::toOrder(Business::query()->findOrFail($order->business_id), $tripId);
        $row = $row === null ? null : self::fresh($row, true);

        if ($row === null || $row->order_id !== null || $row->state === LaundryTrip::CANCELLED) {
            $order->forceFill(['trip_id' => null])->save();

            return;
        }

        $fee = $row->fee_typed || $row->area === null ? $row->fee_paisa : $row->area->charge($order->goods_paisa);
        $row->forceFill(['order_id' => $order->getKey(), 'party_id' => $order->party_id ?? $row->party_id, 'fee_paisa' => $fee, 'state' => LaundryTrip::DONE, 'done_at' => $row->done_at ?? now(), 'done_by' => $row->done_by ?? $order->created_by])->save();
        $fee > 0 && Orders::setCarry($order, $order->carry_paisa + $fee);
    }

    /** The places of the stops of a day. @param array<string, int> $places trip id => place */
    public static function sort(Business $business, array $places): void
    {
        foreach (self::query($business)->whereIn('id', array_filter(array_keys($places), Str::isUuid(...)))->get() as $row) {
            $row->forceFill(['sort' => max(0, min(9999, (int) $places[(string) $row->getKey()]))])->save();
        }
    }

    // ------------------------------------------------------------------- reading

    /** @return Builder<LaundryTrip> */
    public static function query(Business $business): Builder
    {
        return LaundryTrip::query()->withoutGlobalScope('business')->where('laundry_trips.business_id', $business->getKey());
    }

    /**
     * Who can go: people with the role "worker", then the members of the business. "p:<party>" or "m:<membership>" => name.
     *
     * @return array<string, string>
     */
    public static function people(Business $business): array
    {
        $workers = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)->whereHas('roles', fn ($q) => $q->where('role_key', 'worker'))->orderBy('name')->limit(300)->get(['id', 'name']);
        $members = Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Membership::ACTIVE)->orderBy('name')->get();

        return $workers->mapWithKeys(fn (Party $p) => ['p:'.$p->getKey() => (string) $p->name])->all() + $members->mapWithKeys(fn (Membership $m) => ['m:'.$m->getKey() => (string) $m->name])->all();
    }

    /** What is asked for a way there: the charge of the area, nothing where the clothes come to its free sum. Paisa. */
    public static function charge(?LaundryArea $area, ?int $goods): int
    {
        return $area?->charge($goods) ?? 0;
    }

    /** The pieces a bring trip can hand over. @return \Illuminate\Support\Collection<int, LaundryPiece> */
    public static function toHand(LaundryTrip $trip)
    {
        return ($trip->order?->pieces ?? collect())->whereIn('state', [LaundryPiece::DONE, LaundryPiece::DAMAGED])->values();
    }

    /** At night: address, mobile and note go from trips older than the months the laundry has set. @return int trips */
    public static function purge(): int
    {
        $done = 0;
        $ids = DB::table('laundry_trips')->whereNull('cleared_at')->where('day', '<', CarbonImmutable::now('Asia/Dhaka')->subMonth()->toDateString())->distinct()->pluck('business_id');

        foreach (\App\Support\Privacy\Retention::free(Business::query(), 'mobile_numbers', 'id')->whereIn('id', $ids)->get() as $business) {
            $months = max(1, (int) LaundrySettings::of($business)['trip_keep_months']);
            $done += self::query($business)->whereNull('cleared_at')->where('day', '<', CarbonImmutable::now('Asia/Dhaka')->subMonthsNoOverflow($months)->toDateString())
                ->update(['address' => null, 'mobile' => null, 'note' => null, 'cleared_at' => now(), 'updated_at' => now()]);
        }

        return $done;
    }

    /** An account is deleted (M01.05): its trips stay with the laundry, without the login and the name; where customers of the owner's closed laundries live goes. */
    public static function forget(string $userId): void
    {
        DB::table('laundry_trips')->whereIn('membership_id', DB::table('memberships')->where('user_id', $userId)->select('id'))->update(['membership_id' => null, 'worker_name' => null, 'updated_at' => now()]);
        DB::table('laundry_trips')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->select('id'))->whereNull('cleared_at')->update(['address' => null, 'mobile' => null, 'note' => null, 'cleared_at' => now(), 'updated_at' => now()]);
    }

    // ------------------------------------------------------------------- insides

    /** What a person writes of a trip: where, when, who and what it costs. @param array<string, mixed> $data */
    private static function fill(Business $business, LaundryTrip $row, array $data, ?LaundryOrder $order): void
    {
        $area = filled($data['area_id'] ?? null) ? LaundryArea::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($data['area_id']) : null;

        if (filled($data['area_id'] ?? null) && ($area === null || (! $area->active && $area->getKey() !== $row->area_id))) {
            throw new TripException('area', [], 'area_id');
        }

        $address = self::text($data['address'] ?? null, 250) ?? self::text($row->party?->address ?? null, 250);

        if ($address === null) {
            throw new TripException('address', [], 'address');
        }

        [$from, $to] = [$data['from_time'] ?? null, $data['to_time'] ?? null];

        if ($from !== null && $to !== null && $from >= $to) {
            throw new TripException('times', [], 'to_time');
        }

        $typed = $data['fee_paisa'] ?? null;
        // A bill that is written takes no charge any more.
        $fee = $order?->isBilled() ? $row->fee_paisa ?? 0 : ($typed ?? self::charge($area, $order?->goods_paisa));
        $day = (string) ($data['day'] ?? '');
        $row->forceFill([
            'address' => $address, 'area_id' => $area?->getKey(), 'fee_paisa' => max(0, (int) $fee), 'fee_typed' => $typed !== null, 'note' => self::text($data['note'] ?? null, 250),
            'day' => $row->exists && $day === $row->dayText() ? $day : self::day($day), 'from_time' => $from, 'to_time' => $to,
        ] + self::who($business, $row, $data['who'] ?? null));
        $row->unsetRelation('area');
    }

    /** @return array{worker_id: ?string, membership_id: ?string, worker_name: ?string} */
    private static function who(Business $business, LaundryTrip $row, ?string $who): array
    {
        if (blank($who)) {
            return ['worker_id' => null, 'membership_id' => null, 'worker_name' => null];
        }

        if ($row->exists && $who === $row->who()) {
            return ['worker_id' => $row->worker_id, 'membership_id' => $row->membership_id, 'worker_name' => $row->worker_name];
        }

        $name = self::people($business)[$who] ?? throw new TripException('who', [], 'who');
        $id = substr($who, 2);

        return str_starts_with($who, 'p:') ? ['worker_id' => $id, 'membership_id' => null, 'worker_name' => $name] : ['worker_id' => null, 'membership_id' => $id, 'worker_name' => $name];
    }

    /** Whose clothes are fetched: a customer of the list, somebody known by the mobile, or only a name and a mobile until the order is written. @param array<string, mixed> $data */
    private static function customer(Business $business, LaundryTrip $row, array $data): void
    {
        $parties = fn () => Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE);
        $party = null;

        if (filled($data['party_id'] ?? null)) {
            $party = (Str::isUuid($data['party_id']) ? $parties()->find($data['party_id']) : null) ?? throw new TripException('customer', [], 'party_id');
        } elseif (filled($data['mobile'] ?? null)) {
            $party = $parties()->where('mobile', $data['mobile'])->first();
        }

        $name = $party?->name ?? self::text($data['name'] ?? null, 100);
        $mobile = $party?->mobile ?? $data['mobile'] ?? null;

        if (blank($name)) {
            throw new TripException('name', [], 'name');
        }

        if (blank($mobile)) {
            throw new TripException('mobile', [], 'mobile');
        }

        $row->forceFill(['party_id' => $party?->getKey(), 'customer_name' => mb_substr((string) $name, 0, 100), 'mobile' => $mobile])->setRelation('party', $party);
    }

    private static function order(Business $business, mixed $id): LaundryOrder
    {
        $order = is_string($id) && Str::isUuid($id) ? LaundryOrder::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($id)->lockForUpdate()->first() : null;

        if ($order === null) {
            throw new TripException('order', [], 'order_id');
        }

        if (! $order->isOpen()) {
            throw new TripException('order_over', ['number' => $order->number()], 'order_id');
        }

        return $order;
    }

    /** Only where the customer has no address yet; the one of a trip never takes the place of another. @param array<string, mixed> $data */
    private static function keepAddress(Business $business, LaundryTrip $row, array $data): void
    {
        $party = ($data['keep_address'] ?? false) && $row->party_id !== null ? $row->party()->lockForUpdate()->first() : null;

        if ($party !== null && blank($party->address)) {
            $party->forceFill(['address' => $row->address])->save();
            Audit::record('core.party.party.updated', $party, summary: __('laundry_trips.audit.address', ['name' => $party->name], 'bn'), business: $business);
        }
    }

    /** The charge changed: so does what the order costs, while it has no bill. */
    private static function fee(LaundryTrip $row, ?LaundryOrder $order, int $more): void
    {
        if ($order !== null && $more !== 0 && ! $order->isBilled() && $order->state !== LaundryOrder::CANCELLED) {
            Orders::setCarry($order, max(0, $order->carry_paisa + $more));
        }
    }

    /** Today or later, and not further than config laundry.trip_ahead. */
    private static function day(string $day): string
    {
        $ahead = (int) LaundrySettings::get('trip_ahead');

        if ($day < LaundryWords::today() || $day > CarbonImmutable::now('Asia/Dhaka')->addDays($ahead)->toDateString()) {
            throw new TripException('day', ['days' => Display::number($ahead)], 'day');
        }

        return $day;
    }

    private static function from(LaundryTrip $row, string ...$states): void
    {
        if (! in_array($row->state, $states, true)) {
            throw new TripException('state', ['number' => $row->number(), 'state' => __('laundry_trips.states.'.$row->state)]);
        }
    }

    /** What the change log compares: no name, no mobile, no address. @return array<string, mixed> */
    private static function facts(LaundryTrip $row): array
    {
        return ['day' => $row->dayText(), 'from_time' => $row->from_time, 'to_time' => $row->to_time, 'fee_paisa' => $row->fee_paisa, 'area_id' => $row->area_id, 'worker' => $row->worker_name];
    }

    /** @param Closure(LaundryTrip, Business, ?LaundryOrder): void $do */
    private static function within(LaundryTrip $trip, Closure $do): LaundryTrip
    {
        return DB::transaction(function () use ($trip, $do) {
            $id = self::fresh($trip)->order_id;
            $order = $id === null ? null : LaundryOrder::query()->withoutGlobalScope('business')->whereKey($id)->lockForUpdate()->firstOrFail();
            $row = self::fresh($trip, true);

            if ($row->order_id !== $id) {
                throw new TripException('changed');
            }

            $do($row, Business::query()->findOrFail($row->business_id), $order);

            return $row;
        });
    }

    private static function fresh(LaundryTrip $trip, bool $lock = false): LaundryTrip
    {
        return LaundryTrip::query()->withoutGlobalScope('business')->whereKey($trip->getKey())->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
    }

    private static function text(mixed $text, int $max): ?string
    {
        $text = is_string($text) ? trim(preg_replace('/[^\S\n]+/u', ' ', $text)) : '';

        return $text === '' ? null : mb_substr($text, 0, $max);
    }
}
