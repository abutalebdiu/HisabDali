<?php

namespace App\Modules\EventMoney\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\BuyerAdvances\Support\AdvanceBackType;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventBookings\Models\EventBookingLine;
use App\Modules\EventBookings\Support\Bookings;
use App\Modules\EventBookings\Support\EventException;
use App\Modules\EventBookings\Support\EventSchedule;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Vat\Support\VatBook;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M68.03 The money of an event.
 *
 *  - All money is an ordinary collection with event_booking_id in its meta,
 *    never set against other sales: until the bill it stands as an advance
 *    (1100 below zero), never as income.
 *  - The bill is one ordinary sale of services with the lines of the booking,
 *    made when the event has taken place; its income carries the operation of
 *    the event. settle() sets the money against it.
 *  - Called off: what is kept is an income (4090) with the operation, what
 *    goes back is a voucher KF (advance_back), the rest stands for the
 *    customer.
 *  - Nothing is kept here that the vouchers know: figures() reads them, so a
 *    paper that is taken back on a common page is right at once; EventKeeper
 *    sets the booking and the advances right.
 *  - Locks: Bookings::lock first, then the vouchers.
 *
 * Pattern TailorOrders\Support\OrderMoney. Added by hand (batch 40).
 */
final class EventMoney
{
    /** Heading of money that was kept when an event was called off. */
    public const KEPT = '4090';

    private const SETS = ['collection', 'service_let_off', 'salon_package_use', 'laundry_claim', 'party_set_off'];

    // -------------------------------------------------------------- writing

