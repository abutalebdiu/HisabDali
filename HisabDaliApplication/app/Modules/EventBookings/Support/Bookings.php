<?php

namespace App\Modules\EventBookings\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventBookings\Models\EventBookingChange;
use App\Modules\EventBookings\Models\EventBookingLine;
use App\Modules\EventHalls\Models\EventHall;
use App\Modules\EventHalls\Models\EventShift;
use App\Modules\EventHalls\Support\Halls;
use App\Modules\EventHalls\Support\Shifts;
use App\Modules\EventMoney\Support\EventMoney;
use App\Modules\EventMoney\Support\EventRules;
use App\Modules\EventPackages\Models\EventPackage;
use App\Modules\EventPackages\Support\Packages;
use App\Modules\Ledger\Support\Money;
use App\Modules\Operations\Support\Operations;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesException;
use App\Modules\TailorMeasures\Support\Customers;
use App\Modules\TailorMeasures\Support\TailorException;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M68.01 The only writer of event_bookings, their lines and changes. Its bill
 * and its money are App\Modules\EventMoney\Support\EventMoney.
 *
 *  - A hall is given once for a day and shift: every booking is written under
 *    one lock of the business (guard()), looked up with Shifts::clash, and
 *    backed by a unique index.
 *  - A hold whose last day is over does not count; the next writer puts it
 *    away, or the nightly job (releaseOver()).
 *  - Prices are copied from the hall and the package; another one than that
 *    of the list is written only by who may (own_price). A discount counts
 *    against the limit of the person.
 *  - The rules on advance, dues and calling off are copied when it is booked.
 *  - Locks: the business (guard) first, then the booking, then its vouchers.
 *
 * Added by hand (batch 40).
 */
final class Bookings
{
    // -------------------------------------------------------------- writing

    /**
     * A booking is taken, or only the date is held. The same form sent twice gives the first one back.
     *
     * @param  array<string, mixed>  $data  form_key; party_id, or name and mobile, same_person; title, occasion, wants (list), hall_id (null = outside), place, event_on, shift_id, starts_at, ends_at, guests, charged_guests, note;
     *                                      hold (bool), held_until; packages (list of [package_id, rate_paisa]), extras (list of [name, unit, qty, rate_paisa]), hall_rate_paisa; discount_type, discount_value;
     *                                      own_price, sees (bool: may write other prices, sees sums), fits (yes to more guests than the hall holds); amount (taka) and account_id: money now
     *
     * @throws EventException|SalesException
     */
    public static function create(Business $business, array $data, string $userId): EventBooking
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            $key = is_string($data['form_key'] ?? null) && Str::isUuid($data['form_key']) ? strtolower($data['form_key']) : throw new EventException('event_bookings.form');
            self::guard($business);
            // As every voucher does, before anything is written: there may be money with it.
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();

            if (($before = self::query($business)->where('form_key', $key)->first()) !== null) {
                return $before;
            }

            self::releaseOver($business);
            $facts = self::facts($business, $data);
            // Money makes it sure: a date with an advance is not only held.
            $held = ! empty($data['hold']) && (float) ($data['amount'] ?? 0) <= 0;
            $facts['held_until'] = $held ? self::holdDay($data, $facts['event_on']) : null;
            $hall = $facts['hall_id'] === null ? null : Halls::find($business, $facts['hall_id']);
            $shift = $facts['shift_id'] === null ? null : Shifts::find($business, $facts['shift_id']);
            self::place($business, $hall, $shift, $facts['event_on']);
            self::fits($hall, $facts['guests'], ! empty($data['fits']));
            $party = self::customer($business, $data);
            $lines = self::newLines($business, $hall, $shift, $data, $facts['charged_guests'] ?? $facts['guests']);
            $sum = self::sum($business, array_sum(array_column($lines, 'paisa')), $data, $userId);

