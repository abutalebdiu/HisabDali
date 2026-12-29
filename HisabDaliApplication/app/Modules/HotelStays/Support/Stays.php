<?php

namespace App\Modules\HotelStays\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\HotelRooms\Models\HotelRoom;
use App\Modules\HotelRooms\Support\HotelException;
use App\Modules\HotelRooms\Support\HotelSettings;
use App\Modules\HotelRooms\Support\Rates;
use App\Modules\HotelRooms\Support\Rooms;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Models\HotelStayChange;
use App\Modules\HotelStays\Models\HotelStayNight;
use App\Modules\Operations\Support\Operations;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\Sales\Support\SalesException;
use App\Modules\TailorMeasures\Support\Customers;
use App\Modules\TailorMeasures\Support\TailorException;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M69.02 The only writer of hotel_stays, their nights and changes. It knows
 * states and nights, no money: what is billed and paid is
 * App\Modules\HotelBills\Support\StayMoney, which calls checkOut(), cancel()
 * and billed(); the guest book (HotelGuests) calls checkIn().
 *
 *  - A room is given once a night: everything is written under one lock of the
 *    business and of the rooms, and a unique index stands behind it.
 *  - Prices are copied from the list, night by night. A lower one is written
 *    within the discount limit of the person, any other only by who may
 *    (own_price).
 *  - A night that is billed is touched by nobody here: first the bill is taken back.
 *  - Locks: the hotel (lock()) first, then the stay, the rooms, then vouchers.
 *
 * Added by hand (batch 41).
 */
final class Stays
{
    // -------------------------------------------------------------- writing

    /**
     * A booking is taken. The same form sent twice gives the first one back.
     *
     * @param  array<string, mixed>  $data  form_key; party_id, or name and mobile, same_person; arrive_on, leave_on (or nights); rooms: list of room ids, or of [room_id, price_paisa (one night, typed; null = the list)];
     *                                      adults, children, asked_by, agent_id, agent_ref, note; sees (bool: may write a price), own_price (bool: any price), fits (yes to more people than the rooms hold)
     *
     * @throws HotelException|SalesException
     */
    public static function create(Business $business, array $data, string $userId): HotelStay
    {
        return self::once(fn () => DB::transaction(function () use ($business, $data, $userId) {
            $key = is_string($data['form_key'] ?? null) && Str::isUuid($data['form_key']) ? strtolower($data['form_key']) : throw new HotelException('hotel_stays.form');
            HotelSettings::lock($business);

            if (($before = self::query($business)->where('form_key', $key)->first()) !== null) {
                return $before->load(['operation', 'party']);
            }

            $facts = self::facts($data);
            [$arrive, $leave] = self::days($data);
            $rooms = self::given($data['rooms'] ?? []);
            $rooms === [] && throw new HotelException('hotel_stays.no_room', [], 'rooms');
            $models = self::lockRooms($business, array_keys($rooms));
            self::fits($models, $facts['adults'] + $facts['children'], ! empty($data['fits']));
            $party = self::customer($business, $data);

            $row = new HotelStay;
            $row->forceFill($facts + ['business_id' => $business->getKey(), 'party_id' => $party->getKey(), 'arrive_on' => $arrive, 'leave_on' => $leave, 'state' => HotelStay::BOOKED, 'form_key' => $key, 'created_by' => $userId]);
            $rules = 'App\Modules\HotelBills\Support\StayRules';
            $row->rules = class_exists($rules) ? $rules::copy($business) : null;
            $operation = Operations::create($business, Operation::HOTEL_STAY, ['title' => self::title($models), 'planned_start_on' => $arrive, 'planned_end_on' => $leave, 'party_id' => $party->getKey()], $userId);
            $row->forceFill(['id' => $operation->getKey(), 'operation_id' => $operation->getKey()])->setRelation('operation', $operation)->setRelation('party', $party)->save();

            foreach ($models as $room) {
                self::take($row, $room, self::range($arrive, $leave), $rooms[(string) $room->getKey()], $data, $userId);
            }

            Audit::record('service.hotel.booking.created', $operation, summary: __('hotel_stays.audit.created', ['code' => $operation->code], 'bn'), meta: ['from' => $arrive, 'to' => $leave, 'rooms' => $models->count()], business: $business);
            self::agent($row, $data, $userId);

            return $row->refresh()->load(['operation', 'party']);
        }));
    }

