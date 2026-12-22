<?php

namespace App\Modules\Couriers\Support;

use App\Models\Business;
use App\Modules\Couriers\Drivers\Said;
use App\Modules\Couriers\Models\Courier;
use App\Modules\Couriers\Models\Parcel;
use App\Modules\Couriers\Models\ParcelStep;
use App\Modules\Couriers\Models\SellerCourier;
use App\Modules\Delivery\Support\DeliveryClasses;
use App\Modules\OrderChanges\Support\OrderChanges;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Support\Audit\Audit;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M19.04 The parcels at courier companies: the only place that writes
 * parcels and parcel_steps.
 *
 *  - book(): with the seller's own keys the courier's server makes the
 *    parcel. It is written down before asking, so that no answer never
 *    means a second parcel: it stays "asked" until find() or the seller
 *    says what became of it.
 *  - give(): the goods left with the courier; the order moves with
 *    SellerOrders::handOver() in the same step.
 *  - look(): the courier's own server says where it is. A call to our
 *    notice address only makes us look; what it says is not believed.
 *  - follow(): the order was finished, came back or was called off on its
 *    own page.
 *
 * The order's row is locked first, then the parcel. Added by hand (batch 17).
 */
final class Parcels
{
    /** The live one, or null. */
    public static function of(SellerOrder $order): ?Parcel
    {
        return Parcel::query()->withoutGlobalScope('business')->where('seller_order_id', $order->getKey())->where('state', '!=', Parcel::CANCELLED)->with(['courier', 'steps'])->first();
    }

    /**
     * Have the courier's server make the parcel.
     *
     * @param  array{grams?: ?int, note?: ?string}  $data
     *
     * @throws CourierException|SellerOrderException
     */
    public static function book(Business $business, SellerOrder $order, Courier $courier, array $data, ?string $userId): Parcel
    {
        $account = SellerAccounts::of($business, $courier);

        if ($account === null || ! $account->enabled) {
            throw new CourierException('no_account', ['courier' => $courier->label()]);
        }

        $driver = Couriers::driver($account);
        $parcel = self::make($business, $order, $courier, Parcel::ASKED, Parcel::SERVER, $data, $userId);
        $area = Couriers::theirArea($courier, (string) $parcel->order->buyer_district, (string) $parcel->order->buyer_upazila);

        try {
            $booked = $driver->book($parcel, $parcel->order, $area);
        } catch (CourierException $e) {
            if ($e->reason === CourierException::DOWN) {
                throw new CourierException('no_answer', ['courier' => $courier->label()]);
            }

            // A clear no: nothing was made there, and the next try gets a number of its own.
            self::change($parcel, fn (Parcel $row) => self::to($row, Parcel::CANCELLED, 'system', $userId, words: $e->userMessage()));

            throw $e;
        }

        return self::change($parcel, function (Parcel $row) use ($booked, $userId) {
            $row->forceFill(['consignment_no' => $booked->consignment, 'tracking_no' => $booked->tracking, 'their_state' => $booked->theirs] + ($booked->chargePaisa === null ? [] : ['charge_paisa' => $booked->chargePaisa]));
            // The seller may have written it off meanwhile; the numbers are kept, so that they can call the courier.
            $row->state === Parcel::ASKED ? self::to($row, Parcel::BOOKED, 'courier', $userId, $booked->theirs) : $row->save();
            self::audit($row, 'booked');
        });
    }

    /**
     * No clear answer came to a booking: ask whether the parcel is there.
     *
     * @throws CourierException down, cannot_tell
     */
    public static function find(Parcel $parcel, ?string $userId): Parcel
    {
        $said = $parcel->state === Parcel::ASKED ? Couriers::driver(self::account($parcel))->find($parcel) : throw new CourierException('state', ['state' => $parcel->stateLabel()]);

        if ($said === null) {
            throw new CourierException('cannot_tell', ['courier' => $parcel->courier->label()]);
        }

        return self::change($parcel, fn (Parcel $row) => $row->state !== Parcel::ASKED ? null : ($said->there
            ? self::to($row, Parcel::BOOKED, 'courier', $userId, $said->theirs)
            : self::to($row, Parcel::CANCELLED, 'courier', $userId, words: (string) __('parcel.words.not_there', [], 'bn'))));
    }