            $row = new EventBooking;
            $row->forceFill($facts + $sum + ['business_id' => $business->getKey(), 'party_id' => $party->getKey(), 'state' => EventBooking::HELD, 'form_key' => $key, 'created_by' => $userId]);
            $operation = Operations::create($business, Operation::EVENT_BOOKING, ['title' => $row->title, 'planned_start_on' => $facts['event_on'], 'planned_end_on' => $facts['event_on'], 'party_id' => $party->getKey()], $userId);
            $row->forceFill(['id' => $operation->getKey(), 'operation_id' => $operation->getKey()])->setRelation('operation', $operation)->setRelation('party', $party)->save();
            self::addLines($row, $lines);
            Audit::record('service.events.booking.created', $operation, summary: __('event_bookings.audit.created', ['code' => $operation->code], 'bn'), business: $business);
            $held || self::confirm($business, $row, $userId);
            $paisa = filled($data['amount'] ?? null) ? Money::toPaisa((string) $data['amount']) : 0;
            $paisa > 0 && EventMoney::take($row, ['form_key' => $key, 'amount' => $data['amount'], 'account_id' => $data['account_id'] ?? null], $userId);
            EventSchedule::sync($row);

            return $row->refresh()->load(['lines', 'operation', 'party']);
        });
    }

    /**
     * Anything of it is changed, as long as it is not billed or called off. Sums that hang on the guests, the hall or the shift are reckoned anew; prices that were agreed stay.
     *
     * @param  array<string, mixed>  $data  as create(), a key that is not there stays; lines by line id: [rate_paisa, name, qty, gone]; packages and extras are added; reason
     *
     * @throws EventException|SalesException
     */
    public static function change(EventBooking $booking, array $data, string $userId): EventBooking
    {
        return DB::transaction(function () use ($booking, $data, $userId) {
            $row = self::lock($booking);
            self::open($row);
            $business = Business::query()->findOrFail($row->business_id);
            self::releaseOver($business, (string) $row->getKey());
            $row->load(['lines', 'hall', 'shift', 'party']);
            $before = self::snapshot($row);
            $wasStanding = $row->isStanding();
            $old = [$row->hall_id, $row->shift_id, $row->event_on->toDateString(), $row->guests];
            $facts = self::facts($business, $data + self::typed($row), $row);
            $facts['held_until'] = $row->state !== EventBooking::HELD ? null : (array_key_exists('held_until', $data) ? self::holdDay($data, $facts['event_on']) : $row->held_until?->toDateString());
            $row->forceFill($facts);
            $hall = $row->hall_id === null ? null : Halls::find($business, $row->hall_id);
            $shift = $row->shift_id === null ? null : Shifts::find($business, $row->shift_id);

            if (! $wasStanding || [$row->hall_id, $row->shift_id, $facts['event_on']] !== array_slice($old, 0, 3)) {
                self::place($business, $hall, $shift, $facts['event_on'], (string) $row->getKey());
            }
            if ($row->hall_id !== $old[0] || $row->guests > $old[3]) {
                self::fits($hall, $row->guests, ! empty($data['fits']));
            }

            $lines = self::changedLines($business, $row, $hall, $shift, $data, [$row->hall_id, $row->shift_id] !== array_slice($old, 0, 2));
            $row->forceFill(self::sum($business, array_sum(array_column($lines, 'paisa')), $data + ['discount_type' => $row->discount_type, 'discount_value' => $row->discount_value], $userId, $row));
            $row->save();
            $row->lines()->delete();
            self::addLines($row, $lines);
            $row->operation->forceFill(['title' => $row->title, 'planned_start_on' => $facts['event_on'], 'planned_end_on' => $facts['event_on']])->save();
            $row->load(['lines', 'hall', 'shift']);
            $after = self::snapshot($row);

            if ($before !== $after) {
                (new EventBookingChange)->forceFill(['booking_id' => $row->getKey(), 'business_id' => $business->getKey(), 'before' => array_diff_assoc($before, $after), 'after' => array_diff_assoc($after, $before), 'reason' => self::text($data['reason'] ?? null, 200), 'created_by' => $userId])->save();
                // What was agreed changed; the sum itself is on the page, not here.
                Audit::record('service.events.booking.updated', $row->operation, summary: __('event_bookings.audit.changed', ['code' => $row->code()], 'bn'), changes: Audit::compare(array_diff_key($before, ['total' => 1]), array_diff_key($after, ['total' => 1])),
                    meta: array_filter(['reason' => self::text($data['reason'] ?? null, 200), 'sum_changed' => $before['total'] !== $after['total']]), business: $business);
            }

            EventMoney::settle($row);
            EventSchedule::sync($row);

            return $booking->setRawAttributes($row->getAttributes(), true)->setRelations([]);
        });
    }

    /**
     * What change() would make of it, told before it is saved. Nothing is written.
     *
     * @return array{before: array<string, mixed>, after: array<string, mixed>, lines: Collection<int, EventBookingLine>}
     *
     * @throws EventException|SalesException
     */
    public static function preview(EventBooking $booking, array $data, string $userId): array
    {
        DB::beginTransaction();

        try {
            $booking->load(['lines', 'hall', 'shift']);
            $before = self::snapshot($booking);
            $row = self::change(EventBooking::query()->withoutGlobalScope('business')->findOrFail($booking->getKey()), $data, $userId);

            return ['before' => $before, 'after' => self::snapshot($row->load(['lines', 'hall', 'shift'])), 'lines' => $row->lines];
        } finally {
            DB::rollBack();
        }
    }

    /** A date that was held is booked for sure; the rules of the business are copied. @throws EventException state, taken, shut */
    public static function book(EventBooking $booking, string $userId): EventBooking
    {
        return DB::transaction(function () use ($booking, $userId) {
            $row = self::lock($booking);

            if ($row->state === EventBooking::HELD) {
                $business = Business::query()->findOrFail($row->business_id);
                $row->isStanding() || self::place($business, $row->hall, $row->shift, $row->event_on->toDateString(), (string) $row->getKey());
                self::confirm($business, $row, $userId);
                EventSchedule::sync($row);
            } elseif ($row->state !== EventBooking::BOOKED) {
                throw new EventException('event_bookings.state', ['state' => $row->stateLabel()]);
            }

            return $booking->setRawAttributes($row->getAttributes(), true);
        });
    }

    /** A date that was only held is let go: there is no money on it. @throws EventException state, reason */
    public static function release(EventBooking $booking, string $reason, string $userId): void
    {
        DB::transaction(function () use ($booking, $reason, $userId) {
            $row = self::lock($booking);
            in_array($row->state, [EventBooking::HELD, EventBooking::CANCELLED], true) || throw new EventException('event_bookings.state', ['state' => $row->stateLabel()], 'reason');
            EventMoney::callOff($booking, ['reason' => $reason], $userId);
        });
    }

    /** The operation and the row go to another state together. Inside a transaction that has the lock; called by EventMoney too. */
    public static function move(EventBooking $row, string $state, ?string $reason = null, array $more = []): void
    {
        Operations::transition($row->operation, EventBooking::OPERATION[$state], null, $reason, true);
        $row->forceFill(['state' => $state] + $more)->save();
    }

    /** Holds whose last day is over are put away, so that the date is free. @return int how many */
    public static function releaseOver(?Business $business = null, ?string $but = null): int
    {
        $over = EventBooking::query()->withoutGlobalScope('business')->when($business, fn ($q) => $q->where('business_id', $business->getKey()))->when($but, fn ($q) => $q->whereKeyNot($but))
            ->where('state', EventBooking::HELD)->where('held_until', '<', EventBooking::today())->orderBy('id')->pluck('id');
        $done = 0;

        foreach ($over as $id) {
            $one = fn (): int => DB::transaction(function () use ($id) {
                $row = self::lock(EventBooking::query()->withoutGlobalScope('business')->findOrFail($id));

                if (! $row->holdIsOver()) {
                    return 0;
                }

                $words = (string) __('event_bookings.papers.hold_over', [], 'bn');
                self::move($row, EventBooking::CANCELLED, $words, ['cancel_reason' => $words, 'cancelled_at' => now()]);
                EventSchedule::sync($row);

                return 1;
            });

            // At night for all of them: one that fails does not keep the dates of the others.
            try {
                $done += $one();
            } catch (\Throwable $e) {
                $business === null ? report($e) : throw $e;
            }
        }

        return $done;
    }

    /** The booking as it is now, for nobody else until the transaction ends. */
    public static function lock(EventBooking $booking): EventBooking
    {
        self::guard((string) $booking->business_id);

        return EventBooking::query()->withoutGlobalScope('business')->whereKey($booking->getKey())->lockForUpdate()->firstOrFail()->load('operation');
    }

    /** The owner deletes the account: words about customers in the closed shops go; days and sums stay with the books. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('event_bookings')->whereIn('business_id', clone $closed)->update(['title' => '', 'place' => null, 'note' => null, 'cancel_reason' => null]);
        DB::table('event_booking_changes')->whereIn('business_id', clone $closed)->update(['reason' => null]);
        DB::table('operations')->whereIn('business_id', clone $closed)->where('operation_type', Operation::EVENT_BOOKING)->update(['title' => '']);
        // The day in the calendar of work has the title too.
        DB::table('schedules')->whereIn('business_id', clone $closed)->where('schedule_type', EventSchedule::TYPE)->update(['title' => '']);
    }

    // -------------------------------------------------------------- reading

    /** @return Builder<EventBooking> */
    public static function query(Business $business): Builder
    {
        return EventBooking::query()->withoutGlobalScope('business')->where('event_bookings.business_id', $business->getKey());
    }

    /** One of this business, or 404. */
    public static function find(Business $business, string $id): EventBooking
    {
        return (Str::isUuid($id) ? self::query($business)->with(['operation', 'party', 'hall', 'shift'])->find($id) : null) ?? abort(404);
    }

    /** By its number, its title, or the name or mobile of the customer. @return Builder<EventBooking> */
    public static function search(Business $business, string $words): Builder
    {
        $words = trim((string) BanglaInput::digits($words));
        $digits = ltrim((string) preg_replace('/\D/', '', $words), '0');
        $like = '%'.addcslashes(mb_strtolower($words), '\\%_').'%';

        return self::query($business)->where(fn ($q) => $q->whereRaw('lower(event_bookings.title) like ?', [$like])->orWhereHas('operation', fn ($o) => $o->whereRaw('lower(code) like ?', [$like]))
            ->orWhereHas('party', fn ($p) => $p->whereRaw('lower(name) like ?', [$like])->when(strlen($digits) >= 4, fn ($w) => $w->orWhere('mobile', 'like', '%'.$digits.'%'))));
    }

    /** Who already has this hall at that time, or null: on that day, or on the day before or after with hours that run past midnight into the other. */
    public static function taken(Business $business, EventHall $hall, EventShift $shift, string $day, ?string $but = null): ?EventBooking
    {
        [$before, $after] = [CarbonImmutable::parse($day)->subDay()->toDateString(), CarbonImmutable::parse($day)->addDay()->toDateString()];
        $near = self::query($business)->standing()->where('hall_id', $hall->getKey())->whereBetween('event_on', [$before, $after])->when($but, fn ($q) => $q->whereKeyNot($but))->with(['shift', 'hall', 'operation', 'party'])->get();

        return $near->first(fn (EventBooking $b) => $b->event_on->toDateString() === $day && self::fills($b, $shift, $day)) ?? $near->first(fn (EventBooking $b) => self::fills($b, $shift, $day));
    }

    /** Whether a booking of the same hall, on this day or the one before or after, takes this shift of the day. */
    public static function fills(EventBooking $booking, EventShift $shift, string $day): bool
    {
        return match ($on = $booking->event_on->toDateString()) {
            $day => $booking->shift === null || Shifts::clash($booking->shift, $shift),
            default => $booking->shift !== null && ($on < $day ? Shifts::runsInto($booking->shift, $shift) : Shifts::runsInto($shift, $booking->shift)),
        };
    }

    /** Events at customers' places that go on at that time. */
    public static function outside(Business $business, ?EventShift $shift, string $day, ?string $but = null): int
    {
        return self::query($business)->standing()->whereNull('hall_id')->where('event_on', $day)->when($but, fn ($q) => $q->whereKeyNot($but))->with('shift')->get()
            ->filter(fn (EventBooking $b) => $b->shift === null || $shift === null || Shifts::clash($b->shift, $shift))->count();
    }

    /** What the hall costs in this shift by the list, or null when none is written. */
    public static function hallRent(?EventHall $hall, ?EventShift $shift): ?int
    {
        return $hall === null || $shift === null ? null : $hall->rentFor($shift);
    }

    /** Day, shift, hall, guests and sum, as the history keeps them. @return array<string, mixed> */
    public static function snapshot(EventBooking $row): array
    {
        return ['day' => $row->event_on->toDateString(), 'shift' => (string) $row->shift?->name, 'hall' => $row->hall_id === null ? '' : (string) $row->hall?->name, 'guests' => $row->guests, 'charged' => $row->charged(), 'total' => $row->total_paisa];
    }

    // --------------------------------------------------------------- inside

    /** One booking at a time in a business: two halls are never given twice. */
    private static function guard(Business|string $business): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['event.booking:'.($business instanceof Business ? $business->getKey() : $business)]);
    }

    private static function confirm(Business $business, EventBooking $row, string $userId): void
    {
        $row->operation->setRelation('business', $business);
        self::move($row, EventBooking::BOOKED, null, ['held_until' => null, 'booked_at' => now(), 'rules' => EventRules::of($business)]);
    }

    /** @throws EventException shut, taken, outside_full, shift */
    private static function place(Business $business, ?EventHall $hall, ?EventShift $shift, string $day, ?string $but = null): void
    {
        if (($shut = EventSettings::shut($business, $day)) !== null) {
            throw new EventException('event_bookings.shut', ['day' => self::shownDay($day), 'words' => $shut], 'event_on');
        }

        if ($hall === null) {
            $most = EventSettings::of($business)['outside_most'];

            if ($most !== null && self::outside($business, $shift, $day, $but) >= $most) {
                throw new EventException('event_bookings.outside_full', ['n' => Display::number($most), 'day' => self::shownDay($day)], 'event_on');
            }

            return;
        }

        $shift ?? throw new EventException('event_bookings.shift', [], 'shift_id');

        if (($other = self::taken($business, $hall, $shift, $day, $but)) !== null) {
            throw new EventException($other->state === EventBooking::HELD ? 'event_bookings.taken_held' : 'event_bookings.taken', ['hall' => $hall->name, 'day' => self::shownDay($other->event_on->toDateString()), 'shift' => (string) $other->shift?->name, 'code' => $other->code(), 'until' => $other->held_until === null ? '' : Display::date($other->held_until)], 'event_on');
        }
    }

    /** @throws EventException fits */
    private static function fits(?EventHall $hall, int $guests, bool $yes): void
    {
        if ($hall?->guests_fit !== null && $guests > $hall->guests_fit && ! $yes) {
            throw new EventException('event_bookings.fits', ['hall' => $hall->name, 'n' => Display::number($hall->guests_fit), 'guests' => Display::number($guests)], 'fits');
        }
    }

    /** The plain facts of a booking out of what was typed. @return array<string, mixed> @throws EventException */
    private static function facts(Business $business, array $data, ?EventBooking $row = null): array
    {
        $day = (string) ($data['event_on'] ?? '');
        $today = CarbonImmutable::parse(EventBooking::today());

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) !== 1) {
            throw new EventException('event_bookings.day', [], 'event_on');
        }
        if ($day !== $row?->event_on->toDateString() && ($day > $today->addDays((int) EventSettings::get('ahead_days'))->toDateString() || $day < $today->subDays((int) EventSettings::get('back_days'))->toDateString())) {
            throw new EventException('event_bookings.day_far', [], 'event_on');
        }

        $title = trim((string) ($data['title'] ?? ''));
        mb_strlen($title) < 2 && throw new EventException('event_bookings.title', [], 'title');
        $hall = filled($data['hall_id'] ?? null) ? (string) $data['hall_id'] : null;
        $shift = filled($data['shift_id'] ?? null) ? (string) $data['shift_id'] : null;
        // One that is not offered any more may stay on a booking that has it.
        $hall !== null && $hall !== $row?->hall_id && ! Halls::all($business)->contains(fn ($h) => (string) $h->getKey() === $hall) && throw new EventException('event_bookings.hall', [], 'hall_id');
        $shift !== null && $shift !== $row?->shift_id && ! Shifts::all($business)->contains(fn ($s) => (string) $s->getKey() === $shift) && throw new EventException('event_bookings.shift', [], 'shift_id');
        $guests = max(0, min((int) ($data['guests'] ?? 0), (int) EventSettings::get('guests_max')));
        $charged = filled($data['charged_guests'] ?? null) ? max(0, min((int) $data['charged_guests'], (int) EventSettings::get('guests_max'))) : null;

        return [
            'title' => mb_substr($title, 0, 120), 'occasion' => in_array($data['occasion'] ?? null, EventBooking::OCCASIONS, true) ? $data['occasion'] : 'other',
            'wants' => array_values(array_intersect(EventBooking::WANTS, (array) ($data['wants'] ?? []))), 'hall_id' => $hall, 'shift_id' => $shift, 'place' => $hall === null ? self::text($data['place'] ?? null, 300) : null, 'event_on' => $day,
            'starts_at' => self::time($data['starts_at'] ?? null), 'ends_at' => self::time($data['ends_at'] ?? null), 'guests' => $guests, 'charged_guests' => $charged === $guests ? null : $charged, 'note' => self::text($data['note'] ?? null, 500),
        ];
    }

    /** The booking as if it had been typed. @return array<string, mixed> */
    private static function typed(EventBooking $row): array
    {
        return ['event_on' => $row->event_on->toDateString()] + $row->only(['title', 'occasion', 'wants', 'hall_id', 'shift_id', 'place', 'starts_at', 'ends_at', 'guests', 'charged_guests', 'note']);
    }

    /** @throws EventException held_until */
    private static function holdDay(array $data, string $eventOn): string
    {
        $until = (string) ($data['held_until'] ?? '');

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $until) !== 1 || $until < EventBooking::today() || $until > $eventOn) {
            throw new EventException('event_bookings.held_until', [], 'held_until');
        }

        return $until;
    }

    /** @throws EventException */
    private static function customer(Business $business, array $data): Party
    {
        try {
            return Customers::of($business, $data);
        } catch (TailorException $e) {
            throw new EventException('event_bookings.party_'.$e->reason(), $e->values, $e->field);
        }
    }

    /** @return list<array<string, mixed>> columns of the lines of a new booking @throws EventException */
    private static function newLines(Business $business, ?EventHall $hall, ?EventShift $shift, array $data, int $guests): array
    {
        return [...self::hallLine($hall, $shift, $data), ...self::packageLines($business, (array) ($data['packages'] ?? []), $guests, $data), ...self::extraLines((array) ($data['extras'] ?? []), $guests, $data)];
    }

    /** @return list<array<string, mixed>> */
    private static function hallLine(?EventHall $hall, ?EventShift $shift, array $data): array
    {
        if ($hall === null) {
            return [];
        }

        $list = self::hallRent($hall, $shift);

        // Neither a price of the list nor one typed: the line stands with nothing, so that the page can say that the rent is not written yet.
        return [self::line(['kind' => EventBookingLine::HALL, 'name' => mb_substr((string) __('event_bookings.lines.hall', ['hall' => $hall->name, 'shift' => (string) $shift?->name], 'bn'), 0, 120), 'unit' => EventBookingLine::FIXED, 'qty' => 1, 'list_paisa' => $list], $data['hall_rate_paisa'] ?? null, $data, 'hall_rate')];
    }

    /** @return list<array<string, mixed>> @throws EventException package, packages_many */
    private static function packageLines(Business $business, array $given, int $guests, array $data): array
    {
        $out = [];

        foreach (array_values(array_filter($given, fn ($p) => filled($p['package_id'] ?? null))) as $i => $one) {
            $i >= (int) EventSettings::get('packages_max') && throw new EventException('event_bookings.packages_many', ['n' => Display::number((int) EventSettings::get('packages_max'))], 'packages');
            $at = $one['at'] ?? $i;
            /** @var EventPackage $package */
            $package = Packages::options($business)->first(fn ($p) => (string) $p->getKey() === (string) $one['package_id']) ?? throw new EventException('event_bookings.package', [], "packages.$at.package_id");
            $price = Packages::price($package, $guests);
            $out[] = self::line(['kind' => EventBookingLine::PACKAGE, 'package_id' => $package->getKey(), 'name' => mb_substr((string) $package->name, 0, 120), 'contents' => $package->items->pluck('words')->map(fn ($w) => (string) $w)->values()->all(), 'unit' => $price['unit'], 'qty' => $price['qty'],
                'least' => $price['unit'] === EventBookingLine::PER_GUEST ? $package->least_guests : null, 'list_paisa' => $price['rate']], $one['rate_paisa'] ?? null, $data, "packages.$at.rate");
        }

        return $out;
    }

    /** @return list<array<string, mixed>> @throws EventException extras_many, extra_name */
    private static function extraLines(array $given, int $guests, array $data): array
    {
        $out = [];

        foreach (array_values(array_filter($given, fn ($e) => filled($e['name'] ?? null) || filled($e['rate_paisa'] ?? null))) as $i => $one) {
            $i >= (int) EventSettings::get('extras_max') && throw new EventException('event_bookings.extras_many', ['n' => Display::number((int) EventSettings::get('extras_max'))], 'extras');
            $at = $one['at'] ?? $i;
            $name = self::text($one['name'] ?? null, 120) ?? throw new EventException('event_bookings.extra_name', [], "extras.$at.name");
            $per = ($one['unit'] ?? null) === EventBookingLine::PER_GUEST;
            $out[] = self::line(['kind' => EventBookingLine::EXTRA, 'name' => $name, 'unit' => $per ? EventBookingLine::PER_GUEST : EventBookingLine::FIXED, 'qty' => $per ? $guests : max(1, min((int) ($one['qty'] ?? 1), (int) EventSettings::get('guests_max'))), 'list_paisa' => null], $one['rate_paisa'] ?? null, $data, "extras.$at.rate");
        }

        return $out;
    }

    /**
     * One line with its price: that of the list, or what was agreed. Who does not see sums writes none; where the list has none, who sees sums types it.
     *
     * @throws EventException price_right, rate
     */
    private static function line(array $columns, ?int $rate, array $data, string $field): array
    {
        $list = $columns['list_paisa'];
        $rate = $rate === null || empty($data['sees']) ? $list ?? 0 : $rate;

        if ($rate !== $list && $list !== null && empty($data['own_price'])) {
            throw new EventException('event_bookings.price_right', ['name' => $columns['name']], $field);
        }
        if ($rate < 0 || $rate > (int) EventSettings::get('rate_max') * 100) {
            throw new EventException('event_bookings.rate', ['name' => $columns['name']], $field);
        }

        return $columns + ['package_id' => null, 'contents' => [], 'least' => null] + ['rate_paisa' => $rate, 'paisa' => $rate * $columns['qty']];
    }

    /** The lines of a booking after a change: agreed prices stay, quantities follow the guests, the rent follows the hall and the shift. @return list<array<string, mixed>> @throws EventException */
    private static function changedLines(Business $business, EventBooking $row, ?EventHall $hall, ?EventShift $shift, array $data, bool $moved): array
    {
        $guests = $row->charged();
        $typed = (array) ($data['lines'] ?? []);
        $rent = $rest = [];

        foreach ($row->lines as $line) {
            $id = (string) $line->getKey();
            $one = (array) ($typed[$id] ?? []);

            if ($line->kind === EventBookingLine::HALL && ($hall === null || $moved)) {
                continue;
            }
            if (! empty($one['gone']) && $line->kind !== EventBookingLine::HALL) {
                continue;
            }

            $rate = isset($one['rate_paisa']) && ! empty($data['sees']) ? (int) $one['rate_paisa'] : $line->rate_paisa;

            if ($rate !== $line->rate_paisa && $rate !== $line->list_paisa && $line->list_paisa !== null && empty($data['own_price'])) {
                throw new EventException('event_bookings.price_right', ['name' => $line->name], "lines.$id.rate");
            }
            if ($rate < 0 || $rate > (int) EventSettings::get('rate_max') * 100) {
                throw new EventException('event_bookings.rate', ['name' => $line->name], "lines.$id.rate");
            }

            $extra = $line->kind === EventBookingLine::EXTRA;
            $qty = $line->unit === EventBookingLine::PER_GUEST ? max($guests, (int) $line->least) : ($extra && filled($one['qty'] ?? null) ? max(1, min((int) $one['qty'], (int) EventSettings::get('guests_max'))) : $line->qty);
            $columns = ['name' => $extra ? (self::text($one['name'] ?? null, 120) ?? $line->name) : $line->name, 'qty' => $qty, 'rate_paisa' => $rate, 'paisa' => $rate * $qty] + $line->only(['kind', 'package_id', 'contents', 'unit', 'least', 'list_paisa']);
            $line->kind === EventBookingLine::HALL ? $rent[] = $columns : $rest[] = $columns;
        }

        $rent === [] && $rent = self::hallLine($hall, $shift, $data);
        $all = [...$rent, ...$rest, ...self::packageLines($business, (array) ($data['packages'] ?? []), $guests, $data), ...self::extraLines((array) ($data['extras'] ?? []), $guests, $data)];
        count($all) > 1 + (int) EventSettings::get('packages_max') + (int) EventSettings::get('extras_max') && throw new EventException('event_bookings.extras_many', ['n' => Display::number((int) EventSettings::get('extras_max'))], 'extras');

        return $all;
    }

    /** @param list<array<string, mixed>> $lines */
    private static function addLines(EventBooking $row, array $lines): void
    {
        foreach ($lines as $i => $columns) {
            (new EventBookingLine)->forceFill($columns + ['booking_id' => $row->getKey(), 'business_id' => $row->business_id, 'position' => $i])->save();
        }
    }

    /** @return array<string, mixed> columns of the booking @throws EventException discount_over|\App\Modules\Sales\Support\SalesException */
    private static function sum(Business $business, int $goods, array $data, string $userId, ?EventBooking $row = null): array
    {
        [$type, $value] = [($data['discount_type'] ?? null) === 'percent' ? 'percent' : 'amount', blank($data['discount_value'] ?? null) || (float) $data['discount_value'] <= 0 ? null : (string) $data['discount_value']];

        // Who sees no sums gives no discount; one that was given stays.
        if ($row === null && empty($data['sees'])) {
            [$type, $value] = ['amount', null];
        }

        $discount = SaleBuilder::discount($type, $value, $goods);

        if ($discount > $goods || ($type === 'percent' && (float) $value > 100)) {
            throw new EventException('event_bookings.discount_over', [], 'discount_value');
        }

        // What somebody else agreed to before is not asked about again, as long as it is no bigger part.
        $same = $row !== null && $row->discount_paisa > 0 && ($type === 'percent' && $row->discount_type === 'percent'
            // The same percent of another sum may round up by a paisa.
            ? (float) $value <= (float) $row->discount_value
            : $discount * max(1, $row->goods_paisa) <= $row->discount_paisa * $goods);
        $discount > 0 && ! $same && DiscountLimits::check($business, $userId, $goods, $discount);

        return ['goods_paisa' => $goods, 'discount_type' => $type, 'discount_value' => $value, 'discount_paisa' => $discount, 'discount_by' => $discount === 0 ? null : ($same ? $row->discount_by : $userId), 'total_paisa' => $goods - $discount];
    }

    /** @throws EventException state */
    private static function open(EventBooking $row): void
    {
        $row->isOpen() || throw new EventException('event_bookings.state', ['state' => $row->stateLabel()]);
    }

    private static function time(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^([01]?\d|2[0-3]):[0-5]\d/', $value, $m) === 1 ? $m[0] : null;
    }

    /** "১৪-০১-২০২৭" out of a day as text. */
    public static function shownDay(string $day): string
    {
        return Display::date(CarbonImmutable::parse($day));
    }

    private static function text(mixed $value, int $max): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