    /**
     * Days, rooms, people or words are changed while it is booked or the guest is in the house. Nights that stay keep the price that was agreed; in the house, nights that are over stay as they are.
     *
     * @param  array<string, mixed>  $data  as create(); a key that is not there stays as it is. rooms: all rooms it shall have; price_paisa of a room is written to its nights that are not billed. reason
     *
     * @throws HotelException|SalesException
     */
    public static function change(HotelStay $stay, array $data, string $userId): HotelStay
    {
        return self::once(fn () => DB::transaction(function () use ($stay, $data, $userId) {
            $row = self::lock($stay);
            self::open($row);
            $business = Business::query()->findOrFail($row->business_id);
            $before = self::snapshot($row);
            $agent = [(string) $row->agent_id, (string) $row->agent_ref];
            [$came, $was] = [$row->arrive_on->toDateString(), $row->leave_on->toDateString()];
            $row->forceFill(self::facts($data + $row->only(['adults', 'children', 'asked_by', 'agent_id', 'agent_ref', 'note'])));
            [$arrive, $leave] = self::days($data + ['arrive_on' => $row->arrive_on->toDateString(), 'leave_on' => $row->leave_on->toDateString()], $row);
            $row->state === HotelStay::IN && $leave < $was && $leave < HotelStay::today() && throw new HotelException('hotel_stays.leave_past', [], 'leave_on');
            $kept = $row->nights()->get();
            // In the house: what is over is over, only tonight and later nights change.
            $floor = $row->state === HotelStay::IN ? max($arrive, HotelStay::today()) : $arrive;
            $now = self::roomIds($kept, $floor);
            $rooms = array_key_exists('rooms', $data) ? self::given($data['rooms']) : array_fill_keys($now, null);
            $rooms === [] && throw new HotelException('hotel_stays.no_room', [], 'rooms');
            $models = self::lockRooms($business, array_unique([...array_keys($rooms), ...$now]), $now)->keyBy(fn (HotelRoom $r) => (string) $r->getKey());

            // What does not belong to it any more is free again.
            $gone = $kept->filter(fn (HotelStayNight $n) => $n->night->toDateString() >= $leave || $n->night->toDateString() < $arrive || ($n->night->toDateString() >= $floor && ! array_key_exists((string) $n->room_id, $rooms)));
            $gone->contains(fn (HotelStayNight $n) => $n->isBilled()) && throw new HotelException('hotel_stays.billed', [], 'leave_on');
            self::release($gone, HotelStayNight::CHANGED);
            $left = $kept->diff($gone);
            $edge = fn (string $end) => $kept->where(fn (HotelStayNight $n) => $n->night->toDateString() === $kept->{$end}(fn (HotelStayNight $k) => $k->night->toDateString()))->map(fn (HotelStayNight $n) => (string) $n->room_id)->all();
            [$first, $final] = [$edge('min'), $edge('max')];

            foreach ($rooms as $id => $typed) {
                $room = $models[$id];
                $his = in_array((string) $id, $now, true);
                // Who stays longer than was written slept in his rooms since then, also when that is told days later.
                $start = $his ? min($floor, max($arrive, $was)) : $floor;
                $own = $left->where('room_id', $id)->filter(fn (HotelStayNight $n) => $n->night->toDateString() >= $start);
                $typed === null || self::reprice($business, $room, $own->reject(fn (HotelStayNight $n) => $n->isBilled()), $typed, $data, $userId);
                $has = $own->map(fn (HotelStayNight $n) => $n->night->toDateString())->all();
                // A room he has gets days that come before or after; what he moved out of on the way stays free.
                $new = array_values(array_filter(array_diff(self::range($start, $leave), $has), fn (string $n) => ! $his || ($n < $came && in_array((string) $id, $first, true)) || ($n >= $was && in_array((string) $id, $final, true))));
                // A night more in the same room costs what was agreed for the last one, when that was not the price of the list.
                $last = $kept->where('room_id', $id)->sortBy(fn (HotelStayNight $n) => $n->night)->last();
                $agreed = $typed === null && $last !== null && $last->list_paisa !== $last->price_paisa && ! $last->priceMissing() ? $last->price_paisa : null;
                // A room more for a guest whose day of leaving is over: first he stays longer.
                $new === [] && ! $his && throw new HotelException('hotel_stays.days_over', ['day' => self::shownDay($leave)], 'leave_on');
                $new === [] || self::take($row, $room, $new, $typed ?? $agreed, $data, $userId, $agreed !== null);
                ! $his && $new !== [] && min($new) <= HotelStay::today() && self::nobodyIn($business, $row, $room, 'rooms');
            }

            $row->forceFill(['arrive_on' => $arrive, 'leave_on' => $leave])->save();
            $row->unsetRelations()->load(['operation', 'nights.room.type']);
            $row->nights->isEmpty() && throw new HotelException('hotel_stays.no_room', [], 'rooms');

            if ($row->people() > $before['people_sum'] || array_diff(array_keys($rooms), $now) !== [] || count($rooms) < count($now)) {
                self::fits($models->only(array_keys($rooms))->values(), $row->people(), ! empty($data['fits']));
            }

            $row->operation->forceFill(['title' => self::title($row->rooms()), 'planned_start_on' => $arrive, 'planned_end_on' => $leave] + ($row->state === HotelStay::BOOKED ? ['starts_on' => $arrive] : []))->save();
            self::told($row, 'changed', $before, self::snapshot($row), $data['reason'] ?? null, $userId);
            ($agent !== [(string) $row->agent_id, (string) $row->agent_ref] || array_key_exists('agent_id', $data)) && self::agent($row, $data, $userId);

            return self::back($stay, $row);
        }));
    }

