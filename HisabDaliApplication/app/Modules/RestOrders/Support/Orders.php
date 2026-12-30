<?php

namespace App\Modules\RestOrders\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyRoles;
use App\Modules\RestKitchen\Models\RestSlip;
use App\Modules\RestKitchen\Support\Slips;
use App\Modules\RestMenu\Support\Menu;
use App\Modules\RestOrders\Models\RestLineBill;
use App\Modules\RestOrders\Models\RestOrder;
use App\Modules\RestOrders\Models\RestOrderLine;
use App\Modules\RestTables\Models\RestTable;
use App\Modules\RestTables\Support\Tables;
use App\Modules\RestWaiters\Support\Waiters;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M82.02 The only writer of rest_orders, rest_order_lines, rest_line_bills.
 *
 *  - A line keeps the name and price of the menu at the moment it was
 *    ordered. The same dish with the same note and price is one line.
 *  - What did not go to the kitchen yet is changed freely. What did is
 *    called off (cancelLine), with a slip that says so.
 *  - Nothing is billed or called off beyond what stands on the line: the
 *    order row is locked first, and the table has a check for it.
 *  - An order is "billed" when all that stands on it is on bills, and open
 *    again when one of them is taken back. Two orders at one table are
 *    allowed: the floor shows both.
 *  - Locks: the numbers of the business, then orders by id, then customers,
 *    then slips. Who writes books in the same transaction (a bill, cooked
 *    food that is thrown away) locks the business after these and before it
 *    writes anything: every voucher needs the business before the stock, and
 *    two who hold a row of it already would wait for each other (beforeBooks).
 *
 * Added by hand (batch 46).
 */
final class Orders
{
    // -------------------------------------------------------------- reading

    /** @return Builder<RestOrder> */
    public static function query(Business $business): Builder
    {
        return RestOrder::query()->withoutGlobalScope('business')->where('rest_orders.business_id', $business->getKey());
    }

    /** Lines with something that is not on a bill yet; $line->open() says how many. @return Collection<int, RestOrderLine> */
    public static function owed(RestOrder $order): Collection
    {
        return $order->lines()->get()->filter(fn (RestOrderLine $l) => $l->open() > 0)->values();
    }

    // -------------------------------------------------------------- writing

