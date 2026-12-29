<?php

namespace App\Modules\HotelBills\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\BuyerAdvances\Support\AdvanceBackType;
use App\Modules\HotelAgents\Support\AgentMoney;
use App\Modules\HotelGuests\Support\Guests;
use App\Modules\HotelRooms\Support\HotelException;
use App\Modules\HotelRooms\Support\Rates;
use App\Modules\HotelRooms\Support\Rooms;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Models\HotelStayNight;
use App\Modules\HotelStays\Support\Stays;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Vat\Support\VatBook;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M69.04 The money of a stay.
 *
 *  - All a guest owes is an ordinary sale on credit with hotel_stay_id in its
 *    meta and the stay as its operation: hotel_kind "charge" (food, laundry,
 *    written at once while he is in the house) or "rooms" (nights, at
 *    check-out or "so far"; the nights are marked through Stays::billed).
 *  - All he pays is an ordinary collection with hotel_stay_id in its meta; it
 *    is never set against other sales. What an agent owes for him (voucher
 *    hotel_agent_due of HotelAgents, the same meta) counts as paid too.
 *    settle() sets this money against the bills of the stay.
 *  - Called off or did not come: what is kept is an income (4090) with the
 *    operation, what goes back is a voucher KF (advance_back), the rest
 *    stands for the guest.
 *  - Nothing is kept here that the vouchers know: figures() reads them, so a
 *    paper that is taken back on a common page is right at once; StayKeeper
 *    sets nights, state and advances right.
 *  - Locks: Stays::lock first, then the vouchers.
 *
 * Pattern EventMoney\Support\EventMoney, with many bills instead of one.
 * Added by hand (batch 41).
 */
final class StayMoney
{
    /** Heading of money that was kept when a booking was called off. */
    public const KEPT = '4090';

    public const ROOMS = 'rooms';

    public const CHARGE = 'charge';

    /** What pays for a stay. */
    private const PAYS = ['collection', 'hotel_agent_due'];

    // -------------------------------------------------------------- writing