    /**
     * Money for an event: before it, between or after the bill. A date that was only held is booked with it. The same form again gives the first paper.
     *
     * @param  array<string, mixed>  $data  form_key, amount (taka, a string), account_id
     *
     * @throws EventException amount, over_left, cancelled|\App\Modules\Sales\Support\SalesException
     */
    public static function take(EventBooking $booking, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($booking, $data, $userId) {
            $row = Bookings::lock($booking);
            $key = self::key($data);

            if (($again = self::own([(string) $row->getKey()])->whereRaw("meta->>'event_form_key' = ?", [$key])->first()) !== null) {
                return $again;
            }
            if ($row->state === EventBooking::CANCELLED) {
                throw new EventException('event_money.cancelled', [], 'paid');
            }

            $paisa = Money::toPaisa((string) ($data['amount'] ?? '0'));

            if ($paisa <= 0) {
                throw new EventException('event_money.amount', [], 'paid');
            }

            $due = self::figures($row)['due'];

            if ($paisa > $due) {
                throw new EventException('event_money.over_left', ['left' => Money::show($due)], 'paid');
            }

            $row->state === EventBooking::HELD && $row = Bookings::book($row, $userId)->load('operation');
            $business = Business::query()->findOrFail($row->business_id);
            $voucher = SalesService::createCollection($business, [
                'party_id' => (string) $row->party_id, 'voucher_date' => EventBooking::today(), 'notes' => __('event_money.papers.money', ['code' => $row->code()], 'bn'), 'allocate' => false,
                'payments' => [['account_id' => ($data['account_id'] ?? null) ?: SalesBook::cashAccountId($business), 'amount' => Money::toTaka($paisa)]],
                'meta' => ['event_booking_id' => (string) $row->getKey(), 'event_booking_number' => $row->code(), 'event_form_key' => $key],
            ], $userId);
            self::settle($row);
            $booking->setRawAttributes($row->getAttributes(), true);

            return $voucher;
        });
    }

    /**
     * The event has taken place: one sale with its lines, the advance is set against it, and what is owed stays with the customer. Money taken now is on $data too. Twice pressed = once.
     *
     * @param  array<string, mixed>  $data  form_key, billed_on (day, empty = the day of the event), amount (taka or empty), account_id, override_reason
     *
     * @throws EventException state, too_early, bill_day, over_left|\App\Modules\Sales\Support\SalesException
     */
    public static function bill(EventBooking $booking, array $data, string $userId): EventBooking
    {
        return DB::transaction(function () use ($booking, $data, $userId) {
            $row = Bookings::lock($booking);

            if ($row->state === EventBooking::DONE) {
                return $booking->setRawAttributes($row->getAttributes(), true);
            }
            if ($row->state !== EventBooking::BOOKED) {
                throw new EventException('event_money.state', ['state' => $row->stateLabel()]);
            }

            $today = EventBooking::today();
            $eventOn = $row->event_on->toDateString();
            $day = filled($data['billed_on'] ?? null) ? (string) $data['billed_on'] : $eventOn;

            if ($eventOn > $today) {
                throw new EventException('event_money.too_early', ['day' => Bookings::shownDay($eventOn)]);
            }
            if ($day < $eventOn || $day > $today) {
                throw new EventException('event_money.bill_day', [], 'billed_on');
            }

            $business = Business::query()->findOrFail($row->business_id);
            // Money first, so that the credit limit sees what is really owed.
            filled($data['amount'] ?? null) && Money::toPaisa((string) $data['amount']) > 0 && self::take($row, $data, $userId);
            $voucher = self::sell($business, $row->load('lines'), $day, $data['override_reason'] ?? null, $userId);
            Bookings::move($row, EventBooking::DONE, null, ['voucher_id' => $voucher?->getKey(), 'billed_on' => $day]);
            self::settle($row);
            EventSchedule::sync($row);
            Audit::record('service.events.booking.billed', $row->operation, summary: __('event_money.audit.billed', ['code' => $row->code()], 'bn'), business: $business);

            return $booking->setRawAttributes($row->getAttributes(), true);
        });
    }

    /** The bill was written by mistake: it goes, the event is booked again and money that was taken stays for it. @throws EventException state, reason|\App\Modules\Sales\Support\SalesException */
    public static function undoBill(EventBooking $booking, string $reason, string $userId): void
    {
        DB::transaction(function () use ($booking, $reason, $userId) {
            $row = Bookings::lock($booking);

            if ($row->state !== EventBooking::DONE) {
                throw new EventException('event_money.state', ['state' => $row->stateLabel()], 'reason');
            }
            if (mb_strlen(trim($reason)) < 3) {
                throw new EventException('event_money.reason', [], 'reason');
            }

            // With a sale EventKeeper does the rest, as it does from any other page.
            $row->bill?->status === Voucher::POSTED ? SalesService::reverseSale($row->bill, mb_substr(__('event_money.papers.undone', ['code' => $row->code()], 'bn').': '.trim($reason), 0, 250), $userId) : self::unbilled($row, trim($reason));
            $booking->setRawAttributes(EventBooking::query()->withoutGlobalScope('business')->findOrFail($row->getKey())->getAttributes(), true)->setRelations([]);
        });
    }

    /** The bill does not stand any more: the event is booked again. Called by undoBill() and EventKeeper, inside a transaction. */
    public static function unbilled(EventBooking $booking, ?string $reason = null): void
    {
        $row = Bookings::lock($booking);

        if ($row->state === EventBooking::DONE) {
            Bookings::move($row, EventBooking::BOOKED, $reason ?? (string) __('event_money.papers.undone', ['code' => $row->code()], 'bn'), ['voucher_id' => null, 'billed_on' => null]);
            Audit::record('service.events.booking.unbilled', $row->operation, summary: __('event_money.audit.unbilled', ['code' => $row->code()], 'bn'), business: $row->business_id);
            EventSchedule::sync($row);
        }

        self::settle($row);
    }

    /**
     * The event is called off: the place in the calendar is free at once. What stays with the business and what goes back is said here; the rest stands for the customer. By the rules of the booking, or another sum with a word.
     *
     * @param  array<string, mixed>  $data  form_key, reason, keep_paisa, back_paisa, account_id, why (needed when keep_paisa is not what the rules say)
     *
     * @throws EventException state, reason, keep_over, why
     */
    public static function callOff(EventBooking $booking, array $data, string $userId): EventBooking
    {
        return DB::transaction(function () use ($booking, $data, $userId) {
            $row = Bookings::lock($booking);

            if ($row->state === EventBooking::CANCELLED) {
                return $booking->setRawAttributes($row->getAttributes(), true);
            }
            if (! $row->isOpen()) {
                throw new EventException('event_money.billed', [], 'reason');
            }

            $reason = trim((string) ($data['reason'] ?? ''));
            $business = Business::query()->findOrFail($row->business_id);
            $paid = self::figures($row)['paid'];
            $keep = max(0, (int) ($data['keep_paisa'] ?? 0));
            $back = max(0, (int) ($data['back_paisa'] ?? 0));
            $rule = EventRules::kept(EventRules::ofBooking($row, $business), $row->event_on->toDateString(), EventBooking::today(), $paid);
            $why = trim((string) ($data['why'] ?? ''));

            if (mb_strlen($reason) < 3) {
                throw new EventException('event_money.reason', [], 'reason');
            }
            if ($keep + $back > $paid) {
                throw new EventException('event_money.keep_over', ['paid' => Money::show($paid)], 'keep');
            }
            if ($rule !== null && $keep !== $rule && mb_strlen($why) < 3) {
                throw new EventException('event_money.why', ['sum' => Money::show($rule)], 'why');
            }

            $keep > 0 && self::spend($row, $keep, 'kept', $userId);
            $back > 0 && self::spend($row, $back, 'given_back', $userId, $data['account_id'] ?? null);
            Bookings::move($row, EventBooking::CANCELLED, mb_substr($reason, 0, 200), ['cancel_reason' => mb_substr($reason, 0, 200), 'cancelled_at' => now(), 'held_until' => null]);
            EventSchedule::sync($row);
            Audit::record('service.events.booking.cancelled', $row->operation, summary: __('event_money.audit.cancelled', ['code' => $row->code()], 'bn'), meta: array_filter(['reason' => $reason, 'why' => $why]), business: $business);

            return $booking->setRawAttributes($row->getAttributes(), true);
        });
    }

    /**
     * Money that is over (the event was called off, or it cost less than was paid) goes back to the customer, or stays as an income.
     *
     * @throws EventException form, nothing_left, back_over
     */
    public static function settleOver(EventBooking $booking, int $paisa, bool $keep, ?string $accountId, string $userId, string $formKey): void
    {
        DB::transaction(function () use ($booking, $paisa, $keep, $accountId, $userId, $formKey) {
            $row = Bookings::lock($booking);

            // The same form a second time: it is done already.
            if (self::own([(string) $row->getKey()])->whereRaw("meta->'allocations' @> ?::jsonb", [json_encode([['event_key' => strtolower($formKey)]])])->exists()) {
                return;
            }

            self::settle($row);
            $over = self::figures($row)['over'];

            if ($over <= 0) {
                throw new EventException('event_money.nothing_left', [], 'back');
            }
            if ($paisa <= 0 || $paisa > $over) {
                throw new EventException('event_money.back_over', ['left' => Money::show($over)], 'back');
            }

            self::spend($row, $paisa, $keep ? 'kept' : 'given_back', $userId, $accountId, strtolower($formKey));
        });
    }

    /**
     * Sets the money of the event against its bill: money that is set against a bill that does not stand, or for more than is owed on it, is free again; then free money pays what is open.
     */
    public static function settle(EventBooking $booking): void
    {
        $sale = $booking->voucher_id === null ? null : Voucher::query()->withoutGlobalScope('business')->where('status', Voucher::POSTED)->find($booking->voucher_id);
        $sales = $sale === null ? [] : [$sale];
        $open = self::openOf((string) $booking->business_id, (string) $booking->party_id, $sales);

        foreach (self::own([(string) $booking->getKey()])->lockForUpdate()->get() as $paid) {
            $meta = (array) $paid->meta;
            $rows = [];
            $free = (int) $paid->total_paisa;

            foreach ((array) ($meta['allocations'] ?? []) as $a) {
                $id = (string) ($a['voucher_id'] ?? '');
                $sum = (int) ($a['amount_paisa'] ?? 0);

                if (! empty($a['event_done'])) {
                    // Given back or kept: EventKeeper takes it out when that is undone.
                } elseif (! isset($open[$id])) {
                    // Set against a bill of this event that is gone; money that a person set against another sale on a common page is left alone.
                    $sum = Voucher::query()->withoutGlobalScope('business')->whereKey($id)->where('status', Voucher::POSTED)->exists() ? $sum : 0;
                } elseif ($open[$id] < 0) {
                    $less = min($sum, -$open[$id]);
                    [$sum, $open[$id]] = [$sum - $less, $open[$id] + $less];
                }

                $sum > 0 && $rows[] = ['amount_paisa' => $sum] + $a;
                $free -= $sum;
            }

            foreach ($sales as $one) {
                $id = (string) $one->getKey();
                $take = min($free, max(0, $open[$id]));

                if ($take > 0) {
                    $rows[] = ['voucher_id' => $id, 'number' => (string) $one->number, 'amount_paisa' => $take];
                    [$free, $open[$id]] = [$free - $take, $open[$id] - $take];
                }
            }

            if ($rows != array_values((array) ($meta['allocations'] ?? []))) {
                $paid->forceFill(['meta' => ['allocations' => $rows] + $meta])->save();
            }
        }
    }

    // ------------------------------------------------------------- reading

    /** @return array{total: int, vat: int, billed: int, taken: int, paid: int, due: int, free: int, over: int, kept: int, back: int} paisa, see figuresOf() */
    public static function figures(EventBooking $booking): array
    {
        return self::figuresOf(Business::query()->findOrFail($booking->business_id), [$booking])[(string) $booking->getKey()];
    }

    /**
     * All, paid and left of bookings, with a fixed number of queries. total = the bill (less returns), or before it what was agreed with the VAT it will have; nothing for one that
     * was called off. taken = all money that came; paid = what of it still counts for this event; free = set against nothing; over = more than all; kept and back = what an event that was called off left here, and what went back.
     *
     * @param  iterable<EventBooking>  $bookings
     * @return array<string, array{total: int, vat: int, billed: int, taken: int, paid: int, due: int, free: int, over: int, kept: int, back: int}>
     */
    public static function figuresOf(Business $business, iterable $bookings): array
    {
        $bookings = collect($bookings)->keyBy(fn (EventBooking $b) => (string) $b->getKey());

        if ($bookings->isEmpty()) {
            return [];
        }

        $sales = Voucher::query()->withoutGlobalScope('business')->whereIn('id', $bookings->pluck('voucher_id')->filter()->values()->all())->where('status', Voucher::POSTED)->get()->keyBy(fn (Voucher $v) => (string) $v->getKey());
        $open = self::openOf((string) $business->getKey(), $bookings->pluck('party_id')->unique()->values()->all(), $sales, $worth);
        $money = self::own($bookings->keys()->all())->get()->groupBy(fn (Voucher $v) => (string) $v->metaValue('event_booking_id'));
        $vat = self::vatToCome($business, $bookings->filter(fn (EventBooking $b) => $b->isOpen())->values());
        $out = [];

        foreach ($bookings as $id => $booking) {
            $mine = $money->get($id) ?? collect();
            $done = ['kept' => 0, 'given_back' => 0];

            foreach ($mine as $paid) {
                foreach ((array) $paid->metaValue('allocations', []) as $a) {
                    isset($done[$a['event_done'] ?? '']) && $done[$a['event_done']] += (int) ($a['amount_paisa'] ?? 0);
                }
            }

            $free = (int) $mine->sum(fn (Voucher $v) => self::freeOf($v));
            $sale = (string) $booking->voucher_id;
            $billed = $worth[$sale] ?? 0;
            $total = $booking->state === EventBooking::DONE ? $billed : ($booking->isOpen() ? $booking->total_paisa + ($vat[$id]['more'] ?? 0) : 0);
            $paid = $billed - ($open[$sale] ?? 0) + $free;
            $out[(string) $id] = ['total' => $total, 'vat' => $booking->state === EventBooking::DONE ? (int) ($sales->get($sale)?->metaValue('vat_total_paisa') ?? 0) : ($vat[$id]['vat'] ?? 0), 'billed' => $billed, 'taken' => (int) $mine->sum('total_paisa'), 'paid' => $paid,
                'due' => max(0, $total - $paid), 'free' => $free, 'over' => max(0, $paid - $total), 'kept' => $done['kept'], 'back' => $done['given_back']];
        }

        return $out;
    }

    /** Papers of the event for its page: money in, money back or kept, bills; those that do not stand too; the newest last. @return Collection<int, Voucher> */
    public static function papers(EventBooking $booking): Collection
    {
        $id = (string) $booking->getKey();
        $of = fn (string $type) => Voucher::query()->withoutGlobalScope('business')->where('business_id', $booking->business_id)->where('party_id', $booking->party_id)->where('voucher_type', $type);

        return self::own([$id], false)->get()->concat($of('advance_back')->whereRaw("meta->>'event_booking_id' = ?", [$id])->get())->concat($of('sale')->whereRaw("meta->>'event_booking_id' = ?", [$id])->get())
            ->concat($of('income')->where('operation_id', $booking->operation_id)->get())->sortBy('created_at')->values();
    }

    /** Collections of these bookings. @param list<string> $ids */
    public static function own(array $ids, bool $standing = true): Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'collection')->when($standing, fn ($q) => $q->where('status', Voucher::POSTED))
            ->whereRaw("meta->>'event_booking_id' IS NOT NULL")->whereRaw("meta->>'event_booking_id' = ANY(?)", ['{'.implode(',', $ids).'}'])->orderBy('created_at')->orderBy('id');
    }

    /** What of a collection is set against nothing. */
    public static function freeOf(Voucher $paid): int
    {
        return max(0, (int) $paid->total_paisa - (int) array_sum(array_map(fn ($a) => (int) ($a['amount_paisa'] ?? 0), (array) $paid->metaValue('allocations', []))));
    }

    // -------------------------------------------------------------- inside

    /** The sale of an event; null when there is nothing to pay. */
    private static function sell(Business $business, EventBooking $row, string $day, ?string $overrideReason, string $userId): ?Voucher
    {
        if ($row->total_paisa <= 0) {
            return null;
        }

        $items = $row->lines->filter(fn (EventBookingLine $l) => $l->paisa > 0)->map(function (EventBookingLine $l) use ($business) {
            $item = EventItems::of($business, $l->kind);

            return ['item_id' => (string) $item->getKey(), 'unit_id' => (string) $item->base_unit_id, 'qty' => (string) $l->qty, 'rate' => Money::toTaka($l->rate_paisa), 'line_name' => $l->name];
        })->values()->all();

        [$voucher] = SalesService::createSale($business, [
            'party_id' => (string) $row->party_id, 'voucher_date' => $day, 'notes' => __('event_money.papers.bill', ['code' => $row->code()], 'bn'), 'override_reason' => $overrideReason, 'items' => $items,
            'bill_discount_type' => 'amount', 'bill_discount_value' => $row->discount_paisa > 0 ? Money::toTaka($row->discount_paisa) : null, 'discount_by' => $row->discount_paisa > 0 ? self::agreedBy($business, $row, $userId) : null,
            'job_operation_id' => (string) $row->operation_id, 'extra_meta' => ['event_booking_id' => (string) $row->getKey(), 'event_booking_number' => $row->code()],
        ], $userId);

        return $voucher;
    }

    /** Whoever agreed to the discount, while their limit still covers it; else (the person left, the limit is lower now) who writes the bill. */
    private static function agreedBy(Business $business, EventBooking $row, string $userId): string
    {
        $limit = $row->discount_by === null ? 0.0 : DiscountLimits::limitFor($business, (string) $row->discount_by);

        return $limit === null || DiscountLimits::within($row->discount_paisa, $row->goods_paisa, $limit) ? (string) $row->discount_by : $userId;
    }

    /** Free money of the event is spent on a paper: kept (income 4090 that the customer "owes", no money moves) or given back (KF, Dr 1100 of the customer / Cr money). Inside a transaction that has the lock. */
    private static function spend(EventBooking $row, int $paisa, string $how, string $userId, ?string $accountId = null, ?string $formKey = null): void
    {
        $business = Business::query()->findOrFail($row->business_id);

        if ($how === 'kept') {
            $voucher = CategoryVouchers::record($business, 'income', ['voucher_date' => EventBooking::today(), 'party_id' => (string) $row->party_id, 'operation_id' => (string) $row->operation_id, 'notes' => __('event_money.papers.kept', ['code' => $row->code()], 'bn'),
                'lines' => [['account_id' => SalesBook::accountId((string) $business->getKey(), self::KEPT), 'amount_paisa' => $paisa, 'operation_id' => (string) $row->operation_id, 'description' => __('event_money.papers.kept_line', [], 'bn')]]], $userId);
        } else {
            $lines = SaleBuilder::moneyLines($business, [['account_id' => $accountId ?: SalesBook::cashAccountId($business), 'amount' => Money::toTaka($paisa)]], 'account_id');
            $voucher = Vouchers::create($business, 'advance_back', ['voucher_date' => EventBooking::today(), 'party_id' => (string) $row->party_id, 'notes' => __('event_money.papers.back', ['code' => $row->code()], 'bn'), 'meta' => ['event_booking_id' => (string) $row->getKey()]],
                [['line_kind' => 'account', 'account_id' => SalesBook::accountId((string) $business->getKey(), AdvanceBackType::DUE), 'amount_paisa' => $paisa], ...$lines], $userId);
        }

        $left = $paisa;

        foreach (self::own([(string) $row->getKey()])->lockForUpdate()->get() as $paid) {
            $take = min($left, self::freeOf($paid));

            if ($take > 0) {
                $meta = (array) $paid->meta;
                $meta['allocations'] = [...array_values((array) ($meta['allocations'] ?? [])), ['voucher_id' => (string) $voucher->getKey(), 'number' => (string) $voucher->number, 'amount_paisa' => $take, 'event_done' => $how] + ($formKey === null ? [] : ['event_key' => $formKey])];
                $paid->forceFill(['meta' => $meta])->save();
                $left -= $take;
            }
        }

        if ($left > 0) {
            throw new EventException('event_money.nothing_left', [], 'back');
        }

        Audit::record('service.events.booking.'.$how, $row->operation, summary: __('event_money.audit.'.$how, ['code' => $row->code()], 'bn'), business: $business);
    }

    /**
     * What is owed on each of these sales now; below zero = more was set against it than it comes to (part of it was taken back).
     *
     * @param  string|list<string>  $partyIds
     * @param  iterable<Voucher>  $sales
     * @param  array<string, int>|null  $worth  the sale less what came back
     * @return array<string, int>
     */
    private static function openOf(string $businessId, string|array $partyIds, iterable $sales, ?array &$worth = null): array
    {
        $worth = $open = [];

        foreach ($sales as $sale) {
            $worth[(string) $sale->getKey()] = (int) $sale->total_paisa;
            $open[(string) $sale->getKey()] = (int) $sale->total_paisa - (int) $sale->paid_paisa;
        }

        if ($open === []) {
            return [];
        }

        foreach (Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'sale_return')->where('status', Voucher::POSTED)->whereIn('ref_voucher_id', array_keys($open))->get(['id', 'ref_voucher_id', 'total_paisa', 'paid_paisa']) as $back) {
            $worth[(string) $back->ref_voucher_id] -= (int) $back->total_paisa;
            $open[(string) $back->ref_voucher_id] -= (int) $back->total_paisa - (int) $back->paid_paisa;
        }

        foreach (Voucher::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('party_id', (array) $partyIds)->whereIn('voucher_type', self::SETS)->where('status', Voucher::POSTED)->get(['id', 'meta']) as $paid) {
            foreach ((array) $paid->metaValue('allocations', []) as $a) {
                isset($open[$id = (string) ($a['voucher_id'] ?? '')]) && $open[$id] -= (int) ($a['amount_paisa'] ?? 0);
            }
        }

        return $open;
    }

    /**
     * The VAT that the bill of an open booking will have, reckoned as the sale reckons it.
     *
     * @param  Collection<int, EventBooking>  $bookings
     * @return array<string, array{vat: int, more: int}> more = what comes on top of what was agreed
     */
    private static function vatToCome(Business $business, Collection $bookings): array
    {
        if ($bookings->isEmpty() || ! VatBook::enabled($business)) {
            return [];
        }

        $ids = EventItems::ids($business);
        $rates = VatBook::ratesFor($business, array_values($ids));
        $usual = VatBook::defaultRate($business);
        $inside = VatBook::inclusive($business);
        $lines = EventBookingLine::query()->withoutGlobalScope('business')->whereIn('booking_id', $bookings->map(fn (EventBooking $b) => (string) $b->getKey())->all())->where('paisa', '>', 0)->orderBy('position')->get()->groupBy('booking_id');
        $out = [];

        foreach ($bookings as $booking) {
            $mine = ($lines->get((string) $booking->getKey()) ?? collect())->values();
            $net = $mine->pluck('paisa')->map(fn ($p) => (int) $p)->all();
            $sum = 0;

            foreach ($net === [] ? [] : SaleBuilder::spread(min(array_sum($net), $booking->discount_paisa), $net) as $i => $share) {
                $id = $ids[$mine[$i]->kind] ?? null;
                $sum += VatBook::lineVatWith($id === null ? $usual : ($rates[$id] ?? null), $net[$i] - $share, $inside)['vat_paisa'];
            }

            $out[(string) $booking->getKey()] = ['vat' => $sum, 'more' => $inside ? 0 : $sum];
        }

        return $out;
    }

    /** @throws EventException form */
    private static function key(array $data): string
    {
        $key = $data['form_key'] ?? null;

        return is_string($key) && Str::isUuid($key) ? strtolower($key) : throw new EventException('event_bookings.form');
    }
}
