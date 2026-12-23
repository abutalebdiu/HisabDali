<?php

namespace App\Modules\TravelBookings\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\Operations\Support\Operations;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\Sales\Support\SalesException;
use App\Modules\TravelBookings\Models\TravelBooking;
use App\Modules\TravelBookings\Models\TravelBookingLine;
use App\Modules\Travellers\Models\Traveller;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\TravelPackages\Models\TravelPrice;
use App\Modules\TravelPackages\Support\Groups;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

/**
 * M44.03 Bookings in a group: made, changed before the journey, moved up
 * from the waiting list, named, cancelled. The only writer of
 * travel_bookings and travel_booking_lines.
 *
 * Seats are given while the row of the group is locked (Groups::lock), so
 * two people at once never sell the last one twice. The order of locks is
 * always the group first (the smaller id first when there are two), then the
 * booking. A booking keeps the price it was made with; only a person who
 * changes it brings in today's price. Added by hand (batch 27).
 */
final class Bookings
{
    /** Seats held in a group; waiting and cancelled bookings hold none. */
    public static function taken(TravelGroup $group): int
    {
        return Groups::seatsTaken($group);
    }

    /** The booking read again under a lock, with operation, group and customer. */
    public static function lock(TravelBooking $booking): TravelBooking
    {
        return TravelBooking::query()->withoutGlobalScope('business')->whereKey($booking->getKey())->lockForUpdate()->firstOrFail()->load(['operation', 'group', 'party']);
    }

    /** @throws BookingException form */
    public static function key(mixed $key): string
    {
        return is_string($key) && Str::isUuid($key) ? strtolower($key) : throw new BookingException('form');
    }

    // -------------------------------------------------------------- new one