    /**
     * The guest goes to another room from a night on; the price stays what was agreed unless another one is typed (one night, in paisa).
     *
     * @param  array<string, mixed>  $more  price_paisa, sees, own_price, fits
     *
     * @throws HotelException|SalesException move_same, move_night, billed, taken, shut, reason
     */
    public static function moveRoom(HotelStay $stay, HotelRoom|string $from, HotelRoom|string $to, string $fromNight, string $reason, string $userId, array $more = []): HotelStay
    {
        return self::once(fn () => DB::transaction(function () use ($stay, $from, $to, $fromNight, $reason, $userId, $more) {
            $row = self::lock($stay);
            self::open($row);
            $reason = self::reason($reason);
            $business = Business::query()->findOrFail($row->business_id);
            [$from, $to] = [$from instanceof HotelRoom ? (string) $from->getKey() : $from, $to instanceof HotelRoom ? (string) $to->getKey() : $to];
            $from === $to && throw new HotelException('hotel_stays.move_same', [], 'to_room');
            $rooms = self::lockRooms($business, [$from, $to], [$from])->keyBy(fn (HotelRoom $r) => (string) $r->getKey());
            $today = CarbonImmutable::parse(HotelStay::today());
            // Written the morning after he moved: last night at the earliest.
            $row->state === HotelStay::IN && $fromNight < $today->subDay()->toDateString() && throw new HotelException('hotel_stays.move_night', [], 'from_night');
            $before = self::snapshot($row);
            $nights = $row->nights()->where('room_id', $from)->where('night', '>=', $fromNight)->get();
            $nights->isEmpty() && throw new HotelException('hotel_stays.move_night', [], 'from_night');
            $nights->contains(fn (HotelStayNight $n) => $n->isBilled()) && throw new HotelException('hotel_stays.billed', [], 'from_night');
            self::release($nights, HotelStayNight::MOVED);
            $typed = isset($more['price_paisa']) ? (int) $more['price_paisa'] : null;

            foreach ($nights as $night) {
                // Where no price was agreed yet, that of the list of the new room counts.
                $keep = $typed === null && ! $night->priceMissing();
                self::take($row, $rooms[$to], [$night->night->toDateString()], $typed ?? ($keep ? $night->price_paisa : null), $more, $userId, $keep);
            }

            $nights->first()->night->toDateString() <= $today->toDateString() && self::nobodyIn($business, $row, $rooms[$to], 'to_room');
            $others = $row->unsetRelations()->load(['operation', 'nights.room.type'])->nights->where('night', $nights->first()->night)->pluck('room')->unique('id')->values();
            self::fits($others, $row->people(), ! empty($more['fits']));
            $row->operation->forceFill(['title' => self::title($row->rooms())])->save();
            $row->state === HotelStay::IN && $fromNight <= $today->toDateString() && Rooms::dirty($business, [$from], $userId);
            self::told($row, 'moved', $before, self::snapshot($row), $reason, $userId);

            return self::back($stay, $row);
        }));
    }

    /** He stays longer: all his rooms up to the new day of leaving. @param array<string, mixed> $more as change() @throws HotelException|SalesException longer, taken, shut */
    public static function extend(HotelStay $stay, string $leaveOn, string $userId, ?string $reason = null, array $more = []): HotelStay
    {
        $leaveOn > $stay->leave_on->toDateString() || throw new HotelException('hotel_stays.longer', [], 'leave_on');

        return self::change($stay, ['leave_on' => $leaveOn, 'reason' => $reason] + $more, $userId);
    }

    /** He leaves earlier than was booked; the nights that are not wanted are free again. @throws HotelException shorter, billed */
    public static function shorten(HotelStay $stay, string $leaveOn, string $userId, ?string $reason = null): HotelStay
    {
        $leaveOn < $stay->leave_on->toDateString() || throw new HotelException('hotel_stays.shorter', [], 'leave_on');

        return self::change($stay, ['leave_on' => $leaveOn, 'reason' => $reason], $userId);
    }

    /** The guest is in the house. $day: the day he came, when it is written later. @throws HotelException state, early, days_over, still_in */
    public static function checkIn(HotelStay $stay, string $userId, ?string $day = null): HotelStay
    {
        return DB::transaction(function () use ($stay, $userId, $day) {
            $row = self::lock($stay);

            // Two presses: once.
            if ($row->state === HotelStay::IN) {
                return self::back($stay, $row);
            }

            self::be($row, HotelStay::BOOKED);
            $today = HotelStay::today();
            $day ??= $today;
            ($day > $today || $row->arrive_on->toDateString() > $day) && throw new HotelException('hotel_stays.early', ['day' => self::shownDay($row->arrive_on->toDateString())]);
            $row->leave_on->toDateString() < $day && throw new HotelException('hotel_stays.days_over', ['day' => self::shownDay($row->leave_on->toDateString())]);
            $here = $row->nights()->with('room')->where('night', min(max($day, $row->arrive_on->toDateString()), CarbonImmutable::parse($row->leave_on)->subDay()->toDateString()))->get()->pluck('room');
            $in = Availability::inHouse(Business::query()->findOrFail($row->business_id));

            foreach ($here as $room) {
                if (isset($in[(string) $room->getKey()])) {
                    throw new HotelException('hotel_stays.still_in', ['room' => $room->label(), 'code' => Display::digits($in[(string) $room->getKey()]->code())]);
                }
            }

            $before = self::snapshot($row);
            Operations::transition($row->operation, HotelStay::OPERATION[HotelStay::IN], $day, null, true);
            $row->forceFill(['state' => HotelStay::IN, 'checked_in_at' => self::at($day)])->save();
            self::told($row, 'in', $before, self::snapshot($row), null, $userId);

            return self::back($stay, $row);
        });
    }