    /** The seller found the parcel on the courier's own page: its number is written by hand. */
    public static function link(Parcel $parcel, string $number, ?string $userId): Parcel
    {
        return self::change($parcel, function (Parcel $row) use ($number, $userId) {
            if (! $row->isHere()) {
                throw new CourierException('state', ['state' => $row->stateLabel()]);
            }

            $row->forceFill(['consignment_no' => $number, 'tracking_no' => $number]);
            self::to($row, Parcel::BOOKED, 'seller', $userId);
            self::audit($row, 'linked');
        });
    }

    /**
     * The courier has the goods: one booked before, or written by hand now.
     *
     * @param  array{tracking_no?: ?string, grams?: ?int, note?: ?string}  $data
     *
     * @throws CourierException|SellerOrderException
     */
    public static function give(Business $business, SellerOrder $order, ?Courier $courier, array $data, ?string $userId): Parcel
    {
        return DB::transaction(function () use ($business, $order, $courier, $data, $userId) {
            $row = self::order($business, $order);
            $parcel = self::live($row);

            if ($parcel !== null && $parcel->state === Parcel::ASKED) {
                throw new CourierException('asked_first');
            }

            $parcel ??= self::make($business, $row, $courier ?? throw new CourierException('choose'), Parcel::BOOKED, Parcel::HAND, $data, $userId);
            $parcel->loadMissing('courier');
            // SellerOrders::handOver() calls follow(), which moves the parcel on.
            SellerOrders::handOver($business, $row, [
                'carrier_kind' => 'courier', 'carrier_name' => $parcel->courier->name_bn, 'carrier_mobile' => null, 'tracking_no' => $parcel->shownNo(),
            ], $userId);

            return $parcel->refresh();
        });
    }

    /** What the seller heard from the courier. @param ?Carbon $at when it happened; null = now @throws CourierException */
    public static function say(Parcel $parcel, string $state, ?string $words, ?Carbon $at, ?string $userId): Parcel
    {
        return self::change($parcel, function (Parcel $row) use ($state, $words, $at, $userId) {
            // One finished too early may be put right as long as the order itself is still on its way.
            if (! in_array($state, Parcel::SAID, true) || $row->given_at === null || $row->state === Parcel::CANCELLED || ($row->isOver() && $row->order?->state !== SellerOrder::HANDED_OVER)) {
                throw new CourierException('state', ['state' => $row->stateLabel()]);
            }

            if ($at !== null && $at->lt($row->given_at)) {
                throw new CourierException('before_given', field: 'happened_at');
            }

            self::to($row, $state, 'seller', $userId, words: $words, at: $at);
            self::audit($row, 'said', ['state' => $state]);
        });
    }

    /** A booking that is not needed; the courier's own page has to be told by the seller when its server made it. */
    public static function cancel(Parcel $parcel, ?string $userId): Parcel
    {
        return self::change($parcel, function (Parcel $row) use ($userId) {
            if (! $row->isHere()) {
                throw new CourierException('state', ['state' => $row->stateLabel()]);
            }

            self::to($row, Parcel::CANCELLED, 'seller', $userId);
            self::audit($row, 'cancelled');
        });
    }

    /**
     * Ask the courier's server where it is.
     *
     * @throws CourierException
     */
    public static function look(Parcel $parcel): Parcel
    {
        if ($parcel->via !== Parcel::SERVER || $parcel->consignment_no === null || $parcel->isOver()) {
            throw new CourierException('no_look');
        }

        try {
            $said = Couriers::driver(self::account($parcel))->ask($parcel);
        } finally {
            // Also after no answer: the others get their turn first.
            Parcel::query()->withoutGlobalScope('business')->whereKey($parcel->getKey())->toBase()->update(['looked_at' => now()]);
        }

        return self::heard($parcel, $said);
    }