    /**
     * A new order. The same form sent twice gives the first order back.
     *
     * @param  array<string, mixed>  $data  kind (table, parcel, delivery); table_id; waiter_id (without the key: the waiter who is this user); guests; party_id, or
     *                                      customer_name and customer_mobile; goes_to; note; form_key (uuid); rows: list of [item_id, qty, note]
     *
     * @throws OrderException
     */
    public static function open(Business $business, array $data, string $userId): RestOrder
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['rest.order:'.$business->getKey()]);
            $key = Str::isUuid($data['form_key'] ?? null) ? (string) $data['form_key'] : (string) Str::uuid();

            if (($before = self::query($business)->where('form_key', $key)->first()) !== null) {
                return $before->load('lines');
            }

            $kind = in_array($data['kind'] ?? null, RestOrder::KINDS, true) ? $data['kind'] : throw new OrderException('rest_orders.kind', [], 'kind');
            $rows = self::rows($business, (array) ($data['rows'] ?? []));
            $kind !== RestOrder::TABLE && $rows === [] && throw new OrderException('rest_orders.empty', [], 'rows');
            $day = OrderSettings::today();
            $row = (new RestOrder)->forceFill([
                'business_id' => $business->getKey(), 'day' => $day, 'kind' => $kind, 'form_key' => $key, 'opened_at' => now(), 'created_by' => $userId,
                'token' => 1 + (int) self::query($business)->where('day', $day)->max('token'), 'number' => 1 + (int) self::query($business)->max('number'),
                'table_id' => $kind === RestOrder::TABLE ? self::table($business, $data['table_id'] ?? null)->getKey() : null,
            ]);
            array_key_exists('waiter_id', $data) || $data['waiter_id'] = Waiters::mine($business, $userId)?->getKey();
            self::fill($business, $row, $data);
            $row->save();
            self::put($row, $rows);

            return $row->load('lines');
        });
    }

    /**
     * More food on an open order.
     *
     * @param  list<array<string, mixed>>  $rows  [item_id, qty, note]
     * @param  string|null  $formKey  a form sent twice adds once
     *
     * @throws OrderException closed, empty and what rows() refuses
     */
    public static function add(RestOrder $order, array $rows, ?string $formKey = null): RestOrder
    {
        return self::on($order, function (Business $business, RestOrder $row) use ($rows, $formKey) {
            if ($formKey !== null && Str::isUuid($formKey) && ! self::firstPress($row, $formKey)) {
                return;
            }

            self::mustBeOpen($row);
            $rows = self::rows($business, $rows);
            $rows === [] && throw new OrderException('rest_orders.empty', [], 'rows');
            self::put($row, $rows);
        });
    }

    /**
     * Another number or note. $qty is what stands after it: not less than what went to the kitchen or is on a bill; 0 takes a line away nothing happened to.
     * Another note for food that is in the kitchen makes a slip that says so.
     *
     * @throws OrderException closed, sent, qty
     */
    public static function change(RestOrder $order, RestOrderLine $line, int $qty, ?string $note): RestOrder
    {
        return self::on($order, function (Business $business, RestOrder $row) use ($line, $qty, $note) {
            self::mustBeOpen($row);
            $l = self::line($row, $line);
            $note = self::plain($note, 200, 'qty');
            ($qty < 0 || $qty > (int) OrderSettings::get('qty_max')) && throw new OrderException('rest_orders.qty', ['n' => Display::number(OrderSettings::get('qty_max'))], 'qty');
            $qty < $l->least() && throw new OrderException('rest_orders.sent', ['name' => $l->name, 'n' => Display::number($l->least())], 'qty');
            // A line of a sent dish with nothing left of it stays for the history.
            $was = $l->note;

            if ($qty === 0 && $l->qty_cancelled === 0) {
                $l->delete();
            } else {
                $l->forceFill(['qty' => $qty + $l->qty_cancelled, 'note' => $note])->save();
                $was !== $note && $l->atKitchen() > 0 && Slips::make($row, RestSlip::CHANGE, [['line' => $l, 'qty' => $l->atKitchen()]], null, null);
            }

            self::settle($row);
        });
    }

    /**
     * Food that went to the kitchen is not wanted any more: a slip tells the cook. What did not go yet comes off first, without a slip, unless it was cooked.
     * Food that was cooked already is thrown away: RestWaste counts it (M82.04). Who may do this is asked on the route (service.restaurant.order.cancel).
     *
     * @throws OrderException closed, reason, cancel_much
     */
    public static function cancelLine(RestOrder $order, RestOrderLine $line, int $qty, string $reason, bool $cooked, string $userId, ?string $formKey = null): RestOrder
    {
        return self::on($order, function (Business $business, RestOrder $row) use ($line, $qty, $reason, $cooked, $userId, $formKey) {
            $cooked && self::beforeBooks($business, 'slip');

            // Pressed twice: one plate less, not two.
            if ($formKey !== null && Str::isUuid($formKey) && ! self::firstPress($row, $formKey)) {
                return;
            }

            self::mustBeOpen($row);
            $l = self::line($row, $line);
            $reason = self::plain($reason, 200, 'reason') ?? throw new OrderException('rest_orders.reason', [], 'reason');
            $free = $cooked ? 0 : min($qty, $l->qty - $l->qty_sent, $l->open());
            ($qty < 1 || $qty - $free > min($l->atKitchen(), $l->open() - $free)) && throw new OrderException('rest_orders.cancel_much', ['name' => $l->name, 'n' => Display::number($cooked ? $l->mayCancel() : $l->open())], 'qty');
            $sent = $qty - $free;

            if ($sent === 0 && $free === $l->qty) {
                $l->delete();
            } else {
                $l->forceFill(['qty' => $l->qty - $free, 'qty_cancelled' => $l->qty_cancelled + $sent])->save();
            }

            if ($sent > 0) {
                Slips::make($row, RestSlip::CANCEL, [['line' => $l, 'qty' => $sent]], $reason, $userId);
                $cooked && self::waste($row, $l, $sent, $reason, $userId);
                self::log('line_cancelled', $row, ['name' => $l->name, 'n' => $sent], ['reason' => $reason, 'cooked' => $cooked, 'sum' => Money::toTaka($sent * $l->price_paisa)]);
            }

            self::settle($row);
        });
    }

    /** The whole order is called off, only while nothing of it is on a bill. $cooked: the food was made already and is thrown away. @throws OrderException closed, billed, reason */
    public static function cancel(RestOrder $order, string $reason, bool $cooked = false, ?string $userId = null): RestOrder
    {
        return self::on($order, function (Business $business, RestOrder $row) use ($reason, $cooked, $userId) {
            $cooked && self::beforeBooks($business, 'slip');
            self::mustBeOpen($row);
            $lines = $row->lines()->get();
            $lines->sum('qty_billed') > 0 && throw new OrderException('rest_orders.billed');
            $reason = self::plain($reason, 200, 'reason') ?? throw new OrderException('rest_orders.reason', [], 'reason');
            $sum = $lines->sum(fn (RestOrderLine $l) => $l->live() * $l->price_paisa);
            $off = [];

            foreach ($lines as $l) {
                $sent = $l->atKitchen();
                $sent > 0 && $off[] = ['line' => $l, 'qty' => $sent];
                $l->forceFill(['qty_cancelled' => $l->qty])->save();
                $cooked && $sent > 0 && self::waste($row, $l, $sent, $reason, (string) ($userId ?? $row->created_by));
            }

            $off === [] || Slips::make($row, RestSlip::CANCEL, $off, $reason, $userId);
            $row->forceFill(['state' => RestOrder::CANCELLED, 'cancel_reason' => $reason, 'closed_at' => now()])->save();
            self::log('cancelled', $row, [], ['reason' => $reason, 'cooked' => $cooked, 'sum' => Money::toTaka((int) $sum)]);
        });
    }

    /** To another table; one where people sit already keeps its own order beside this one. @throws OrderException closed, table */
    public static function move(RestOrder $order, RestTable $table): RestOrder
    {
        return self::on($order, function (Business $business, RestOrder $row) use ($table) {
            self::mustBeOpen($row);
            $row->atTable() || throw new OrderException('rest_orders.not_at_table');
            $to = self::table($business, (string) $table->getKey());

            if ($to->getKey() !== $row->table_id) {
                $from = $row->restTable?->name;
                $row->forceFill(['table_id' => $to->getKey()])->save();
                self::log('moved', $row, ['from' => (string) $from, 'to' => (string) $to->name]);
            }
        });
    }

    /** Two tables pay together: all food, slips and guests of $from go to $into and $from is closed. @throws OrderException closed, same, billed */
    public static function join(RestOrder $from, RestOrder $into): RestOrder
    {
        return DB::transaction(function () use ($from, $into) {
            ($from->is($into) || $from->business_id !== $into->business_id) && throw new OrderException('rest_orders.same', [], 'into');
            $rows = RestOrder::query()->withoutGlobalScope('business')->whereIn('id', [$from->getKey(), $into->getKey()])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            [$a, $b] = [$rows[$from->getKey()], $rows[$into->getKey()]];
            self::mustBeOpen($a);
            self::mustBeOpen($b);
            $lines = $a->lines()->get();
            $lines->sum('qty_billed') > 0 && throw new OrderException('rest_orders.billed', [], 'into');
            $at = (int) $b->lines()->max('position');

            foreach ($lines as $l) {
                $l->forceFill(['order_id' => $b->getKey(), 'position' => ++$at])->save();
            }

            Slips::follow($a, $b);
            $a->forceFill(['state' => RestOrder::CANCELLED, 'joined_into' => $b->getKey(), 'closed_at' => now()])->save();
            $b->forceFill(['guests' => ($a->guests ?? 0) + ($b->guests ?? 0) ?: null, 'party_id' => $b->party_id ?? $a->party_id])->save();
            self::log('joined', $a, ['into' => (int) $b->number]);

            return $b->load('lines');
        });
    }

    /** Waiter, guests, customer, words. @param array<string, mixed> $data as open() @throws OrderException closed, waiter, customer */
    public static function details(RestOrder $order, array $data): RestOrder
    {
        return self::on($order, function (Business $business, RestOrder $row) use ($data) {
            self::mustBeOpen($row);
            self::fill($business, $row, $data + $row->only(['waiter_id', 'guests', 'party_id', 'goes_to', 'note']));
            $row->save();
        });
    }

    /** What is new since the last slip goes to the kitchen on one slip; null when there is nothing. Also after the bill: a parcel is often paid first. @throws OrderException closed */
    public static function send(RestOrder $order, ?string $userId = null): ?RestSlip
    {
        return DB::transaction(function () use ($order, $userId) {
            $row = self::locked($order);
            $row->state === RestOrder::CANCELLED && throw new OrderException('rest_orders.closed');
            $new = $row->lines()->get()->filter(fn (RestOrderLine $l) => $l->unsent() > 0);

            if ($new->isEmpty()) {
                return null;
            }

            $slip = Slips::make($row, RestSlip::NEW, $new->map(fn (RestOrderLine $l) => ['line' => $l, 'qty' => $l->unsent()])->values()->all(), null, $userId);
            $new->each(fn (RestOrderLine $l) => $l->forceFill(['qty_sent' => $l->qty])->save());

            return $slip;
        });
    }

    // ---------------------------------------------------------------- bills

    /** These went on a bill. The same bill is counted once. @param array<string, int> $rows line id => qty @throws OrderException closed, bill_much */
    public static function billed(RestOrder $order, array $rows, string $voucherId): RestOrder
    {
        return self::on($order, function (Business $business, RestOrder $row) use ($rows, $voucherId) {
            if (RestLineBill::query()->withoutGlobalScope('business')->where('voucher_id', $voucherId)->exists()) {
                return;
            }

            self::mustBeOpen($row);
            $lines = $row->lines()->get()->keyBy('id');

            foreach (array_filter(array_map('intval', $rows)) as $id => $qty) {
                $l = $lines[$id] ?? throw new OrderException('rest_orders.line', [], 'rows');
                ($qty < 0 || $qty > $l->open()) && throw new OrderException('rest_orders.bill_much', ['name' => $l->name, 'n' => Display::number($l->open())], 'rows');
                $l->forceFill(['qty_billed' => $l->qty_billed + $qty])->save();
                (new RestLineBill)->forceFill(['business_id' => $row->business_id, 'order_id' => $row->getKey(), 'line_id' => $id, 'voucher_id' => $voucherId, 'qty' => $qty])->save();
            }

            self::settle($row);
        });
    }

    /** That bill was taken back: its food is owed again and the order is open. Twice does it once. Null when the bill had no order. */
    public static function unbilled(string $voucherId): ?RestOrder
    {
        $id = RestLineBill::query()->withoutGlobalScope('business')->where('voucher_id', $voucherId)->value('order_id');
        $order = $id === null ? null : RestOrder::query()->withoutGlobalScope('business')->find($id);

        return $order === null ? null : self::on($order, function (Business $business, RestOrder $row) use ($voucherId) {
            $lines = $row->lines()->get()->keyBy('id');

            foreach (RestLineBill::query()->withoutGlobalScope('business')->where('voucher_id', $voucherId)->get() as $bill) {
                $l = $lines[$bill->line_id];
                $l->forceFill(['qty_billed' => $l->qty_billed - $bill->qty])->save();
                $bill->delete();
            }

            self::settle($row);
        });
    }

    /** The owner deletes the account: names and words of the closed books go. Who was a waiter somewhere else is not tied to that name any more. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        $orders = DB::table('rest_orders')->whereIn('business_id', clone $closed)->select('id');
        DB::table('rest_waiters')->whereIn('business_id', clone $closed)->update(['name' => '-', 'user_id' => null]);
        DB::table('rest_waiters')->where('user_id', $userId)->update(['user_id' => null]);
        DB::table('rest_order_lines')->whereIn('order_id', clone $orders)->update(['note' => null]);
        DB::table('rest_slip_lines')->whereIn('slip_id', DB::table('rest_slips')->whereIn('order_id', clone $orders)->select('id'))->update(['note' => null]);
        DB::table('rest_slips')->whereIn('order_id', clone $orders)->update(['reason' => null]);
        DB::table('rest_orders')->whereIn('business_id', clone $closed)->update(['goes_to' => null, 'note' => null, 'cancel_reason' => null]);
    }

    /** The locks of a transaction that writes books, after the order row if there is one. @param 'order'|'customer'|'slip' ...$first what else it will need, in this order */
    public static function beforeBooks(Business $business, string ...$first): void
    {
        foreach ($first as $what) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['rest.'.$what.':'.$business->getKey()]);
        }

        Business::query()->whereKey($business->getKey())->lockForUpdate()->first(['id']);
    }

    // --------------------------------------------------------------- inside

    /** @param Closure(Business, RestOrder): void $do with the order locked */
    private static function on(RestOrder $order, Closure $do): RestOrder
    {
        return DB::transaction(function () use ($order, $do) {
            $row = self::locked($order);
            $do(Business::query()->findOrFail($row->business_id), $row);

            return $order->setRawAttributes($row->getAttributes(), true)->unsetRelations()->load('lines');
        });
    }

    private static function locked(RestOrder $order): RestOrder
    {
        return RestOrder::query()->withoutGlobalScope('business')->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
    }

    private static function mustBeOpen(RestOrder $row): void
    {
        $row->isOpen() || throw new OrderException('rest_orders.closed');
    }

    private static function line(RestOrder $row, RestOrderLine $line): RestOrderLine
    {
        return $row->lines()->whereKey($line->getKey())->first() ?? throw new OrderException('rest_orders.line');
    }

    private static function firstPress(RestOrder $row, string $key): bool
    {
        return DB::table('rest_order_presses')->insertOrIgnore(['id' => (string) Str::uuid(), 'business_id' => $row->business_id, 'order_id' => $row->getKey(), 'form_key' => $key, 'created_at' => now(), 'updated_at' => now()]) === 1;
    }

    /** Billed when all that stands is on bills, open again when not. */
    private static function settle(RestOrder $row): void
    {
        $lines = $row->lines()->get();
        $done = $lines->sum('qty_billed') > 0 && $lines->every(fn (RestOrderLine $l) => $l->open() === 0);

        if ($row->state !== RestOrder::CANCELLED && $done !== ($row->state === RestOrder::BILLED)) {
            $row->forceFill(['state' => $done ? RestOrder::BILLED : RestOrder::OPEN, 'closed_at' => $done ? now() : null])->save();
            $done && $row->atTable() && Slips::brought($row);
        }
    }

    /**
     * What was asked for, against the menu of now.
     *
     * @param  array<int|string, mixed>  $given
     * @return list<array{item_id: string, name: string, price_paisa: int, to_kitchen: bool, qty: int, note: ?string}>
     *
     * @throws OrderException dish, out, no_price, qty
     */
    private static function rows(Business $business, array $given): array
    {
        $given = array_values(array_filter($given, fn ($r) => is_array($r) && (int) ($r['qty'] ?? 0) !== 0));

        if ($given === []) {
            return [];
        }

        $sizes = Menu::sizes($business)->keyBy(fn ($s) => (string) $s->item_id);
        $most = (int) OrderSettings::get('qty_max');
        $out = [];

        foreach ($given as $r) {
            $size = $sizes[(string) ($r['item_id'] ?? '')] ?? throw new OrderException('rest_orders.dish', [], 'rows');
            Menu::isOut($size->dish) && throw new OrderException('rest_orders.out', ['name' => $size->item->name], 'rows');
            $size->item->sell_price === null && throw new OrderException('rest_orders.no_price', ['name' => $size->item->name], 'rows');
            $qty = (int) $r['qty'];
            ($qty < 1 || $qty > $most) && throw new OrderException('rest_orders.qty', ['n' => Display::number($most)], 'rows');
            $out[] = ['item_id' => (string) $size->item_id, 'name' => (string) $size->item->name, 'price_paisa' => Menu::price($size), 'to_kitchen' => (bool) ($size->dish->section?->kitchen ?? true), 'qty' => $qty, 'note' => self::plain($r['note'] ?? null, 200, 'rows')];
        }

        return $out;
    }

    /** @param list<array<string, mixed>> $rows of rows() */
    private static function put(RestOrder $row, array $rows): void
    {
        $lines = $row->lines()->get();
        $at = (int) $lines->max('position');
        $most = (int) OrderSettings::get('lines_max');

        foreach ($rows as $r) {
            $same = $lines->first(fn (RestOrderLine $l) => $l->item_id === $r['item_id'] && $l->note === $r['note'] && $l->price_paisa === $r['price_paisa'] && $l->live() > 0);

            if ($same !== null) {
                $same->live() + $r['qty'] > (int) OrderSettings::get('qty_max') && throw new OrderException('rest_orders.qty', ['n' => Display::number(OrderSettings::get('qty_max'))], 'rows');
                $same->forceFill(['qty' => $same->qty + $r['qty']])->save();

                continue;
            }

            $lines->count() >= $most && throw new OrderException('rest_orders.lines_max', ['n' => Display::number($most)], 'rows');
            $line = (new RestOrderLine)->forceFill($r + ['business_id' => $row->business_id, 'order_id' => $row->getKey(), 'position' => ++$at]);
            $line->save();
            $lines->push($line);
        }
    }

    /** @param array<string, mixed> $data */
    private static function fill(Business $business, RestOrder $row, array $data): void
    {
        $waiter = null;

        if (filled($data['waiter_id'] ?? null)) {
            $waiter = Str::isUuid($data['waiter_id']) ? Waiters::query($business)->find($data['waiter_id']) : null;
            // One who was switched off since stays on an order that has him.
            ($waiter === null || (! $waiter->is_active && $waiter->getKey() !== $row->waiter_id)) && throw new OrderException('rest_orders.waiter', [], 'waiter_id');
        }

        $party = self::customer($business, $data);
        $party === null && $row->kind === RestOrder::DELIVERY && OrderSettings::of($business)['delivery_customer'] && throw new OrderException('rest_orders.need_customer', [], 'party_id');
        $guests = filled($data['guests'] ?? null) ? (int) $data['guests'] : null;
        $guests !== null && ($guests < 1 || $guests > (int) OrderSettings::get('guests_max')) && throw new OrderException('rest_orders.guests', ['n' => Display::number(OrderSettings::get('guests_max'))], 'guests');
        $row->forceFill([
            'waiter_id' => $waiter?->getKey(), 'party_id' => $party?->getKey(), 'guests' => $row->kind === RestOrder::TABLE ? $guests : null,
            'goes_to' => $row->kind === RestOrder::DELIVERY ? self::plain($data['goes_to'] ?? null, 120, 'goes_to') : null, 'note' => self::plain($data['note'] ?? null, 300, 'note'),
        ]);
    }

    /** The customer of an order or of a bill (RestBills): one of the list, or a new one with a name. @throws OrderException customer, customer_name, customer_there */
    public static function customer(Business $business, array $data): ?Party
    {
        $parties = fn () => Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE);
        $name = self::words($data['customer_name'] ?? null, 100);
        $mobile = filled($data['customer_mobile'] ?? null) ? (string) $data['customer_mobile'] : null;

        if ($name === null && $mobile === null) {
            if (blank($data['party_id'] ?? null)) {
                return null;
            }

            $party = (Str::isUuid($data['party_id']) ? $parties()->find($data['party_id']) : null) ?? throw new OrderException('rest_orders.customer', [], 'party_id');
        } else {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['rest.customer:'.$business->getKey()]);
            $party = $mobile === null ? null : $parties()->where('mobile', $mobile)->first();
            $party !== null && $name !== null && mb_strtolower($name) !== mb_strtolower(Str::squish((string) $party->name)) && throw new OrderException('rest_orders.customer_there', ['name' => $party->name], 'party_id');

            if ($party === null) {
                $party = new Party(['name' => $name ?? throw new OrderException('rest_orders.customer_name', [], 'customer_name'), 'mobile' => $mobile]);
                $party->forceFill(['business_id' => $business->getKey()])->save();
                Audit::record('core.party.party.created', $party, summary: __('rest_orders.audit.party', ['name' => $party->name], 'bn'), meta: ['roles' => ['customer']], business: $business);
            }
        }

        PartyRoles::open($party, 'customer');

        return $party;
    }

    /** @throws OrderException table */
    private static function table(Business $business, mixed $id): RestTable
    {
        return (Str::isUuid($id) ? Tables::query($business)->active()->find($id) : null) ?? throw new OrderException('rest_orders.table', [], 'table_id');
    }

    /** What was cooked for nothing is counted by RestWaste, where that module is. */
    private static function waste(RestOrder $row, RestOrderLine $line, int $qty, string $reason, string $userId): void
    {
        $class = 'App\\Modules\\RestWaste\\Support\\Waste';
        class_exists($class) && method_exists($class, 'fromOrder') && $class::fromOrder($row, $line, $qty, $reason, $userId);
    }

    /** Free words without a mobile number: that stands with the customer only. */
    private static function plain(mixed $words, int $most, string $field): ?string
    {
        $words = self::words($words, $most);
        $words !== null && preg_match('/01[3-9]\d{8}/', (string) preg_replace('/[\s\-]+/', '', (string) BanglaInput::digits($words))) === 1 && throw new OrderException('rest_orders.no_mobile', [], $field);

        return $words;
    }

    private static function words(mixed $words, int $most): ?string
    {
        $words = mb_substr(Str::squish(is_scalar($words) ? (string) $words : ''), 0, $most);

        return $words === '' ? null : $words;
    }

    /** @param array<string, string|int> $values @param array<string, mixed> $meta */
    private static function log(string $what, RestOrder $row, array $values = [], array $meta = []): void
    {
        Audit::record('service.restaurant.order.'.$what, $row, summary: __('rest_orders.audit.'.$what, ['order' => (string) $row->number] + $values, 'bn'), meta: $meta, business: $row->business_id);
    }
}