    /**
     * Money for a stay: an advance, money in between, or the rest afterwards; not more than the whole stay comes to. The same form again gives the first paper.
     *
     * @param  array<string, mixed>  $data  form_key, amount (taka, a string), account_id
     *
     * @throws HotelException amount, over_left, cancelled|\App\Modules\Sales\Support\SalesException
     */
    public static function take(HotelStay $stay, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($stay, $data, $userId) {
            $row = Stays::lock($stay);
            $key = self::key($data);

            if (($again = self::own([(string) $row->getKey()])->whereRaw("meta->>'hotel_form_key' = ?", [$key])->first()) !== null) {
                return $again;
            }
            if ($row->isOff()) {
                throw new HotelException('hotel_bills.cancelled', [], 'paid');
            }

            $paisa = Money::toPaisa((string) ($data['amount'] ?? '0'));

            if ($paisa <= 0) {
                throw new HotelException('hotel_bills.amount', [], 'paid');
            }

            $due = self::figures($row)['due'];

            if ($paisa > $due) {
                throw new HotelException('hotel_bills.over_left', ['left' => Money::show($due)], 'paid');
            }

            $voucher = self::collect($row, $paisa, $data['account_id'] ?? null, $key, $userId);
            self::settle($row);

            return $voucher;
        });
    }

    /**
     * "On the room": food and goods of the shop (the stock goes down at once) and services in words, one sale on credit. Only while the guest is in the house. The same form again gives the first paper.
     *
     * @param  array<string, mixed>  $data  form_key; goods: list of [item_id, qty, rate (taka, empty = the price of the list)]; services: list of [kind (StayItems::SERVICES), name, qty, rate]; room_id (which room asked for it),
     *                                      day (empty = today); own_price (bool: may write a lower price than the list); override_reason
     *
     * @throws HotelException state, nothing, charge_day, no_price, low_price|\App\Modules\Sales\Support\SalesException
     */
    public static function charge(HotelStay $stay, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($stay, $data, $userId) {
            $row = Stays::lock($stay);
            $key = self::key($data);

            if (($again = self::salesOf([(string) $row->getKey()])->whereRaw("meta->>'hotel_form_key' = ?", [$key])->first()) !== null) {
                return $again;
            }
            if ($row->state !== HotelStay::IN) {
                throw new HotelException('hotel_bills.not_in', ['state' => $row->stateLabel()]);
            }

            $today = HotelStay::today();
            $day = filled($data['day'] ?? null) ? (string) $data['day'] : $today;

            if ($day > $today || $day < self::inDay($row)) {
                throw new HotelException('hotel_bills.charge_day', [], 'day');
            }

            $business = Business::query()->findOrFail($row->business_id);
            $lines = self::chargeLines($business, $data);
            $room = $row->rooms()->first(fn ($r) => (string) $r->getKey() === (string) ($data['room_id'] ?? '')) ?? $row->rooms()->first();
            [$voucher] = SalesService::createSale($business, [
                'party_id' => (string) $row->party_id, 'voucher_date' => $day, 'notes' => __('hotel_bills.papers.charge', ['room' => self::bn((string) $room?->number), 'code' => $row->code()], 'bn'), 'override_reason' => $data['override_reason'] ?? null, 'items' => $lines,
                'job_operation_id' => (string) $row->operation_id, 'extra_meta' => self::meta($row, self::CHARGE) + ['hotel_form_key' => $key, 'hotel_room' => (string) $room?->number],
            ], $userId);
            self::settle($row);
            Audit::record('service.hotel.bill.charged', $row->operation, summary: __('hotel_bills.audit.charged', ['code' => $row->code(), 'number' => $voucher->number], 'bn'), business: $business);

            return $voucher;
        });
    }

    /** Something was written on the room by mistake: it goes, and goods go back to the stock. Only while the guest is in the house. @throws HotelException state, reason, not_of_stay|\App\Modules\Sales\Support\SalesException */
    public static function uncharge(HotelStay $stay, Voucher $sale, string $reason, string $userId): void
    {
        DB::transaction(function () use ($stay, $sale, $reason, $userId) {
            $row = Stays::lock($stay);

            if ($sale->voucher_type !== 'sale' || $sale->metaValue('hotel_stay_id') !== (string) $row->getKey() || $sale->metaValue('hotel_kind') !== self::CHARGE) {
                throw new HotelException('hotel_bills.not_of_stay', [], 'reason');
            }
            if ($row->state !== HotelStay::IN) {
                throw new HotelException('hotel_bills.not_in', ['state' => $row->stateLabel()], 'reason');
            }
            if (mb_strlen(trim($reason)) < 3) {
                throw new HotelException('hotel_bills.reason', [], 'reason');
            }

            // Taken back already (a second press): nothing more.
            Voucher::query()->withoutGlobalScope('business')->whereKey($sale->getKey())->value('status') === Voucher::POSTED && SalesService::reverseSale($sale, mb_substr(__('hotel_bills.papers.uncharged', ['code' => $row->code()], 'bn').': '.trim($reason), 0, 250), $userId);
        });
    }

    /**
     * "The bill of the rooms so far": the nights before $upTo that are not billed yet, one sale of today. Null = there was nothing to bill (also the second of two presses).
     *
     * @throws HotelException state, bill_day|\App\Modules\Sales\Support\SalesException
     */
    public static function billNights(HotelStay $stay, string $upTo, string $userId, ?string $overrideReason = null): ?Voucher
    {
        return DB::transaction(function () use ($stay, $upTo, $userId, $overrideReason) {
            $row = Stays::lock($stay);

            if ($row->state !== HotelStay::IN) {
                throw new HotelException('hotel_bills.not_in', ['state' => $row->stateLabel()]);
            }
            if ($upTo > HotelStay::today()) {
                throw new HotelException('hotel_bills.bill_day', [], 'up_to');
            }

            $business = Business::query()->findOrFail($row->business_id);
            $voucher = self::sell($business, $row, self::openNights($row)->filter(fn (HotelStayNight $n) => $n->night->toDateString() < $upTo)->values(), HotelStay::today(), ['override_reason' => $overrideReason], $userId);

            if ($voucher !== null) {
                self::settle($row);
                Audit::record('service.hotel.bill.rooms', $row->operation, summary: __('hotel_bills.audit.rooms', ['code' => $row->code(), 'number' => $voucher->number], 'bn'), business: $business);
            }

            return $voucher;
        });
    }

    /**
     * The guest leaves: the nights that are not billed yet become one bill, the money is set against it, and what is left is paid now, owed, or paid by the agent; then the rooms are free. Twice pressed = once.
     *
     * @param  array<string, mixed>  $data  form_key; day (the day he left, empty = today; later than booked: these nights are added first, at the price of the list); bill_rest (bool: nights he booked and did not sleep are billed too);
     *                                      seen_paisa (what the page showed as the whole, null = do not compare); discount_type, discount_value; amount (taka) and account_id: money now; agent (taka that the agent owes for him);
     *                                      back (taka of what is over that goes back to him now); override_reason
     *
     * @throws HotelException state, leave_day, billed_later, changed, no_discount, over_left, back_over, no_agent|\App\Modules\Sales\Support\SalesException|\Throwable what Stays refuses
     */
    public static function checkOut(HotelStay $stay, array $data, string $userId): HotelStay
    {
        return DB::transaction(function () use ($stay, $data, $userId) {
            $row = Stays::lock($stay);

            if ($row->state === HotelStay::OUT) {
                return $row;
            }
            if ($row->state !== HotelStay::IN) {
                throw new HotelException('hotel_bills.not_in', ['state' => $row->stateLabel()]);
            }

            $key = self::key($data);
            $day = self::leaveDay($row, $data['day'] ?? null);
            $business = Business::query()->findOrFail($row->business_id);
            $day > $row->leave_on->toDateString() && $row = Stays::lock(Stays::extend($row, $day, $userId));
            $whole = ! empty($data['bill_rest']);
            $nights = self::openNights($row)->filter(fn (HotelStayNight $n) => $whole || $n->night->toDateString() < $day)->values();
            $plain = self::figures($row);

            if (($data['seen_paisa'] ?? null) !== null && (int) $data['seen_paisa'] !== $plain['rooms'] - $plain['to_bill'] + $plain['charges'] + self::worth($business, $nights)['total']) {
                throw new HotelException('hotel_bills.changed');
            }

            $off = filled($data['discount_value'] ?? null) && (float) $data['discount_value'] > 0;

            if ($off && $nights->sum('price_paisa') <= 0) {
                throw new HotelException('hotel_bills.no_discount', [], 'discount_value');
            }

            $paisa = fn (string $f) => filled($data[$f] ?? null) ? Money::toPaisa((string) $data[$f]) : 0;
            [$now, $agent, $back] = [$paisa('amount'), $paisa('agent'), $paisa('back')];

            if ($agent > 0 && ($row->agent_id === null || ! class_exists(AgentMoney::class))) {
                throw new HotelException('hotel_bills.no_agent', [], 'agent');
            }

            // Money first, so that the credit limit sees what is really owed. The same form after an undone check-out: its money is here already.
            $now > 0 && self::own([(string) $row->getKey()])->whereRaw("meta->>'hotel_form_key' = ?", [$key])->doesntExist() && self::collect($row, $now, $data['account_id'] ?? null, $key, $userId);
            self::sell($business, $row, $nights, $day, $data + ['settled' => $agent, 'at_leaving' => true], $userId);
            Rooms::dirty($business, Stays::roomsNow($row->unsetRelation('nights')), $userId);
            $row = Stays::lock(Stays::checkOut($row, $day, $userId));
            self::settle($row);
            $after = self::figures($row);

            if (($now > 0 || $agent > 0) && $after['over'] > 0 || $agent > $after['due']) {
                // Without what he pays now this was left.
                throw new HotelException('hotel_bills.over_left', ['left' => Money::show(max(0, $now + $after['due'] - $after['over']))], $agent > 0 ? 'agent' : 'paid');
            }
            if ($back > $after['over']) {
                throw new HotelException('hotel_bills.back_over', ['left' => Money::show($after['over'])], 'back');
            }

            if ($agent > 0) {
                AgentMoney::guestPaidAgent($row, $agent, $userId);
                self::settle($row);
            }

            $back > 0 && self::spend($row, $back, 'given_back', $userId, $data['account_id'] ?? null);
            Audit::record('service.hotel.bill.checked_out', $row->operation, summary: __('hotel_bills.audit.checked_out', ['code' => $row->code()], 'bn'), business: $business);
            $stay->setRawAttributes($row->getAttributes(), true)->setRelations([]);

            return $row;
        });
    }

    /** The guest did not leave yet, or the last bill was wrong: that bill goes, he is in the house again and money that was taken stays for him. @throws HotelException state, reason|\App\Modules\Sales\Support\SalesException */
    public static function undoCheckOut(HotelStay $stay, string $reason, string $userId): HotelStay
    {
        return DB::transaction(function () use ($stay, $reason, $userId) {
            $row = Stays::lock($stay);

            if ($row->state !== HotelStay::OUT) {
                throw new HotelException('hotel_bills.not_out', ['state' => $row->stateLabel()], 'reason');
            }
            if (mb_strlen(trim($reason)) < 3) {
                throw new HotelException('hotel_bills.reason', [], 'reason');
            }

            $sale = self::salesOf([(string) $row->getKey()])->whereRaw("meta->>'hotel_leaving' = 'true'")->orderByDesc('created_at')->first();
            // With a bill StayKeeper does the rest, as it does from any other page.
            $sale !== null ? SalesService::reverseSale($sale, mb_substr(__('hotel_bills.papers.undone', ['code' => $row->code()], 'bn').': '.trim($reason), 0, 250), $userId) : self::backIn($row, trim($reason), $userId);
            $row = Stays::lock($row);
            $stay->setRawAttributes($row->getAttributes(), true)->setRelations([]);

            return $row;
        });
    }

    /** He is in the house again and his money is set right. Called by undoCheckOut() and StayKeeper, inside a transaction that holds the stay. */
    public static function backIn(HotelStay $row, ?string $reason, ?string $userId): void
    {
        $row = Stays::lock(Stays::undoCheckOut($row, $reason ?? (string) __('hotel_bills.papers.undone', ['code' => $row->code()], 'bn'), $userId));
        self::settle($row);
        Audit::record('service.hotel.bill.back_in', $row->operation, summary: __('hotel_bills.audit.back_in', ['code' => $row->code()], 'bn'), business: $row->business_id);
    }

    /**
     * The booking is called off, or the guest did not come: the nights are free at once, and what was written of the guests goes. What stays with the hotel and what goes back is said here, by the rules of the booking or another sum with a word; the rest stands for the guest.
     *
     * @param  array<string, mixed>  $data  form_key, state (cancelled | no_show), reason, keep_paisa, back_paisa, account_id, why (needed when keep_paisa is not what the rules say)
     *
     * @throws HotelException state, billed, too_soon, reason, keep_over, why
     */
    public static function callOff(HotelStay $stay, array $data, string $userId): HotelStay
    {
        return DB::transaction(function () use ($stay, $data, $userId) {
            $row = Stays::lock($stay);

            if ($row->isOff()) {
                return $row;
            }
            if ($row->state !== HotelStay::BOOKED) {
                throw new HotelException('hotel_bills.not_booked', ['state' => $row->stateLabel()], 'reason');
            }

            $state = ($data['state'] ?? null) === HotelStay::NO_SHOW ? HotelStay::NO_SHOW : HotelStay::CANCELLED;
            $today = HotelStay::today();
            $arrive = $row->arrive_on->toDateString();
            $reason = trim((string) ($data['reason'] ?? ''));
            $why = trim((string) ($data['why'] ?? ''));
            $business = Business::query()->findOrFail($row->business_id);
            $money = self::figures($row);
            $paid = $money['paid'];
            $keep = max(0, (int) ($data['keep_paisa'] ?? 0));
            $back = max(0, (int) ($data['back_paisa'] ?? 0));
            $rule = StayRules::kept(StayRules::ofStay($row, $business), $state, $arrive, $today, $paid);

            if ($money['billed'] > 0) {
                throw new HotelException('hotel_bills.billed', [], 'reason');
            }
            if ($state === HotelStay::NO_SHOW && $arrive > $today) {
                throw new HotelException('hotel_bills.too_soon', [], 'state');
            }
            if ($state === HotelStay::CANCELLED && mb_strlen($reason) < 3) {
                throw new HotelException('hotel_bills.reason', [], 'reason');
            }
            if ($keep + $back > $paid) {
                throw new HotelException('hotel_bills.keep_over', ['paid' => Money::show($paid)], 'keep');
            }
            if ($rule !== null && $keep !== $rule && mb_strlen($why) < 3) {
                throw new HotelException('hotel_bills.why', ['sum' => Money::show($rule)], 'why');
            }

            $keep > 0 && self::spend($row, $keep, 'kept', $userId);
            $back > 0 && self::spend($row, $back, 'given_back', $userId, $data['account_id'] ?? null);
            $row = Stays::cancel($row, $state, mb_substr($reason !== '' ? $reason : (string) __('hotel_bills.papers.no_show', [], 'bn'), 0, 200), $userId);
            Guests::gone($row);
            Audit::record('service.hotel.bill.called_off', $row->operation, summary: __('hotel_bills.audit.'.$state, ['code' => $row->code()], 'bn'), meta: array_filter(['reason' => $reason, 'why' => $why]), business: $business);
            $stay->setRawAttributes($row->getAttributes(), true)->setRelations([]);

            return $row;
        });
    }

    /**
     * Money that is over (called off, or it cost less than was paid) goes back to the guest, or stays as an income.
     *
     * @throws HotelException form, nothing_left, back_over
     */
    public static function settleOver(HotelStay $stay, int $paisa, bool $keep, ?string $accountId, string $userId, string $formKey): void
    {
        DB::transaction(function () use ($stay, $paisa, $keep, $accountId, $userId, $formKey) {
            $row = Stays::lock($stay);

            // The same form a second time: it is done already.
            if (self::own([(string) $row->getKey()])->whereRaw("meta->'allocations' @> ?::jsonb", [json_encode([['hotel_key' => strtolower($formKey)]])])->exists()) {
                return;
            }

            self::settle($row);
            $over = self::figures($row)['over'];

            if ($over <= 0) {
                throw new HotelException('hotel_bills.nothing_left', [], 'back');
            }
            if ($paisa <= 0 || $paisa > $over) {
                throw new HotelException('hotel_bills.back_over', ['left' => Money::show($over)], 'back');
            }

            self::spend($row, $paisa, $keep ? 'kept' : 'given_back', $userId, $accountId, strtolower($formKey));
        });
    }

    /**
     * Sets the money of the stay against its bills, the oldest first: money that is set against a bill that does not stand, or for more than is owed on it, is free again; then free money pays what is open. Inside a transaction that holds the stay.
     */
    public static function settle(HotelStay $stay): void
    {
        $sales = self::salesOf([(string) $stay->getKey()])->get();
        $payer = $sales->mapWithKeys(fn (Voucher $v) => [(string) $v->getKey() => (string) $v->party_id])->all();
        $open = self::openOf((string) $stay->business_id, $sales);

        foreach (self::own([(string) $stay->getKey()])->lockForUpdate()->get() as $paid) {
            $meta = (array) $paid->meta;
            $rows = [];
            $free = (int) $paid->total_paisa;

            foreach ((array) ($meta['allocations'] ?? []) as $a) {
                $id = (string) ($a['voucher_id'] ?? '');
                $sum = (int) ($a['amount_paisa'] ?? 0);

                if (! empty($a['hotel_done'])) {
                    // Given back or kept: StayKeeper takes it out when that is undone.
                } elseif (! isset($open[$id])) {
                    // Set against a bill that is gone; money that a person set against another sale on a common page is left alone.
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
                // Money of one person never pays the bill of another.
                $take = $payer[$id] === (string) $paid->party_id ? min($free, max(0, $open[$id])) : 0;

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

    /** @return array{rooms: int, to_bill: int, charges: int, total: int, paid: int, due: int, over: int, billed: int, vat: int, taken: int, agent: int, free: int, kept: int, back: int} paisa, see figuresOf() */
    public static function figures(HotelStay $stay): array
    {
        return self::figuresOf(Business::query()->findOrFail($stay->business_id), [$stay])[(string) $stay->getKey()];
    }

    /**
     * The account of stays, with a fixed number of queries. rooms = nights that are billed (less returns) and those still to bill with the VAT they will have; to_bill = these last alone; charges = food, laundry and the rest; total = both;
     * paid = what of the money still counts for this stay; due and over = what is left or too much; billed = all sales less returns; vat = in total; taken = all money that came from the guest; agent = what his agent owes for him;
     * free = set against no bill; kept and back = what stayed here and what went back.
     *
     * @param  iterable<HotelStay>  $stays
     * @return array<string, array{rooms: int, to_bill: int, charges: int, total: int, paid: int, due: int, over: int, billed: int, vat: int, taken: int, agent: int, free: int, kept: int, back: int}>
     */
    public static function figuresOf(Business $business, iterable $stays): array
    {
        $ids = collect($stays)->map(fn (HotelStay $s) => (string) $s->getKey())->unique()->values()->all();

        if ($ids === []) {
            return [];
        }

        $all = self::salesOf($ids)->get();
        $open = self::openOf((string) $business->getKey(), $all, $worth, $vatBack);
        $sales = $all->groupBy(fn (Voucher $v) => (string) $v->metaValue('hotel_stay_id'));
        $money = self::own($ids)->get()->groupBy(fn (Voucher $v) => (string) $v->metaValue('hotel_stay_id'));
        $coming = HotelStayNight::query()->withoutGlobalScope('business')->whereIn('stay_id', $ids)->whereNull('released_at')->whereNull('voucher_id')->orderBy('night')->get()->groupBy('stay_id');
        $vatOf = self::vatRule($business);
        $out = [];

        foreach ($ids as $id) {
            $done = ['kept' => 0, 'given_back' => 0];
            [$rooms, $charges, $left, $vat] = [0, 0, 0, 0];

            foreach ($sales->get($id) ?? [] as $sale) {
                $key = (string) $sale->getKey();
                $sale->metaValue('hotel_kind') === self::ROOMS ? $rooms += $worth[$key] : $charges += $worth[$key];
                $left += $open[$key];
                $vat += (int) $sale->metaValue('vat_total_paisa', 0) - ($vatBack[$key] ?? 0);
            }

            $mine = $money->get($id) ?? collect();

            foreach ($mine as $paid) {
                foreach ((array) $paid->metaValue('allocations', []) as $a) {
                    isset($done[$a['hotel_done'] ?? '']) && $done[$a['hotel_done']] += (int) ($a['amount_paisa'] ?? 0);
                }
            }

            $toBill = self::worthWith($vatOf, $coming->get($id) ?? collect());
            $free = (int) $mine->sum(fn (Voucher $v) => self::freeOf($v));
            $billed = $rooms + $charges;
            $total = $billed + $toBill['total'];
            $paid = $billed - $left + $free;
            $out[$id] = ['rooms' => $rooms + $toBill['total'], 'to_bill' => $toBill['total'], 'charges' => $charges, 'total' => $total, 'paid' => $paid, 'due' => max(0, $total - $paid), 'over' => max(0, $paid - $total),
                'billed' => $billed, 'vat' => $vat + $toBill['vat'], 'taken' => (int) $mine->where('voucher_type', 'collection')->sum('total_paisa'), 'agent' => (int) $mine->where('voucher_type', 'hotel_agent_due')->sum('total_paisa'), 'free' => $free, 'kept' => $done['kept'], 'back' => $done['given_back']];
        }

        return $out;
    }

    /** Papers of the stay for its page: bills, money in, money back or kept, things given back; those that do not stand too; the newest last. @return Collection<int, Voucher> */
    public static function papers(HotelStay $stay): Collection
    {
        $id = (string) $stay->getKey();
        $of = fn (string $type) => Voucher::query()->withoutGlobalScope('business')->where('business_id', $stay->business_id)->where('voucher_type', $type);
        $sales = self::salesOf([$id], false)->get();

        return $sales->concat(self::own([$id], false)->get())
            ->concat($of('sale_return')->whereIn('ref_voucher_id', $sales->modelKeys())->get())
            ->concat($of('advance_back')->whereRaw("meta->>'hotel_stay_id' = ?", [$id])->get())
            ->concat($of('income')->where('party_id', $stay->party_id)->where('operation_id', $stay->operation_id)->get())
            ->sortBy([['voucher_date', 'asc'], ['created_at', 'asc']])->values();
    }

    /** What these nights come to on one bill, reckoned as the sale reckons it. @param Collection<int, HotelStayNight> $nights @return array{net: int, vat: int, total: int} */
    public static function worth(Business $business, Collection $nights): array
    {
        return self::worthWith(self::vatRule($business), $nights);
    }

    /** Nights of a stay that are kept and not billed yet, by day. @return Collection<int, HotelStayNight> */
    public static function openNights(HotelStay $stay): Collection
    {
        return HotelStayNight::query()->withoutGlobalScope('business')->where('stay_id', $stay->getKey())->whereNull('released_at')->whereNull('voucher_id')->with('room')->orderBy('night')->orderBy('room_id')->get();
    }

    /**
     * The nights as lines of a bill: one for each room and price ("Room 104, 3 nights").
     *
     * @param  Collection<int, HotelStayNight>  $nights
     * @return list<array{room: string, from: string, to: string, qty: int, rate: int, paisa: int}>
     */
    public static function lines(Collection $nights): array
    {
        return $nights->filter(fn (HotelStayNight $n) => $n->price_paisa > 0)->groupBy(fn (HotelStayNight $n) => $n->room_id.'|'.$n->price_paisa)
            ->map(fn (Collection $g) => ['room' => (string) $g->first()->room?->number, 'from' => $g->min('night')->toDateString(), 'to' => $g->max('night')->toDateString(), 'qty' => $g->count(), 'rate' => (int) $g->first()->price_paisa, 'paisa' => (int) $g->sum('price_paisa')])->sortBy([['room', 'asc'], ['from', 'asc']])->values()->all();
    }

    /** The day a guest left, as it may be typed: from the day he came to today. @throws HotelException leave_day, billed_later */
    public static function leaveDay(HotelStay $stay, ?string $typed): string
    {
        $today = HotelStay::today();
        $day = filled($typed) ? $typed : $today;

        if ($day > $today || $day < $stay->arrive_on->toDateString()) {
            throw new HotelException('hotel_bills.leave_day', [], 'day');
        }

        $last = HotelStayNight::query()->withoutGlobalScope('business')->where('stay_id', $stay->getKey())->whereNull('released_at')->whereNotNull('voucher_id')->max('night');

        if ($last !== null && substr((string) $last, 0, 10) >= $day) {
            throw new HotelException('hotel_bills.billed_later', ['day' => Display::date(CarbonImmutable::parse($last))], 'day');
        }

        return $day;
    }

    /**
     * What a check-out on this day comes to, before anything is written: nights to bill (with those that come on top when he stays longer than booked, at the price of the list), nights he booked and did not sleep, and the account with them.
     *
     * @return array{day: string, lines: list<array<string, mixed>>, extra: int, unslept: int, unslept_paisa: int, unpriced: bool, nights: int, vat: int, billed_rooms: int, charges: int, total: int, paid: int, due: int, over: int}
     *
     * @throws HotelException leave_day, billed_later
     */
    public static function reckon(HotelStay $stay, ?string $typed, bool $whole): array
    {
        $business = Business::query()->findOrFail($stay->business_id);
        $day = self::leaveDay($stay, $typed);
        $leave = $stay->leave_on->toDateString();
        $open = self::openNights($stay);
        $extra = collect();

        foreach ($day > $leave ? Stays::roomsNow($stay) : [] as $room) {
            // As Stays::change() does it: a price that was agreed goes on, else the list counts.
            $last = $stay->nights->where('room_id', $room->getKey())->sortBy(fn (HotelStayNight $n) => $n->night)->last();
            $agreed = $last !== null && $last->list_paisa !== $last->price_paisa && ! $last->priceMissing() ? $last->price_paisa : null;

            foreach (Rates::nights($room->type, $leave, $day) as $night => $price) {
                $extra->push((new HotelStayNight)->forceFill(['room_id' => $room->getKey(), 'night' => $night, 'list_paisa' => $price, 'price_paisa' => (int) ($agreed ?? $price)])->setRelation('room', $room));
            }
        }

        $unslept = $open->filter(fn (HotelStayNight $n) => $n->night->toDateString() >= $day)->values();
        $nights = $open->diff($whole ? [] : $unslept)->values()->toBase()->concat($extra);
        $worth = self::worth($business, $nights);
        $now = self::figures($stay);
        $total = $now['total'] - $now['to_bill'] + $worth['total'];

        return ['day' => $day, 'lines' => self::lines($nights), 'extra' => $extra->count(), 'unslept' => $unslept->count(), 'unslept_paisa' => (int) $unslept->sum('price_paisa'), 'unpriced' => $nights->contains(fn (HotelStayNight $n) => $n->priceMissing()),
            'nights' => $worth['total'], 'vat' => $now['vat'] - self::worth($business, $open)['vat'] + $worth['vat'], 'billed_rooms' => $now['rooms'] - $now['to_bill'], 'charges' => $now['charges'], 'total' => $total, 'paid' => $now['paid'], 'due' => max(0, $total - $now['paid']), 'over' => max(0, $now['paid'] - $total)];
    }

    /** Money of these stays. @param list<string> $ids @return Builder<Voucher> */
    public static function own(array $ids, bool $standing = true): Builder
    {
        return self::named(Voucher::query()->withoutGlobalScope('business')->whereIn('voucher_type', self::PAYS), $ids, $standing);
    }

    /** Bills of these stays. @param list<string> $ids @return Builder<Voucher> */
    public static function salesOf(array $ids, bool $standing = true): Builder
    {
        return self::named(Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'sale'), $ids, $standing);
    }

    /** What of a payment is set against nothing. */
    public static function freeOf(Voucher $paid): int
    {
        return max(0, (int) $paid->total_paisa - (int) array_sum(array_map(fn ($a) => (int) ($a['amount_paisa'] ?? 0), (array) $paid->metaValue('allocations', []))));
    }

    // -------------------------------------------------------------- inside

    /** @param Builder<Voucher> $query @param list<string> $ids @return Builder<Voucher> */
    private static function named(Builder $query, array $ids, bool $standing): Builder
    {
        return $query->when($standing, fn ($q) => $q->where('status', Voucher::POSTED))->whereRaw("meta->>'hotel_stay_id' IS NOT NULL")->whereRaw("meta->>'hotel_stay_id' = ANY(?)", ['{'.implode(',', $ids).'}'])->orderBy('created_at')->orderBy('id');
    }

    /** @return array<string, mixed> */
    private static function meta(HotelStay $row, ?string $kind = null): array
    {
        return array_filter(['hotel_stay_id' => (string) $row->getKey(), 'hotel_stay_number' => $row->code(), 'hotel_kind' => $kind]);
    }

    /** Day of the check-in in Dhaka. */
    private static function inDay(HotelStay $row): string
    {
        return $row->checked_in_at?->setTimezone('Asia/Dhaka')->toDateString() ?? $row->arrive_on->toDateString();
    }

    private static function collect(HotelStay $row, int $paisa, ?string $accountId, string $key, string $userId): Voucher
    {
        $business = Business::query()->findOrFail($row->business_id);

        return SalesService::createCollection($business, [
            'party_id' => (string) $row->party_id, 'voucher_date' => HotelStay::today(), 'notes' => __('hotel_bills.papers.money', ['code' => $row->code()], 'bn'), 'allocate' => false,
            'payments' => [['account_id' => $accountId ?: SalesBook::cashAccountId($business), 'amount' => Money::toTaka($paisa)]], 'meta' => self::meta($row) + ['hotel_form_key' => $key],
        ], $userId);
    }

    /**
     * One sale for these nights, which are marked with it; null when they cost nothing.
     *
     * @param  Collection<int, HotelStayNight>  $nights
     * @param  array<string, mixed>  $data  discount_type, discount_value, override_reason, settled (paisa that the agent owes in the same moment), at_leaving
     */
    private static function sell(Business $business, HotelStay $row, Collection $nights, string $day, array $data, string $userId): ?Voucher
    {
        if ($nights->sum('price_paisa') <= 0) {
            return null;
        }

        $item = StayItems::of($business, StayItems::ROOM);
        $off = filled($data['discount_value'] ?? null) && (float) $data['discount_value'] > 0;
        $off && self::twice($business, $nights, SaleBuilder::discount(($data['discount_type'] ?? null) === 'percent' ? 'percent' : 'amount', (string) $data['discount_value'], (int) $nights->sum('price_paisa')), $userId);
        [$voucher] = SalesService::createSale($business, [
            'party_id' => (string) $row->party_id, 'voucher_date' => $day, 'notes' => __('hotel_bills.papers.rooms', ['code' => $row->code()], 'bn'), 'override_reason' => $data['override_reason'] ?? null, 'settled_paisa' => (int) ($data['settled'] ?? 0),
            'items' => array_map(fn (array $l) => ['item_id' => (string) $item->getKey(), 'unit_id' => (string) $item->base_unit_id, 'qty' => (string) $l['qty'], 'rate' => Money::toTaka($l['rate']), 'line_name' => (string) __('hotel_bills.papers.room_line', ['room' => self::bn($l['room']), 'n' => self::bn((string) $l['qty'])], 'bn')], self::lines($nights)),
            'bill_discount_type' => ($data['discount_type'] ?? null) === 'percent' ? 'percent' : 'amount', 'bill_discount_value' => $off ? (string) $data['discount_value'] : null,
            'job_operation_id' => (string) $row->operation_id, 'extra_meta' => self::meta($row, self::ROOMS) + (empty($data['at_leaving']) ? [] : ['hotel_leaving' => true]),
        ], $userId);
        Stays::billed($nights->modelKeys(), (string) $voucher->getKey());

        return $voucher;
    }

    /**
     * A price that was lowered when he booked, no more than this person may give, counts with the discount: the limit is not there once for each of the two. A lower one was agreed by who may give more and is not asked about again. Refused as DiscountLimits says.
     *
     * @param  Collection<int, HotelStayNight>  $nights
     */
    private static function twice(Business $business, Collection $nights, int $discount, string $userId): void
    {
        $limit = DiscountLimits::limitFor($business, $userId);
        $list = (int) $nights->sum(fn (HotelStayNight $n) => max($n->price_paisa, (int) $n->list_paisa));
        $less = $list - (int) $nights->sum('price_paisa');
        $limit !== null && $less > 0 && DiscountLimits::within($less, $list, $limit) && DiscountLimits::check($business, $userId, $list, $less + $discount);
    }

    /** @param array<string, mixed> $data @return list<array<string, mixed>> lines for the sale @throws HotelException */
    private static function chargeLines(Business $business, array $data): array
    {
        // The keys stay: a refusal names the row of the form.
        $goods = array_filter((array) ($data['goods'] ?? []), fn ($r) => is_array($r) && filled($r['item_id'] ?? null));
        $services = array_filter((array) ($data['services'] ?? []), fn ($r) => is_array($r) && (filled($r['rate'] ?? null) || filled($r['name'] ?? null)));

        if ($goods === [] && $services === []) {
            throw new HotelException('hotel_bills.nothing');
        }

        $items = Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', array_column($goods, 'item_id'))->get()->keyBy(fn (Item $i) => (string) $i->getKey());
        $store = null;
        $out = [];

        foreach ($goods as $i => $r) {
            $item = $items->get((string) $r['item_id']) ?? throw new HotelException('hotel_bills.nothing', [], "goods.$i.item_id");
            $list = $item->sell_price === null ? null : Money::toPaisa((string) $item->sell_price);
            $rate = filled($r['rate'] ?? null) ? Money::toPaisa((string) $r['rate']) : ($list ?? throw new HotelException('hotel_bills.no_price', ['item' => $item->name], "goods.$i.rate"));

            if ($list !== null && $rate < $list && empty($data['own_price'])) {
                throw new HotelException('hotel_bills.low_price', ['item' => $item->name, 'sum' => Money::show($list)], "goods.$i.rate");
            }

            $stocked = $item->item_type !== 'service' && $item->track_stock;
            $stocked && $store ??= SalesForms::defaultStore($business);
            $out[] = ['item_id' => (string) $item->getKey(), 'unit_id' => (string) $item->base_unit_id, 'qty' => filled($r['qty'] ?? null) ? (string) $r['qty'] : '1', 'rate' => Money::toTaka($rate)] + ($stocked ? ['stock_location_id' => $store] : []);
        }

        foreach ($services as $i => $r) {
            $kind = in_array($r['kind'] ?? null, StayItems::SERVICES, true) ? (string) $r['kind'] : 'other';
            blank($r['rate'] ?? null) && throw new HotelException('hotel_bills.no_price', ['item' => filled($r['name'] ?? null) ? (string) $r['name'] : (string) __('hotel_bills.services.'.$kind)], "services.$i.rate");
            $item = StayItems::of($business, $kind);
            $out[] = ['item_id' => (string) $item->getKey(), 'unit_id' => (string) $item->base_unit_id, 'qty' => filled($r['qty'] ?? null) ? (string) $r['qty'] : '1', 'rate' => (string) $r['rate'], 'line_name' => filled($r['name'] ?? null) ? mb_substr(trim((string) $r['name']), 0, 150) : (string) __('hotel_bills.services.'.$kind, [], 'bn')];
        }

        return $out;
    }

    /** Free money of the stay is spent on a paper: kept (income 4090 that the guest "owes", no money moves) or given back (KF, Dr 1100 of the guest / Cr money). Inside a transaction that has the lock. */
    private static function spend(HotelStay $row, int $paisa, string $how, string $userId, ?string $accountId = null, ?string $formKey = null): void
    {
        $business = Business::query()->findOrFail($row->business_id);

        if ($how === 'kept') {
            $voucher = CategoryVouchers::record($business, 'income', ['voucher_date' => HotelStay::today(), 'party_id' => (string) $row->party_id, 'operation_id' => (string) $row->operation_id, 'notes' => __('hotel_bills.papers.kept', ['code' => $row->code()], 'bn'),
                'lines' => [['account_id' => SalesBook::accountId((string) $business->getKey(), self::KEPT), 'amount_paisa' => $paisa, 'operation_id' => (string) $row->operation_id, 'description' => __('hotel_bills.papers.kept_line', [], 'bn')]]], $userId);
        } else {
            $lines = SaleBuilder::moneyLines($business, [['account_id' => $accountId ?: SalesBook::cashAccountId($business), 'amount' => Money::toTaka($paisa)]], 'account_id');
            $voucher = Vouchers::create($business, 'advance_back', ['voucher_date' => HotelStay::today(), 'party_id' => (string) $row->party_id, 'notes' => __('hotel_bills.papers.back', ['code' => $row->code()], 'bn'), 'meta' => self::meta($row)],
                [['line_kind' => 'account', 'account_id' => SalesBook::accountId((string) $business->getKey(), AdvanceBackType::DUE), 'amount_paisa' => $paisa], ...$lines], $userId);
        }

        $left = $paisa;

        foreach (self::own([(string) $row->getKey()])->lockForUpdate()->get()->sortBy(fn (Voucher $v) => $v->voucher_type === 'collection' ? 0 : 1) as $paid) {
            $take = (string) $paid->party_id === (string) $row->party_id ? min($left, self::freeOf($paid)) : 0;

            if ($take > 0) {
                $meta = (array) $paid->meta;
                $meta['allocations'] = [...array_values((array) ($meta['allocations'] ?? [])), ['voucher_id' => (string) $voucher->getKey(), 'number' => (string) $voucher->number, 'amount_paisa' => $take, 'hotel_done' => $how] + ($formKey === null ? [] : ['hotel_key' => $formKey])];
                $paid->forceFill(['meta' => $meta])->save();
                $left -= $take;
            }
        }

        if ($left > 0) {
            throw new HotelException('hotel_bills.nothing_left', [], 'back');
        }

        Audit::record('service.hotel.bill.'.$how, $row->operation, summary: __('hotel_bills.audit.'.$how, ['code' => $row->code()], 'bn'), business: $business);
    }

    /**
     * What is owed on each of these sales now; below zero = more was set against it than it comes to (part of it was taken back).
     *
     * @param  iterable<Voucher>  $sales
     * @param  array<string, int>|null  $worth  the sale less what came back
     * @param  array<string, int>|null  $vatBack  VAT in what came back
     * @return array<string, int>
     */
    private static function openOf(string $businessId, iterable $sales, ?array &$worth = null, ?array &$vatBack = null): array
    {
        $worth = $open = $vatBack = $parties = [];

        foreach ($sales as $sale) {
            $worth[(string) $sale->getKey()] = (int) $sale->total_paisa;
            $open[(string) $sale->getKey()] = (int) $sale->total_paisa - (int) $sale->paid_paisa;
            $parties[(string) $sale->party_id] = true;
        }

        if ($open === []) {
            return [];
        }

        $returns = Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'sale_return')->where('status', Voucher::POSTED)->whereIn('ref_voucher_id', array_keys($open))->get(['id', 'ref_voucher_id', 'total_paisa', 'paid_paisa']);
        $vats = $returns->isEmpty() ? [] : VoucherLine::query()->withoutGlobalScope('business')->whereIn('voucher_id', $returns->modelKeys())->groupBy('voucher_id')->selectRaw("voucher_id, coalesce(sum((meta->'vat'->>'vat_paisa')::bigint), 0) as vat")->pluck('vat', 'voucher_id');

        foreach ($returns as $back) {
            $id = (string) $back->ref_voucher_id;
            $worth[$id] -= (int) $back->total_paisa;
            $open[$id] -= (int) $back->total_paisa - (int) $back->paid_paisa;
            $vatBack[$id] = ($vatBack[$id] ?? 0) + (int) ($vats[(string) $back->getKey()] ?? 0);
        }

        foreach (Voucher::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('party_id', array_keys($parties))->whereIn('voucher_type', array_unique([...SalesBook::CLOSERS, ...self::PAYS]))->where('status', Voucher::POSTED)->get(['id', 'meta']) as $paid) {
            foreach ((array) $paid->metaValue('allocations', []) as $a) {
                isset($open[$id = (string) ($a['voucher_id'] ?? '')]) && $open[$id] -= (int) ($a['amount_paisa'] ?? 0);
            }
        }

        return $open;
    }

    /** VAT of a sum for a room, and whether it is inside the price; null when the business has no VAT. @return array{0: mixed, 1: bool}|null */
    private static function vatRule(Business $business): ?array
    {
        if (! VatBook::enabled($business)) {
            return null;
        }

        $id = StayItems::ids($business)[StayItems::ROOM] ?? null;

        return [$id === null ? VatBook::defaultRate($business) : (VatBook::ratesFor($business, [$id])[$id] ?? null), VatBook::inclusive($business)];
    }

    /** @param array{0: mixed, 1: bool}|null $rule @param Collection<int, HotelStayNight> $nights @return array{net: int, vat: int, total: int} */
    private static function worthWith(?array $rule, Collection $nights): array
    {
        $net = (int) $nights->sum('price_paisa');
        $vat = 0;

        if ($rule !== null && $net > 0) {
            // Line by line, as the sale rounds it.
            foreach ($nights->where('price_paisa', '>', 0)->groupBy(fn (HotelStayNight $n) => $n->room_id.'|'.$n->price_paisa) as $group) {
                $vat += VatBook::lineVatWith($rule[0], (int) $group->sum('price_paisa'), $rule[1])['vat_paisa'];
            }
        }

        return ['net' => $net, 'vat' => $vat, 'total' => $net + ($rule !== null && ! $rule[1] ? $vat : 0)];
    }

    /** A room or a number for a paper, which is written in Bangla whatever the page speaks. */
    private static function bn(string $value): string
    {
        return strtr($value, array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']));
    }

    /** @throws HotelException form */
    private static function key(array $data): string
    {
        $key = $data['form_key'] ?? null;

        return is_string($key) && Str::isUuid($key) ? strtolower($key) : throw new HotelException('hotel_bills.form');
    }
}