    /** The courier called our address: find the parcel among this seller's own and look. @param array<string, mixed> $body */
    public static function notice(SellerCourier $account, array $body): void
    {
        $words = array_values(array_unique(array_filter(array_map(fn (string $k) => is_scalar($body[$k] ?? null) ? mb_substr(trim((string) $body[$k]), 0, 60) : '', ['consignment_id', 'invoice', 'tracking_code', 'merchant_order_id']))));
        $parcel = $words === [] ? null : Parcel::query()->withoutGlobalScope('business')->where('business_id', $account->business_id)->where('courier_id', $account->courier_id)->where('via', Parcel::SERVER)
            ->whereNotIn('state', Parcel::OVER)->where(fn ($q) => $q->whereIn('consignment_no', $words)->orWhereIn('invoice', $words))->with('courier')->first();

        // The same news often comes twice within a moment.
        if ($parcel === null || $parcel->looked_at?->gt(now()->subSeconds(5))) {
            return;
        }

        try {
            self::look($parcel);
        } catch (CourierException) {
            // The next round looks again.
        }
    }

    /** The order moved on its own page (SellerOrders::done), inside its transaction and with its row locked. */
    public static function follow(SellerOrder $order): void
    {
        $parcel = $order->isPickup() ? null : self::live($order);

        if ($parcel === null) {
            return;
        }

        $user = auth('web')->id();
        $mine = $order->carrier_kind === 'courier' && $order->carrier_name === $parcel->courier->name_bn;

        match (true) {
            $order->state === SellerOrder::HANDED_OVER && $parcel->isHere() => $mine ? self::left($parcel, $user) : self::to($parcel, Parcel::CANCELLED, 'system', $user, words: (string) __('parcel.words.other_way', [], 'bn')),
            $order->state === SellerOrder::DELIVERED && ! $parcel->isOver() => self::to($parcel, Parcel::DELIVERED, 'seller', $user),
            $order->state === SellerOrder::CAME_BACK && ! in_array($parcel->state, [Parcel::RETURNED, Parcel::LOST], true) => self::to($parcel, Parcel::RETURNED, 'seller', $user),
            $order->isLost() && $parcel->isHere() => self::to($parcel, Parcel::CANCELLED, 'system', $user, words: (string) __('parcel.words.order_over', [], 'bn')),
            default => null,
        };
    }

    /**
     * The jobs' round: parcels it is time to ask about, and those nobody
     * heard of for too long. One that fails never stops the others.
     *
     * @return array{looked: int, late: int}
     */
    public static function run(): array
    {
        $done = ['looked' => 0, 'late' => 0];
        $on = SellerCourier::query()->withoutGlobalScope('business')->where('enabled', true)->get()->map(fn (SellerCourier $a) => $a->business_id.'|'.$a->courier_id)->flip();
        // A server that did not answer, or keys it does not take, would keep every other one waiting: once is enough for this round.
        $down = [];

        $rows = Parcel::query()->withoutGlobalScope('business')->where('via', Parcel::SERVER)->whereIn('state', [Parcel::BOOKED, ...Parcel::AWAY])->whereNotNull('consignment_no')
            ->where('created_at', '>=', now()->subDays((int) CourierSettings::get('look_days')))
            ->where(fn ($q) => $q->whereNull('looked_at')->orWhere('looked_at', '<=', now()->subMinutes((int) CourierSettings::get('look_minutes'))))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('seller_couriers as s')->whereColumn('s.business_id', 'parcels.business_id')->whereColumn('s.courier_id', 'parcels.courier_id')->where('s.enabled', true))
            ->with('courier')->orderByRaw('looked_at nulls first')->orderBy('id')->limit((int) CourierSettings::get('look_batch'))->get();