    /** Pressed by mistake: he is not here yet. The same day, while no night is billed. @throws HotelException state, in_undo, billed */
    public static function undoCheckIn(HotelStay $stay, string $userId): HotelStay
    {
        return DB::transaction(function () use ($stay, $userId) {
            $row = self::lock($stay);
            self::be($row, HotelStay::IN);
            // The press itself has to be of today, also when it was written for an earlier day.
            $pressed = $row->operation->status_changed_at === null ? null : CarbonImmutable::parse($row->operation->status_changed_at)->setTimezone('Asia/Dhaka')->toDateString();
            $pressed !== HotelStay::today() && throw new HotelException('hotel_stays.in_undo');
            $row->allNights()->whereNotNull('voucher_id')->exists() && throw new HotelException('hotel_stays.billed');
            $before = self::snapshot($row);
            Operations::transition($row->operation, HotelStay::OPERATION[HotelStay::BOOKED], null, (string) __('hotel_stays.papers.in_undone', [], 'bn'), true);
            $row->operation->forceFill(['starts_on' => $row->arrive_on->toDateString()])->save();
            $row->forceFill(['state' => HotelStay::BOOKED, 'checked_in_at' => null])->save();
            self::told($row, 'in_undone', $before, self::snapshot($row), null, $userId);

            return self::back($stay, $row);
        });
    }

    /**
     * The guest has left on $day: nights from that day on were not slept and are free again, also when one of them was billed. Who slept longer than was booked: extend() first. The rooms are not made dirty here (Rooms::dirty).
     *
     * @throws HotelException state, out_day, out_longer
     */
    public static function checkOut(HotelStay $stay, string $day, string $userId): HotelStay
    {
        return DB::transaction(function () use ($stay, $day, $userId) {
            $row = self::lock($stay);

            if ($row->state === HotelStay::OUT) {
                return self::back($stay, $row);
            }

            self::be($row, HotelStay::IN);
            ($day < $row->arrive_on->toDateString() || $day > HotelStay::today()) && throw new HotelException('hotel_stays.out_day', [], 'day');
            $day > $row->leave_on->toDateString() && throw new HotelException('hotel_stays.out_longer', ['day' => self::shownDay($row->leave_on->toDateString())], 'day');
            $before = self::snapshot($row);
            $at = self::at($day);
            self::release($row->nights()->where('night', '>=', $day)->get(), HotelStayNight::LEFT);
            Operations::transition($row->operation, HotelStay::OPERATION[HotelStay::OUT], $day, null, true);
            $row->forceFill(['state' => HotelStay::OUT, 'left_on' => $day, 'checked_out_at' => $at])->save();
            $row->unsetRelation('nights');
            self::told($row, 'out', $before, self::snapshot($row), null, $userId);

            return self::back($stay, $row);
        });
    }

    /** He has not left after all: the nights that were freed are his again, as long as nobody else has them. @throws HotelException state, taken, shut, still_in */
    public static function undoCheckOut(HotelStay $stay, string $reason, ?string $userId): HotelStay
    {
        return self::once(fn () => DB::transaction(function () use ($stay, $reason, $userId) {
            $row = self::lock($stay);
            self::be($row, HotelStay::OUT);
            $before = self::snapshot($row);
            self::retake($row, HotelStayNight::LEFT);
            $in = Availability::inHouse(Business::query()->findOrFail($row->business_id));
            Operations::transition($row->operation, HotelStay::OPERATION[HotelStay::IN], null, self::text($reason, 200) ?? (string) __('hotel_stays.papers.out_undone', [], 'bn'), true);
            $row->forceFill(['state' => HotelStay::IN, 'left_on' => null, 'checked_out_at' => null])->save();

            foreach (self::roomsNow($row->unsetRelation('nights')) as $room) {
                isset($in[(string) $room->getKey()]) && throw new HotelException('hotel_stays.still_in', ['room' => $room->label(), 'code' => Display::digits($in[(string) $room->getKey()]->code())]);
            }

            self::told($row, 'out_undone', $before, self::snapshot($row), $reason, $userId);

            return self::back($stay, $row);
        }));
    }

    /** Called off, or the guest did not come: every night is free again. Money on it is the matter of who calls (StayMoney::callOff). @throws HotelException state, reason, no_show_early, billed */
    public static function cancel(HotelStay $stay, string $state, string $reason, string $userId): HotelStay
    {
        return DB::transaction(function () use ($stay, $state, $reason, $userId) {
            in_array($state, [HotelStay::CANCELLED, HotelStay::NO_SHOW], true) || throw new \InvalidArgumentException('Not a way to call off: '.$state);
            $row = self::lock($stay);

            if ($row->state === $state) {
                return self::back($stay, $row);
            }

            self::be($row, HotelStay::BOOKED);
            $reason = $state === HotelStay::NO_SHOW && blank($reason) ? (string) __('hotel_stays.states.no_show', [], 'bn') : self::reason($reason);
            $state === HotelStay::NO_SHOW && $row->arrive_on->toDateString() > HotelStay::today() && throw new HotelException('hotel_stays.no_show_early', [], 'state');
            $row->nights()->whereNotNull('voucher_id')->exists() && throw new HotelException('hotel_stays.billed');
            $before = self::snapshot($row);
            self::release($row->nights()->get(), HotelStayNight::CANCELLED);
            Operations::transition($row->operation, HotelStay::OPERATION[$state], null, $reason, true);
            $row->forceFill(['state' => $state, 'cancel_reason' => $reason, 'cancelled_at' => now()])->save();
            $row->unsetRelation('nights');
            self::told($row, $state, $before, self::snapshot($row), $reason, $userId);

            return self::back($stay, $row);
        });
    }