    /**
     * A new booking. The same form sent twice gives the first one back.
     *
     * @param  array<string, mixed>  $data  group_id, party_id or name and mobile, same_person, counts (price id => people), discount_paisa, note,
     *                                      plan (as Dues::plan), wait (may go on the waiting list), key, pay ({amount, account, day} or null)
     *
     * @throws BookingException|SalesException
     */
    public static function make(Business $business, array $data, string $userId): TravelBooking
    {
        $key = self::key($data['key'] ?? null);

        return DB::transaction(function () use ($business, $data, $userId, $key) {
            // The group first: the second of two presses waits here and then sees the first one.
            $group = self::group($business, (string) ($data['group_id'] ?? ''));
            $before = TravelBooking::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $key)->first();

            if ($before !== null) {
                return $before;
            }

            self::openOrFail($group);
            $lines = self::newLines($group, (array) ($data['counts'] ?? []));

            if ($lines === []) {
                throw new BookingException('nobody', [], 'counts');
            }

            $goods = array_sum(array_column($lines, 'price_paisa'));
            $discount = max(0, (int) ($data['discount_paisa'] ?? 0));
            self::discountOrFail($business, $userId, $goods, $discount, 0);
            $rows = Dues::plan($goods - $discount, (array) ($data['plan'] ?? []));
            $need = count(array_filter($lines, fn (array $l) => $l['takes_seat']));
            $left = Groups::seatsLeft($group);

            if ($need > $left && ! ($data['wait'] ?? false)) {
                throw new BookingException('no_seats', ['need' => Display::number($need), 'left' => Display::number($left)], 'wait');
            }

            $party = self::customer($business, $data);
            $operation = Operations::create($business, Operation::TRAVEL_BOOKING, [
                'title' => self::title($group, $party), 'planned_start_on' => BookingSettings::today(), 'planned_end_on' => $group->returns_on->toDateString(), 'party_id' => $party->getKey(), 'planned_amount_paisa' => $goods - $discount,
            ], $userId);
            $booking = new TravelBooking;
            $booking->forceFill([
                'business_id' => $business->getKey(), 'operation_id' => $operation->getKey(), 'group_id' => $group->getKey(), 'party_id' => $party->getKey(), 'state' => TravelBooking::WAITING,
                'goods_paisa' => $goods, 'discount_paisa' => $discount, 'total_paisa' => $goods - $discount, 'note' => self::text($data['note'] ?? null, 500), 'form_key' => $key, 'created_by' => $userId,
            ])->save();
            $booking->setRelation('operation', $operation)->setRelation('group', $group)->setRelation('party', $party);
            self::writeLines($booking, $lines, 0);
            Dues::write($booking, $rows);
            Audit::record('service.travel.booking.created', $operation, summary: __('travel_bookings.audit.created', ['code' => $operation->code, 'group' => $group->name, 'count' => Display::number(count($lines))], 'bn'), meta: ['total_paisa' => $booking->total_paisa, 'discount_paisa' => $discount], business: $business);

            if ($need <= $left) {
                self::step($booking, TravelBooking::ACTIVE);
                DueSchedule::sync($booking);
            }

            // Money of the same form: only a booking with its seats takes any.
            if (($pay = $data['pay'] ?? null) !== null && $booking->state === TravelBooking::ACTIVE) {
                Payments::receive($booking, (int) $pay['amount'], (string) $pay['account'], (string) $pay['day'], Uuid::uuid5($key, 'pay')->toString(), $userId);
            }

            return $booking;
        });
    }

    // ------------------------------------------------------------- changing

    /**
     * What a change would make of the booking, without writing anything: the
     * page shows it first, change() takes it only while it still is the same.
     *
     * @param  array<string, mixed>  $data  group_id, lines (line id => {price_id: ?string, out: bool}), counts (more people, price id => n), discount_paisa, note
     * @return array{group: TravelGroup, moved: bool, lines: list<array<string, mixed>>, new: list<array<string, mixed>>, goods: int, discount: int, total: int, was: int, paid: int, over: int, before: list<array{due_on: string, paisa: int}>, after: list<array{due_on: string, paisa: int}>, seats: int, changed: bool, seen: string}
     *
     * @throws BookingException
     */
    public static function draft(TravelBooking $booking, array $data): array
    {
        if (! $booking->isOpen()) {
            throw new BookingException('state', ['state' => $booking->stateLabel()]);
        }

        $old = $booking->group;
        $groupId = (string) ($data['group_id'] ?? $booking->group_id);
        $moved = $groupId !== (string) $booking->group_id;
        $group = $moved ? (Str::isUuid($groupId) ? TravelGroup::query()->withoutGlobalScope('business')->where('business_id', $booking->business_id)->find($groupId) : null) : $old;
        $group ?? throw new BookingException('group', [], 'group_id');
        $moved ? self::openOrFail($group) : self::notLeft($group);
        $prices = $group->prices()->get()->keyBy(fn (TravelPrice $p) => (string) $p->getKey());
        $lines = [];

        foreach ($booking->lines()->get() as $line) {
            $given = (array) (($data['lines'] ?? [])[(string) $line->getKey()] ?? []);

            if ($given['out'] ?? false) {
                $lines[] = ['line' => $line, 'out' => true];

                continue;
            }

            $priceId = (string) ($given['price_id'] ?? '');
            $same = $priceId === '' || $priceId === (string) $line->price_id;

            if ($moved && $same) {
                throw new BookingException('new_price', ['who' => $line->priceLabel()], 'lines.'.$line->getKey().'.price_id');
            }

            // The same price stays as it was agreed, whatever the group asks today.
            $lines[] = ['line' => $line, 'out' => false] + ($same ? $line->only(['price_id', 'price_name', 'for_whom', 'takes_seat', 'price_paisa']) : self::priceOf($prices->get($priceId), 'lines.'.$line->getKey().'.price_id'));
        }

        $new = self::newLines($group, (array) ($data['counts'] ?? []));
        $stay = [...array_values(array_filter($lines, fn (array $l) => ! $l['out'])), ...$new];

        if ($stay === []) {
            throw new BookingException('nobody_left', [], 'lines');
        }
        if (count($stay) > (int) BookingSettings::get('max_people')) {
            throw new BookingException('many', ['max' => Display::number((int) BookingSettings::get('max_people'))], 'counts');
        }

        $goods = (int) array_sum(array_column($stay, 'price_paisa'));
        $discount = max(0, (int) ($data['discount_paisa'] ?? $booking->discount_paisa));

        if ($discount > $goods) {
            throw new BookingException('discount_whole', ['amount' => Money::show($goods)], 'discount');
        }

        $paid = Payments::of($booking)['held'];
        $before = Dues::rows($booking->dues()->get());
        $after = Dues::share($before, $paid, $goods - $discount, BookingSettings::today(), $group->departs_on->toDateString());
        $seats = count(array_filter($stay, fn (array $l) => $l['takes_seat']));
        $held = $booking->state === TravelBooking::ACTIVE && ! $moved ? $booking->lines()->where('takes_seat', true)->count() : 0;

        if ($booking->state === TravelBooking::ACTIVE && $seats - $held > ($left = Groups::seatsLeft($group))) {
            throw new BookingException('no_seats_change', ['need' => Display::number($seats - $held), 'left' => Display::number($left)], $moved ? 'group_id' : 'counts');
        }

        $note = array_key_exists('note', $data) ? self::text($data['note'], 500) : $booking->note;
        $facts = [$groupId, array_map(fn (array $l) => [(string) $l['line']->getKey(), $l['out'], (string) ($l['price_id'] ?? ''), $l['price_paisa'] ?? 0], $lines), array_map(fn (array $l) => [$l['price_id'], $l['price_paisa']], $new), $goods, $discount, $after];

        return ['group' => $group, 'moved' => $moved, 'lines' => $lines, 'new' => $new, 'goods' => $goods, 'discount' => $discount, 'total' => $goods - $discount, 'was' => $booking->total_paisa, 'paid' => $paid, 'over' => max(0, $paid - ($goods - $discount)),
            'before' => $before, 'after' => $after, 'seats' => $seats, 'note' => $note, 'seen' => hash('sha256', (string) json_encode($facts)),
            'changed' => $moved || $new !== [] || $discount !== $booking->discount_paisa || $note !== $booking->note || collect($lines)->contains(fn (array $l) => $l['out'] || (string) $l['price_id'] !== (string) $l['line']->price_id)];
    }

    /**
     * The change is written, when it is what the person saw.
     *
     * @param  array<string, mixed>  $data  as draft()
     * @param  string  $seen  draft()['seen'] of the page before
     *
     * @throws BookingException|SalesException see_again: something else changed meanwhile
     */
    public static function change(TravelBooking $booking, array $data, string $seen, string $userId): TravelBooking
    {
        return DB::transaction(function () use ($booking, $data, $seen, $userId) {
            self::lockGroups($booking, (string) ($data['group_id'] ?? $booking->group_id));
            $row = self::lock($booking);
            $draft = self::draft($row, $data);

            if (! $draft['changed']) {
                return $row;
            }
            if (! hash_equals($draft['seen'], $seen)) {
                throw new BookingException('see_again');
            }

            $business = Business::query()->findOrFail($row->business_id);
            self::discountOrFail($business, $userId, $draft['goods'], $draft['discount'], $row->discount_paisa, $row->goods_paisa);
            $was = ['group' => $row->group->label(), 'people' => $row->lines()->count(), 'total' => Money::toTaka($row->total_paisa), 'discount' => Money::toTaka($row->discount_paisa), 'dues' => Dues::text($draft['before']), 'note' => $row->note === null ? null : '•'];

            foreach ($draft['lines'] as $one) {
                $one['line']->forceFill($one['out'] ? ['state' => TravelBookingLine::OUT] : array_intersect_key($one, array_flip(['price_id', 'price_name', 'for_whom', 'takes_seat', 'price_paisa'])))->save();
            }

            self::writeLines($row, $draft['new'], (int) $row->allLines()->max('sort') + 1);
            $row->forceFill(['group_id' => $draft['group']->getKey(), 'goods_paisa' => $draft['goods'], 'discount_paisa' => $draft['discount'], 'total_paisa' => $draft['total'], 'note' => $draft['note']])->save();
            $row->setRelation('group', $draft['group'])->unsetRelation('lines');
            $draft['moved'] && self::twiceOrFail($row, $row->lines()->whereNotNull('traveller_id')->pluck('traveller_id')->all());
            Dues::write($row, $draft['after']);
            $row->operation->forceFill(['title' => self::title($draft['group'], $row->party), 'planned_end_on' => $draft['group']->returns_on->toDateString(), 'planned_amount_paisa' => $draft['total']])->save();
            DueSchedule::sync($row);
            $now = ['group' => $draft['group']->label(), 'people' => $row->lines()->count(), 'total' => Money::toTaka($row->total_paisa), 'discount' => Money::toTaka($row->discount_paisa), 'dues' => Dues::text($draft['after']), 'note' => $row->note === null ? null : '•'];
            Audit::record('service.travel.booking.updated', $row->operation, summary: __('travel_bookings.audit.changed', ['code' => $row->number()], 'bn'), changes: Audit::compare($was, $now), business: $business);

            return $row;
        });
    }

    /**
     * Who travels: a traveller of the agency, or a name for now. A traveller
     * is only once in a group.
     *
     * @param  array<string, array{traveller_id?: ?string, name?: ?string}>  $who  by line id
     *
     * @throws BookingException state, traveller, traveller_twice
     */
    public static function name(TravelBooking $booking, array $who, string $userId): TravelBooking
    {
        return DB::transaction(function () use ($booking, $who) {
            self::lockGroups($booking);
            $row = self::lock($booking);

            if ($row->state === TravelBooking::CANCELLED) {
                throw new BookingException('state', ['state' => $row->stateLabel()]);
            }

            $lines = $row->lines()->get()->keyBy(fn (TravelBookingLine $l) => (string) $l->getKey());
            $ids = array_values(array_filter(array_map(fn (array $w) => $w['traveller_id'] ?? null, $who)));
            $travellers = Traveller::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->whereIn('id', array_filter($ids, Str::isUuid(...)))->get()->keyBy(fn (Traveller $t) => (string) $t->getKey());
            $n = 0;

            foreach ($who as $lineId => $given) {
                if (($line = $lines->get((string) $lineId)) === null) {
                    continue;
                }

                $id = $given['traveller_id'] ?? null;

                if (filled($id) && $travellers->get($id) === null) {
                    throw new BookingException('traveller', [], 'who.'.$lineId.'.traveller_id');
                }

                $line->forceFill(['traveller_id' => filled($id) ? $id : null, 'name' => filled($id) ? null : self::text($given['name'] ?? null, 100)]);
                $n += $line->isDirty() ? 1 : 0;
                $line->save();
            }

            $row->unsetRelation('lines');
            self::twiceOrFail($row, $row->lines()->whereNotNull('traveller_id')->pluck('traveller_id')->all());
            // How many, never who: the names stand on the page.
            $n > 0 && Audit::record('service.travel.booking.named', $row->operation, summary: __('travel_bookings.audit.named', ['code' => $row->number(), 'count' => Display::number($n)], 'bn'), business: (string) $row->business_id);

            return $row;
        });
    }

    // --------------------------------------------------- waiting, cancelling

    /** Waiting bookings of a group, who came first stands first. @return Collection<int, TravelBooking> */
    public static function waiting(TravelGroup $group): Collection
    {
        return TravelBooking::query()->withoutGlobalScope('business')->where('group_id', $group->getKey())->where('state', TravelBooking::WAITING)->with(['operation', 'party', 'lines'])->orderBy('created_at')->orderBy('id')->get();
    }

    /** The first of the waiting whose people all fit now, or null. */
    public static function nextInLine(TravelGroup $group): ?TravelBooking
    {
        $left = Groups::seatsLeft($group);

        return self::waiting($group)->first(fn (TravelBooking $b) => $b->lines->where('takes_seat', true)->count() <= $left);
    }

    /**
     * A free seat for somebody who waits, by the press of a person. The
     * first in the list whose people fit; another one only when the person
     * says so ($over).
     *
     * @throws BookingException state, no_seats_change, not_first
     */
    public static function seat(TravelBooking $booking, bool $over, string $userId): TravelBooking
    {
        return DB::transaction(function () use ($booking, $over) {
            self::lockGroups($booking);
            $row = self::lock($booking);

            if ($row->state !== TravelBooking::WAITING) {
                throw new BookingException('state', ['state' => $row->stateLabel()]);
            }

            self::notLeft($row->group);
            $need = $row->lines()->where('takes_seat', true)->count();

            if ($need > ($left = Groups::seatsLeft($row->group))) {
                throw new BookingException('no_seats_change', ['need' => Display::number($need), 'left' => Display::number($left)]);
            }

            if (! $over && ($first = self::nextInLine($row->group)) !== null && ! $first->is($row)) {
                throw new BookingException('not_first', ['code' => Display::digits($first->number()), 'name' => (string) $first->party?->name], 'over');
            }

            self::step($row, TravelBooking::ACTIVE);
            DueSchedule::sync($row);

            return $row;
        });
    }

    /** Cancelled: the seats are free at once, what was paid stays owed to the customer (Payments::giveBack). @throws BookingException */
    public static function cancel(TravelBooking $booking, string $reason, string $userId): TravelBooking
    {
        return DB::transaction(function () use ($booking, $reason) {
            self::lockGroups($booking);
            $row = self::lock($booking);

            if (! $row->isOpen()) {
                throw new BookingException('state', ['state' => $row->stateLabel()]);
            }

            self::step($row, TravelBooking::CANCELLED, $reason);
            $row->forceFill(['cancel_reason' => mb_substr(trim($reason), 0, 250), 'cancelled_at' => now()])->save();
            DueSchedule::sync($row);

            return $row;
        });
    }

    /**
     * Called by Groups::move in its transaction, with the group locked: when
     * it leaves, its bookings have travelled and (by the setting) become
     * income; set back, all of that is taken back.
     *
     * @throws BookingException|VoucherException
     */
    public static function groupMoved(TravelGroup $group, string $from, string $to, string $userId): void
    {
        $of = fn (string $state) => TravelBooking::query()->withoutGlobalScope('business')->where('group_id', $group->getKey())->where('state', $state)->with(['operation', 'party', 'group'])->orderBy('id')->lockForUpdate()->get();

        if ($from === TravelGroup::ACTIVE && $to === TravelGroup::TRAVELLING) {
            $of(TravelBooking::ACTIVE)->each(fn (TravelBooking $b) => self::step($b, TravelBooking::COMPLETED));

            if (BookingSettings::of(Business::query()->findOrFail($group->business_id))['booking_income_auto']) {
                Payments::income($group, $userId);
            }
        } elseif ($from === TravelGroup::TRAVELLING && $to === TravelGroup::ACTIVE) {
            $bookings = $of(TravelBooking::COMPLETED);

            if (VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner() && $bookings->contains(fn (TravelBooking $b) => $b->isIncome())) {
                throw new VoucherException('owner_must_reverse', (string) __('vouchers.owner_must_reverse'));
            }

            Payments::incomeBack($group, (string) __('travel_bookings.set_back', [], 'bn'), $userId);
            $bookings->each(fn (TravelBooking $b) => self::step(self::lock($b), TravelBooking::ACTIVE));
        }
    }

    /** The owner deletes the account: names typed for now and notes of the closed agencies go; travellers are cleared by their own module. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->select('id');
        DB::table('travel_booking_lines')->whereIn('business_id', $closed)->whereNotNull('name')->update(['name' => null, 'updated_at' => now()]);
        DB::table('travel_bookings')->whereIn('business_id', $closed)->where(fn ($q) => $q->whereNotNull('note')->orWhereNotNull('cancel_reason'))->update(['note' => null, 'cancel_reason' => null, 'updated_at' => now()]);
    }

    // ------------------------------------------------------------------ steps

    /** Booking and operation always say the same. */
    private static function step(TravelBooking $row, string $to, ?string $reason = null): void
    {
        // A cancelled booking needs its reason; the other steps are the system's.
        Operations::transition($row->operation, $to, null, $reason, $to !== TravelBooking::CANCELLED);
        $row->forceFill(['state' => $to])->save();
    }

    private static function group(Business $business, string $id): TravelGroup
    {
        $group = Str::isUuid($id) ? TravelGroup::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($id) : null;

        return Groups::lock($group ?? throw new BookingException('group', [], 'group_id'));
    }

    /** The group of the booking and the one it goes to, always in the same order. */
    private static function lockGroups(TravelBooking $booking, ?string $other = null): void
    {
        // Read again: the page may be older than a change of the group.
        $now = (string) TravelBooking::query()->withoutGlobalScope('business')->whereKey($booking->getKey())->value('group_id');

        TravelGroup::query()->withoutGlobalScope('business')->where('business_id', $booking->business_id)->whereIn('id', array_filter(array_unique([$now, (string) $other]), Str::isUuid(...)))->orderBy('id')->lockForUpdate()->get();
    }

    private static function openOrFail(TravelGroup $group): void
    {
        if (! $group->takesBookings()) {
            throw new BookingException('group_closed', ['group' => $group->label()], 'group_id');
        }
    }

    private static function notLeft(TravelGroup $group): void
    {
        if ($group->state !== TravelGroup::ACTIVE) {
            throw new BookingException('group_gone', ['group' => $group->label(), 'state' => $group->stateLabel()]);
        }
    }

    /** @param array<string, mixed> $counts price id => people @return list<array<string, mixed>> one row for each person */
    private static function newLines(TravelGroup $group, array $counts): array
    {
        $counts = array_filter(array_map('intval', $counts), fn (int $n) => $n > 0);

        if (array_sum($counts) > (int) BookingSettings::get('max_people')) {
            throw new BookingException('many', ['max' => Display::number((int) BookingSettings::get('max_people'))], 'counts');
        }

        $prices = $counts === [] ? collect() : $group->prices()->get()->keyBy(fn (TravelPrice $p) => (string) $p->getKey());
        $out = [];

        foreach ($prices as $id => $price) {
            for ($i = 0; $i < ($counts[$id] ?? 0); $i++) {
                $out[] = self::priceOf($price, 'counts.'.$id);
            }
        }

        return count($out) === array_sum($counts) ? $out : throw new BookingException('price', [], 'counts');
    }

    /** @return array{price_id: string, price_name: ?string, for_whom: string, takes_seat: bool, price_paisa: int} */
    private static function priceOf(?TravelPrice $price, string $field): array
    {
        if ($price === null || ! $price->active) {
            throw new BookingException('price', [], $field);
        }

        return ['price_id' => (string) $price->getKey(), 'price_name' => $price->name, 'for_whom' => $price->for_whom, 'takes_seat' => $price->takes_seat, 'price_paisa' => (int) $price->price_paisa];
    }

    /** @param list<array<string, mixed>> $lines */
    private static function writeLines(TravelBooking $booking, array $lines, int $sort): void
    {
        foreach ($lines as $i => $line) {
            (new TravelBookingLine)->forceFill($line + ['business_id' => $booking->business_id, 'booking_id' => $booking->getKey(), 'state' => TravelBookingLine::IN, 'sort' => $sort + $i])->save();
        }
    }

    /** More off than before needs the person's right (DiscountLimits, as at a sale); so does the same sum off fewer people, a greater part of the price (batch 28). */
    private static function discountOrFail(Business $business, string $userId, int $goods, int $discount, int $was, int $wasGoods = 0): void
    {
        if ($discount > $goods) {
            throw new BookingException('discount_whole', ['amount' => Money::show($goods)], 'discount');
        }

        $more = $discount > $was || ($goods < $wasGoods && $discount * $wasGoods > $was * $goods);
        $more && DiscountLimits::check($business, $userId, $goods, $discount);
    }

    /** @param list<mixed> $ids */
    private static function twiceOrFail(TravelBooking $booking, array $ids): void
    {
        $ids = array_map('strval', $ids);
        $other = $ids === [] ? null : TravelBookingLine::query()->withoutGlobalScope('business')->join('travel_bookings as b', 'b.id', '=', 'travel_booking_lines.booking_id')->join('operations as o', 'o.id', '=', 'b.operation_id')
            ->where('b.group_id', $booking->group_id)->where('b.state', '!=', TravelBooking::CANCELLED)->where('b.id', '!=', $booking->getKey())->where('travel_booking_lines.state', TravelBookingLine::IN)->whereIn('travel_booking_lines.traveller_id', $ids)->value('o.code');

        if ($other !== null || count($ids) !== count(array_unique($ids))) {
            throw new BookingException('traveller_twice', ['code' => Display::digits((string) ($other ?? $booking->number()))], 'who');
        }
    }

    /** One picked, one with this mobile, or a new one. A mobile that stands under another name is asked about once. */
    private static function customer(Business $business, array $data): Party
    {
        $id = (string) $business->getKey();
        $find = fn () => Party::query()->withoutGlobalScope('business')->where('business_id', $id)->where('status', Party::ACTIVE);

        if (filled($data['party_id'] ?? null)) {
            $party = Str::isUuid($data['party_id']) ? $find()->find($data['party_id']) : null;
            $party ?? throw new BookingException('customer', [], 'party_id');
        } else {
            [$name, $mobile] = [trim((string) ($data['name'] ?? '')), $data['mobile'] ?? null];

            if (mb_strlen($name) < 2 || blank($mobile)) {
                throw new BookingException('customer', [], blank($mobile) ? 'mobile' : 'name');
            }

            // Two bookings of a new customer at once make one party.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['travel.customer:'.$id]);
            $party = $find()->where('mobile', $mobile)->first();

            if ($party !== null && ! ($data['same_person'] ?? false) && self::flat((string) $party->name) !== self::flat($name)) {
                throw new BookingException('same_person', ['name' => $party->name], 'same_person');
            }

            if ($party === null) {
                $party = new Party(['name' => mb_substr($name, 0, 100), 'mobile' => $mobile]);
                $party->forceFill(['business_id' => $id])->save();
                Audit::record('core.party.party.created', $party, summary: __('travel_bookings.audit.party', ['name' => $party->name], 'bn'), meta: ['roles' => ['customer']], business: $business);
            }
        }

        CategoryVouchers::giveRole((string) $party->getKey(), 'customer');

        return $party;
    }

    private static function title(TravelGroup $group, Party $party): string
    {
        return mb_substr($party->name.': '.$group->name, 0, 120);
    }

    private static function text(mixed $value, int $max): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    private static function flat(string $name): string
    {
        return mb_strtolower((string) preg_replace('/[\s.\-]+/u', '', $name));
    }
}