        foreach ($rows as $parcel) {
            $key = $parcel->business_id.'|'.$parcel->courier_id;

            if (! $on->has($key) || isset($down[$key])) {
                continue;
            }

            try {
                self::look($parcel);
                $done['looked']++;
            } catch (CourierException $e) {
                in_array($e->reason, [CourierException::DOWN, CourierException::KEYS], true) && $down[$key] = true;
                $e->reason === CourierException::KEYS && self::keysBad($parcel, $e);
            } catch (Throwable $e) {
                Log::warning('couriers.look failed', ['parcel' => (string) $parcel->getKey(), 'error' => $e::class]);
            }
        }

        foreach (Parcel::query()->withoutGlobalScope('business')->late()->whereNull('late_told_at')->with(['courier', 'order'])->orderBy('moved_at')->limit((int) CourierSettings::get('look_batch'))->get() as $parcel) {
            $parcel->forceFill(['late_told_at' => now()])->save();
            ParcelNotices::seller($parcel, 'late');
            $done['late']++;
        }

        return $done;
    }

    // -------------------------------------------------------------- inside

    /** @param array{tracking_no?: ?string, grams?: ?int, note?: ?string} $data */
    private static function make(Business $business, SellerOrder $order, Courier $courier, string $state, string $via, array $data, ?string $userId): Parcel
    {
        try {
            return DB::transaction(function () use ($business, $order, $courier, $state, $via, $data, $userId) {
                $row = self::order($business, $order);

                if ($row->state !== SellerOrder::PACKED || $row->isPickup()) {
                    throw new SellerOrderException(SellerOrderException::STATE, ['number' => $row->number, 'state' => $row->stateLabel()]);
                }

                OrderChanges::mustBeAnswered($row);
                DeliveryClasses::mustAllow($row, 'courier');
                $grams = ($data['grams'] ?? null) ?: null;

                if (self::live($row) !== null) {
                    throw new CourierException('there');
                }

                if (($why = Couriers::whyNot($courier, $row, grams: $grams)) !== null) {
                    throw $why;
                }

                $known = DeliveryClasses::facts($row)['milli_kg'];
                $tries = Parcel::query()->withoutGlobalScope('business')->where('seller_order_id', $row->getKey())->count();
                $parcel = new Parcel;
                $parcel->forceFill([
                    'business_id' => $business->getKey(), 'seller_order_id' => $row->getKey(), 'courier_id' => $courier->getKey(), 'invoice' => $row->number.($tries === 0 ? '' : '-'.($tries + 1)), 'via' => $via, 'state' => $state,
                    'tracking_no' => ($data['tracking_no'] ?? null) ?: null, 'cod_paisa' => $row->isOnline() ? 0 : (int) $row->total_paisa, 'grams' => $grams ?? ($known > 0 ? $known : null),
                    'charge_paisa' => Couriers::chargePaisa($courier, $row, $grams ?? $known), 'note' => ($data['note'] ?? null) ?: null, 'moved_at' => now(), 'created_by' => $userId,
                ])->save();
                self::note($parcel, 'seller', $userId);
                self::audit($parcel, 'made');

                return $parcel->setRelation('courier', $courier)->setRelation('order', $row);
            });
        } catch (UniqueConstraintViolationException) {
            throw new CourierException('there');
        }
    }

    private static function order(Business $business, SellerOrder $order): SellerOrder
    {
        return SellerOrder::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
    }

    private static function live(SellerOrder $order): ?Parcel
    {
        return Parcel::query()->withoutGlobalScope('business')->where('seller_order_id', $order->getKey())->where('state', '!=', Parcel::CANCELLED)->with('courier')->lockForUpdate()->first();
    }

    private static function account(Parcel $parcel): SellerCourier
    {
        $account = SellerCourier::query()->withoutGlobalScope('business')->where('business_id', $parcel->business_id)->where('courier_id', $parcel->courier_id)->where('enabled', true)->with('courier')->first();

        return $account ?? throw new CourierException('no_account', ['courier' => (string) $parcel->courier?->label()]);
    }

    private static function change(Parcel $parcel, Closure $do): Parcel
    {
        return DB::transaction(function () use ($parcel, $do) {
            $row = Parcel::query()->withoutGlobalScope('business')->whereKey($parcel->getKey())->with(['courier', 'order'])->lockForUpdate()->firstOrFail();
            $do($row);

            return $row;
        });
    }

    /** The courier's word: a new one is written down, our state moves only with a word we know, and never back to before it was given. */
    private static function heard(Parcel $parcel, Said $said): Parcel
    {
        $moved = false;
        $row = self::change($parcel, function (Parcel $row) use ($said, &$moved) {
            if ($row->isOver() || $row->their_state === $said->theirs) {
                return;
            }

            $row->forceFill(['their_state' => $said->theirs]);

            // Booked, but the seller has not said that the goods left: the order would still be in the store.
            if ($said->state === null || $said->state === $row->state || $row->given_at === null) {
                $row->save();

                return;
            }

            self::to($row, $said->state, 'courier', null, $said->theirs, $said->words);
            $moved = true;
        });

        if ($moved) {
            ParcelNotices::moved($row);
            $row->state === Parcel::DELIVERED && self::finish($row);
        }

        return $row;
    }

    /** The seller asked for it: delivered at the courier finishes the order, the money still with the courier. Anything wrong leaves it to the seller. */
    private static function finish(Parcel $parcel): void
    {
        $account = SellerCourier::query()->withoutGlobalScope('business')->where('business_id', $parcel->business_id)->where('courier_id', $parcel->courier_id)->first();

        if ($account === null || ! $account->auto_finish || $parcel->order?->state !== SellerOrder::HANDED_OVER) {
            return;
        }

        try {
            SellerOrders::delivered(Business::query()->findOrFail($parcel->business_id), $parcel->order, null, null, ['holder' => 'carrier']);
        } catch (Throwable $e) {
            Log::warning('couriers.finish failed', ['parcel' => (string) $parcel->getKey(), 'error' => $e::class]);
        }
    }

    private static function left(Parcel $parcel, ?string $userId): void
    {
        // What the courier said while the goods were still here is asked again.
        $parcel->forceFill(['given_at' => now(), 'their_state' => null]);
        self::to($parcel, Parcel::WITH, 'seller', $userId);
    }

    private static function to(Parcel $parcel, string $state, string $side, ?string $userId, ?string $theirs = null, ?string $words = null, ?Carbon $at = null): void
    {
        $parcel->forceFill(['state' => $state, 'moved_at' => now(), 'late_told_at' => null, 'over_at' => in_array($state, Parcel::OVER, true) ? now() : null] + ($theirs === null ? [] : ['their_state' => $theirs]))->save();
        self::note($parcel, $side, $userId, $theirs, $words, $at);
    }

    private static function note(Parcel $parcel, string $side, ?string $userId, ?string $theirs = null, ?string $words = null, ?Carbon $at = null): void
    {
        (new ParcelStep)->forceFill([
            'parcel_id' => $parcel->getKey(), 'state' => $parcel->state, 'side' => $side, 'their_state' => $theirs, 'words' => filled($words) ? mb_substr(trim((string) $words), 0, 300) : null,
            'user_id' => $userId, 'happened_at' => $at ?? now(), 'created_at' => now(),
        ])->save();
    }

    private static function keysBad(Parcel $parcel, CourierException $e): void
    {
        $account = SellerCourier::query()->withoutGlobalScope('business')->where('business_id', $parcel->business_id)->where('courier_id', $parcel->courier_id)->first();

        if ($account !== null && $account->check_ok !== false) {
            $account->forceFill(['checked_at' => now(), 'check_ok' => false, 'check_note' => mb_substr($e->userMessage(), 0, 200)])->save();
            ParcelNotices::keys($parcel);
        }
    }

    /** @param array<string, mixed> $meta */
    private static function audit(Parcel $parcel, string $action, array $meta = []): void
    {
        Audit::record('commerce.seller.parcel.'.$action, $parcel, summary: __('parcel.audit.'.$action, ['number' => $parcel->invoice, 'courier' => $parcel->courier?->name_bn ?? ''], 'bn'), meta: $meta, business: (string) $parcel->business_id);
    }
}