    /**
     * These nights stand on a bill, or (null) on none any more. Written by HotelBills, inside its transaction with the stay locked.
     *
     * @param  list<string>  $nightIds
     *
     * @throws HotelException billed one of them stands on a bill already
     */
    public static function billed(array $nightIds, ?string $voucherId): void
    {
        $ids = array_values(array_unique(array_map('strval', $nightIds)));

        if ($ids === []) {
            return;
        }

        $done = HotelStayNight::query()->withoutGlobalScope('business')->whereIn('id', $ids)->when($voucherId !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('voucher_id')->orWhere('voucher_id', $voucherId)))->update(['voucher_id' => $voucherId, 'updated_at' => now()]);
        $done === count($ids) || throw new HotelException('hotel_stays.billed');
    }

    /** The stay as it is now, for nobody else until the transaction ends. */
    public static function lock(HotelStay $stay): HotelStay
    {
        HotelSettings::lock((string) $stay->business_id);

        return HotelStay::query()->withoutGlobalScope('business')->whereKey($stay->getKey())->lockForUpdate()->firstOrFail()->load(['operation', 'party']);
    }

    /** The owner deletes the account: words about guests in the closed businesses go; days and rooms stay with the books. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('hotel_stays')->whereIn('business_id', clone $closed)->update(['note' => null, 'agent_ref' => null, 'cancel_reason' => null]);
        DB::table('hotel_stay_changes')->whereIn('business_id', clone $closed)->update(['reason' => null]);
    }

    // -------------------------------------------------------------- reading

    /** @return Builder<HotelStay> */
    public static function query(Business $business): Builder
    {
        return HotelStay::query()->withoutGlobalScope('business')->where('hotel_stays.business_id', $business->getKey());
    }

    /** One of this business, or 404. */
    public static function find(Business $business, string $id): HotelStay
    {
        return (Str::isUuid($id) ? self::query($business)->with(['operation', 'party', 'nights.room.type'])->find($id) : null) ?? abort(404);
    }

    /** By its number, that of the agent, a room, or the name or mobile of who booked. @return Builder<HotelStay> */
    public static function search(Business $business, string $words): Builder
    {
        $words = trim((string) BanglaInput::digits($words));
        $digits = ltrim((string) preg_replace('/\D/', '', $words), '0');
        $like = '%'.addcslashes(mb_strtolower($words), '\\%_').'%';

        return self::query($business)->where(fn ($q) => $q->whereRaw('lower(hotel_stays.agent_ref) like ?', [$like])->orWhereHas('operation', fn ($o) => $o->whereRaw('lower(code) like ?', [$like]))
            ->orWhereHas('nights.room', fn ($r) => $r->whereRaw('lower(number) = ?', [mb_strtolower($words)]))
            ->orWhereHas('party', fn ($p) => $p->whereRaw('lower(name) like ?', [$like])->when(strlen($digits) >= 4, fn ($w) => $w->orWhere('mobile', 'like', '%'.$digits.'%'))));
    }

    /** The rooms he is in tonight, or was in last. @return Collection<int, HotelRoom> */
    public static function roomsNow(HotelStay $stay): Collection
    {
        $stay->loadMissing('nights.room.type');
        $today = HotelStay::today();
        $night = $stay->nights->map(fn (HotelStayNight $n) => $n->night->toDateString())->filter(fn (string $d) => $d <= $today)->max() ?? $stay->nights->map(fn (HotelStayNight $n) => $n->night->toDateString())->min();

        return $stay->nights->filter(fn (HotelStayNight $n) => $n->night->toDateString() === $night)->pluck('room')->filter()->unique('id')->sortBy('number', SORT_NATURAL)->values();
    }

    /** The rooms a change is about: all of a booking; of a guest in the house those of tonight and later, also one he moves into on the way. @return Collection<int, HotelRoom> */
    public static function roomsAhead(HotelStay $stay): Collection
    {
        $stay->loadMissing('nights.room.type');
        $ids = self::roomIds($stay->nights, $stay->state === HotelStay::IN ? max($stay->arrive_on->toDateString(), HotelStay::today()) : $stay->arrive_on->toDateString());

        return Rooms::sorted($stay->nights->pluck('room')->filter()->unique('id')->filter(fn (HotelRoom $r) => in_array((string) $r->getKey(), $ids, true)));
    }

    /** What the nights that are kept come to, as it was agreed. */
    public static function agreed(HotelStay $stay): int
    {
        return (int) $stay->loadMissing('nights')->nights->sum('price_paisa');
    }

    /**
     * Nights in a row in one room for one price, as a line: "১০৪, ৩ রাত".
     *
     * @return Collection<int, array{room: ?HotelRoom, from: string, to: string, nights: int, price: int, paisa: int, missing: bool, billed: bool}> to: the day after the last night
     */
    public static function lines(HotelStay $stay): Collection
    {
        // Of one that was called off: what had been booked.
        $of = $stay->isOff() ? $stay->allNights()->where('released_why', HotelStayNight::CANCELLED)->with('room.type')->get() : $stay->loadMissing('nights.room.type')->nights;
        $out = [];

        foreach (Rooms::sorted($of->pluck('room')->filter()->unique('id')) as $room) {
            foreach ($of->where('room_id', $room->getKey())->sortBy(fn (HotelStayNight $n) => $n->night->toDateString()) as $night) {
                [$day, $last] = [$night->night->toDateString(), array_key_last($out)];

                if ($last !== null && $out[$last]['room']->is($room) && $out[$last]['to'] === $day && $out[$last]['price'] === $night->price_paisa && $out[$last]['billed'] === $night->isBilled()) {
                    $out[$last]['nights']++;
                    $out[$last]['paisa'] += $night->price_paisa;
                } else {
                    $last = count($out);
                    $out[] = ['room' => $room, 'from' => $day, 'nights' => 1, 'price' => $night->price_paisa, 'paisa' => $night->price_paisa, 'missing' => $night->priceMissing(), 'billed' => $night->isBilled()];
                }

                $out[$last]['to'] = $night->night->addDay()->toDateString();
            }
        }

        return collect($out);
    }

    /** "১৪-০১-২০২৭" out of a day as text. */
    public static function shownDay(string $day): string
    {
        return Display::date(CarbonImmutable::parse($day));
    }

    /** Days, rooms, people and sum, as the history keeps them. @return array<string, mixed> */
    public static function snapshot(HotelStay $row): array
    {
        $nights = $row->nights()->with('room')->get();

        return ['state' => $row->state, 'arrive' => $row->arrive_on->toDateString(), 'leave' => ($row->left_on ?? $row->leave_on)->toDateString(), 'rooms' => $nights->pluck('room.number')->unique()->sort(SORT_NATURAL)->implode(', '),
            'people' => $row->adults.'+'.$row->children, 'people_sum' => $row->people(), 'nights' => $nights->count(), 'total' => (int) $nights->sum('price_paisa')];
    }

    // --------------------------------------------------------------- inside

    /** Two at the same moment: the database lets one through, the other is told. @template T @param \Closure(): T $do @return T @throws HotelException taken_now */
    private static function once(\Closure $do): mixed
    {
        try {
            return $do();
        } catch (UniqueConstraintViolationException $e) {
            throw str_contains($e->getMessage(), 'hotel_stay_nights_once') ? new HotelException('hotel_stays.taken_now', [], 'rooms') : $e;
        }
    }

    /** What an online agent has to do with it is copied by its own module (F). @param array<string, mixed> $data */
    private static function agent(HotelStay $row, array $data, string $userId): void
    {
        $agents = 'App\Modules\HotelAgents\Support\Agents';
        method_exists($agents, 'booked') && $agents::booked($row, $data, $userId);
    }

    /** @param array<string, mixed> $data @return array<string, mixed> @throws HotelException people, agent */
    private static function facts(array $data): array
    {
        $most = (int) HotelSettings::get('people_max');
        [$adults, $children] = [(int) ($data['adults'] ?? 1), (int) ($data['children'] ?? 0)];
        ($adults < 1 || $children < 0 || $adults + $children > $most) && throw new HotelException('hotel_stays.people', [], 'adults');
        $agent = filled($data['agent_id'] ?? null) && Str::isUuid((string) $data['agent_id']) ? strtolower((string) $data['agent_id']) : null;

        return ['adults' => $adults, 'children' => $children, 'asked_by' => $agent !== null ? 'agent' : (in_array($data['asked_by'] ?? null, HotelStay::ASKED_BY, true) ? $data['asked_by'] : 'phone'),
            'agent_id' => $agent, 'agent_ref' => self::text($data['agent_ref'] ?? null, 60), 'note' => self::text($data['note'] ?? null, 500)];
    }

    /** @param array<string, mixed> $data @return array{0: string, 1: string} day of coming, day of leaving @throws HotelException days, day_far, nights_many, in_came */
    private static function days(array $data, ?HotelStay $row = null): array
    {
        $arrive = (string) ($data['arrive_on'] ?? '');
        self::isDay($arrive) || throw new HotelException('hotel_stays.days', [], 'arrive_on');
        $leave = filled($data['nights'] ?? null) ? CarbonImmutable::parse($arrive)->addDays((int) $data['nights'])->toDateString() : (string) ($data['leave_on'] ?? '');
        (! self::isDay($leave) || $leave <= $arrive) && throw new HotelException('hotel_stays.days', [], 'leave_on');
        $today = CarbonImmutable::parse(HotelStay::today());
        $was = $row?->arrive_on->toDateString();
        $row?->state === HotelStay::IN && $arrive !== $was && throw new HotelException('hotel_stays.in_came', [], 'arrive_on');
        $arrive !== $was && ($arrive > $today->addDays((int) HotelSettings::get('ahead_days'))->toDateString() || $arrive < $today->subDays((int) HotelSettings::get('back_days'))->toDateString()) && throw new HotelException('hotel_stays.day_far', [], 'arrive_on');
        $most = (int) HotelSettings::get('nights_max');
        CarbonImmutable::parse($arrive)->diffInDays(CarbonImmutable::parse($leave)) > $most && throw new HotelException('hotel_stays.nights_many', ['n' => Display::number($most)], 'leave_on');

        return [$arrive, $leave];
    }

    private static function isDay(string $day): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $day, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /** Rooms as they were given: ids, or rows with a price for one night. @return array<string, ?int> room id => typed price @throws HotelException rooms_many */
    private static function given(mixed $rooms): array
    {
        $out = [];

        foreach ((array) $rooms as $one) {
            $id = strtolower((string) (is_array($one) ? ($one['room_id'] ?? '') : $one));
            Str::isUuid($id) && $out[$id] = is_array($one) && isset($one['price_paisa']) ? (int) $one['price_paisa'] : null;
        }

        $most = (int) HotelSettings::get('rooms_per_stay');
        count($out) > $most && throw new HotelException('hotel_stays.rooms_many', ['n' => Display::number($most)], 'rooms');

        return $out;
    }

    /** The rooms, locked in the order of their ids; one that is put away only when it is $has already. @param list<string> $ids @param list<string> $has @return Collection<int, HotelRoom> @throws HotelException room */
    private static function lockRooms(Business $business, array $ids, array $has = []): Collection
    {
        $ids = array_values(array_unique($ids));
        $rooms = Rooms::query($business)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->load('type.rates');
        ($rooms->count() !== count($ids) || $rooms->contains(fn (HotelRoom $r) => ! $r->isActive() && ! in_array((string) $r->getKey(), $has, true))) && throw new HotelException('hotel_stays.room', [], 'rooms');

        return $rooms;
    }

    /** The rooms a change starts from: those of tonight and later; when none is left (all nights are over), those of the last night. @return list<string> */
    private static function roomIds(Collection $kept, string $floor): array
    {
        $later = $kept->filter(fn (HotelStayNight $n) => $n->night->toDateString() >= $floor);
        $last = $kept->max(fn (HotelStayNight $n) => $n->night->toDateString());
        // Longer, after a room was given up on the way: only the rooms of the last night go on.
        $of = $later->isEmpty() ? $kept->filter(fn (HotelStayNight $n) => $n->night->toDateString() === $last) : $later;

        return $of->pluck('room_id')->map(fn ($id) => (string) $id)->unique()->values()->all();
    }

    /**
     * Nights in a room are his. $agreed: the price was agreed before and is only carried on.
     *
     * @param  list<string>  $nights
     *
     * @throws HotelException|SalesException taken, shut, price_right, price_sees
     */
    private static function take(HotelStay $row, HotelRoom $room, array $nights, ?int $typed, array $data, string $userId, bool $agreed = false): void
    {
        self::isFree($room, $nights);
        $list = array_combine($nights, array_map(fn (string $n) => Rates::price($room->type, $n), $nights));
        $typed === null || $agreed || self::mayPrice($row->business_id, $room, $list, $typed, $data, $userId);

        foreach ($nights as $night) {
            (new HotelStayNight)->forceFill(['stay_id' => $row->getKey(), 'business_id' => $row->business_id, 'room_id' => $room->getKey(), 'night' => $night, 'list_paisa' => $list[$night], 'price_paisa' => $typed ?? $list[$night] ?? 0])->save();
        }
    }

    /** Another price for nights he has already. @param Collection<int, HotelStayNight> $nights */
    private static function reprice(Business $business, HotelRoom $room, Collection $nights, int $typed, array $data, string $userId): void
    {
        $other = $nights->filter(fn (HotelStayNight $n) => $n->price_paisa !== $typed);

        if ($other->isEmpty()) {
            return;
        }

        self::mayPrice((string) $business->getKey(), $room, $nights->mapWithKeys(fn (HotelStayNight $n) => [$n->night->toDateString() => $n->list_paisa])->all(), $typed, $data, $userId);
        $other->each(fn (HotelStayNight $n) => $n->forceFill(['price_paisa' => $typed])->save());
    }

    /**
     * Who may write a price: where the list has none, who sees sums; a lower one within the discount limit; any other one with own_price.
     *
     * @param  array<string, ?int>  $list
     *
     * @throws HotelException|SalesException price, price_sees, price_right
     */
    private static function mayPrice(string $businessId, HotelRoom $room, array $list, int $typed, array $data, string $userId): void
    {
        ($typed < 0 || $typed > (int) HotelSettings::get('price_max') * 100) && throw new HotelException('hotel_stays.price', [], 'rooms');
        $known = array_filter($list, fn (?int $p) => $p !== null);

        if (! array_filter($list, fn (?int $p) => $p !== $typed) || ! empty($data['own_price'])) {
            return;
        }

        empty($data['sees']) && throw new HotelException('hotel_stays.price_sees', [], 'rooms');
        $up = array_filter($known, fn (int $p) => $typed > $p);
        $up !== [] && throw new HotelException('hotel_stays.price_right', ['room' => $room->label()], 'rooms');
        $down = array_sum($known) - $typed * count($known);
        $down > 0 && DiscountLimits::check(Business::query()->findOrFail($businessId), $userId, array_sum($known), $down);
    }

    /** @param list<string> $nights @throws HotelException shut, taken */
    private static function isFree(HotelRoom $room, array $nights): void
    {
        $shut = $room->shuts()->touching(min($nights), max($nights))->get()->first(fn ($s) => collect($nights)->contains(fn (string $n) => $s->covers($n)));
        $shut === null || throw new HotelException('hotel_stays.shut', ['room' => $room->label(), 'days' => $shut->daysLabel(), 'why' => $shut->why], 'rooms');
        $other = HotelStayNight::query()->withoutGlobalScope('business')->kept()->where('room_id', $room->getKey())->whereIn('night', $nights)->with('stay.operation')->orderBy('night')->first();
        $other === null || throw new HotelException('hotel_stays.taken', ['room' => $room->label(), 'day' => Display::date($other->night), 'code' => Display::digits((string) $other->stay?->code())], 'rooms');
    }

    /** A guest of the house cannot go into a room that another one has not left yet, though its night is free by the book. @throws HotelException still_in */
    private static function nobodyIn(Business $business, HotelStay $row, HotelRoom $room, string $field): void
    {
        $in = $row->state === HotelStay::IN ? Availability::inHouse($business, (string) $row->getKey())[(string) $room->getKey()] ?? null : null;
        $in === null || throw new HotelException('hotel_stays.still_in', ['room' => $room->label(), 'code' => Display::digits($in->code())], $field);
    }

    /** @param Collection<int, HotelStayNight> $nights */
    private static function release(Collection $nights, string $why): void
    {
        $nights->isEmpty() || HotelStayNight::query()->withoutGlobalScope('business')->whereIn('id', $nights->modelKeys())->update(['released_at' => now(), 'released_why' => $why, 'updated_at' => now()]);
    }

    /** Nights that were freed when he left are his again. @throws HotelException taken, shut */
    private static function retake(HotelStay $row, string $why): void
    {
        $nights = $row->allNights()->where('released_why', $why)->with('room')->get();
        $nights->isEmpty() || Rooms::query(Business::query()->findOrFail($row->business_id))->whereIn('id', $nights->pluck('room_id')->unique()->all())->orderBy('id')->lockForUpdate()->get();
        $nights->groupBy('room_id')->each(fn (Collection $of) => self::isFree($of->first()->room, $of->map(fn (HotelStayNight $n) => $n->night->toDateString())->all()));
        $nights->isEmpty() || HotelStayNight::query()->withoutGlobalScope('business')->whereIn('id', $nights->modelKeys())->update(['released_at' => null, 'released_why' => null, 'updated_at' => now()]);
    }

    /** @param Collection<int, HotelRoom> $rooms @throws HotelException fits */
    private static function fits(Collection $rooms, int $people, bool $yes): void
    {
        $fit = $rooms->map(fn (HotelRoom $r) => $r->type?->guests_fit);

        if (! $yes && ! $fit->contains(null) && $people > $fit->sum()) {
            throw new HotelException('hotel_stays.fits', ['n' => Display::number($fit->sum()), 'people' => Display::number($people)], 'fits');
        }
    }

    /** @throws HotelException */
    private static function customer(Business $business, array $data): Party
    {
        try {
            return Customers::of($business, $data);
        } catch (TailorException $e) {
            throw new HotelException('hotel_stays.party_'.$e->reason(), $e->values, $e->field);
        }
    }

    /** Written in the history, and in the audit log without the sum. @param array<string, mixed> $before @param array<string, mixed> $after */
    private static function told(HotelStay $row, string $what, array $before, array $after, mixed $reason, ?string $userId): void
    {
        $reason = self::text($reason, 200);
        unset($before['people_sum'], $after['people_sum']);

        if ($before === $after) {
            return;
        }

        (new HotelStayChange)->forceFill(['stay_id' => $row->getKey(), 'business_id' => $row->business_id, 'what' => $what, 'before' => array_diff_assoc($before, $after), 'after' => array_diff_assoc($after, $before), 'reason' => $reason, 'created_by' => $userId])->save();
        Audit::record('service.hotel.booking.'.($what === 'changed' ? 'updated' : $what), $row->operation, summary: __('hotel_stays.audit.'.$what, ['code' => $row->code()], 'bn'), changes: Audit::compare(array_diff_key($before, ['total' => 1]), array_diff_key($after, ['total' => 1])),
            meta: array_filter(['reason' => $reason, 'sum_changed' => $before['total'] !== $after['total']]), business: (string) $row->business_id);
    }

    /** @throws HotelException state */
    private static function open(HotelStay $row): void
    {
        $row->isOpen() || throw new HotelException('hotel_stays.state', ['state' => $row->stateLabel()]);
    }

    /** @throws HotelException state */
    private static function be(HotelStay $row, string $state): void
    {
        $row->state === $state || throw new HotelException('hotel_stays.state', ['state' => $row->stateLabel()]);
    }

    /** @throws HotelException reason */
    private static function reason(string $reason): string
    {
        $reason = self::text($reason, 200);

        return $reason !== null && mb_strlen($reason) >= 2 ? $reason : throw new HotelException('hotel_stays.reason', [], 'reason');
    }

    /** Now, or the same hour of an earlier day that is written later. */
    private static function at(string $day): CarbonImmutable
    {
        $now = CarbonImmutable::now('Asia/Dhaka');

        // Written to the database as a time of the app, not of Dhaka.
        return ($day === $now->toDateString() ? $now : CarbonImmutable::parse($day.' '.$now->format('H:i'), 'Asia/Dhaka'))->setTimezone((string) config('app.timezone'));
    }

    /** Every night from the day of coming; the day of leaving has none. @return list<string> */
    private static function range(string $from, string $to): array
    {
        $out = [];

        for ($day = CarbonImmutable::parse($from); $day->toDateString() < $to; $day = $day->addDay()) {
            $out[] = $day->toDateString();
        }

        return $out;
    }

    /** "রুম ১০৪, ১০৫": the name of the operation; no name of a guest. @param Collection<int, HotelRoom> $rooms */
    private static function title(Collection $rooms): string
    {
        return mb_substr((string) __('hotel_stays.title_op', ['rooms' => Rooms::sorted($rooms)->pluck('number')->implode(', ')], 'bn'), 0, 120);
    }

    private static function back(HotelStay $stay, HotelStay $row): HotelStay
    {
        return $stay->setRawAttributes($row->getAttributes(), true)->setRelations([]);
    }

    private static function text(mixed $value, int $max): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
