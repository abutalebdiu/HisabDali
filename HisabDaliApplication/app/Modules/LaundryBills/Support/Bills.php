<?php

namespace App\Modules\LaundryBills\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\LaundryBills\Models\LaundryBill;
use App\Modules\LaundryBills\Models\LaundryBillLine;
use App\Modules\LaundryClaims\Support\LetOffs;
use App\Modules\LaundryOrders\Models\LaundryLine;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryPrices\Models\LaundryWork;
use App\Modules\LaundryPrices\Support\LaundryItems;
use App\Modules\Ledger\Support\Money;
use App\Modules\Pos\Models\Outlet;
use App\Modules\Pos\Support\PosOutlets;
use App\Modules\Pos\Support\PosSale;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\SalonPackages\Support\Buyers;
use App\Modules\Stock\Support\Num;
use App\Modules\Vat\Support\VatBook;
use App\Modules\Vat\Support\VatLines;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M43.05 The bill of an order: the only writer of laundry_bills and their
 * lines. One bill stands for one order.
 *
 *  - The money is a POS sale (PosSale: outlet, shift, discount limit, credit
 *    limit, VAT, change), one line of it for every line of the order, then
 *    the express charge and the fetching. A price below the list is a
 *    discount; it counts against whoever agreed to it (order.discount_by),
 *    a discount typed at the bill against who types it.
 *  - Money before the bill is an ordinary collection (Dr money / Cr 1100 of
 *    the customer) with laundry_order_id in its meta, kept off older sales;
 *    the bill takes it through the collection's meta.allocations, the way
 *    QuotationInvoicer does. What is left over (a cancelled order, a smaller
 *    bill) stays the customer's and goes on the next bill (laundry_credit).
 *  - It stands or falls with its sale, from whatever page that is reversed
 *    (LaundryKeeper): the order then waits for a bill again and the money
 *    paid before stands ready for it.
 *
 * $payments: list of [account_id, amount in taka]; $data: form_key, outlet_id,
 * bill_discount_type, bill_discount_value, auto_pay (the one money line has no
 * amount: all that is due), notes, override_reason, party_id or new_name and
 * new_mobile (for an order without an account). Added by hand (batch 27).
 */
final class Bills
{
    /**
     * @param  list<array{account_id: ?string, amount?: ?string}>  $payments
     * @param  array<string, mixed>  $data
     *
     * @throws BillException|\App\Modules\SalonPackages\Support\PlanException|\App\Modules\Pos\Support\PosException|\App\Modules\Sales\Support\SalesException|\Throwable
     */
    public static function create(LaundryOrder $order, array $payments, string $userId, array $data = []): LaundryBill
    {
        return DB::transaction(function () use ($order, $payments, $userId, $data) {
            $row = self::lock($order);
            $key = self::key($data);
            $have = self::standing($row);

            if ($have !== null) {
                // The same form again, or somebody else was quicker: that person's money must not be lost without a word.
                if ($have->form_key !== $key && self::typed($payments, $data) !== []) {
                    throw new BillException('billed', ['number' => $have->number()]);
                }

                return $have;
            }

            $business = Business::query()->findOrFail($row->business_id);

            if ($row->state === LaundryOrder::CANCELLED) {
                throw new BillException('cancelled');
            }
            if (self::query($business)->where('form_key', $key)->exists()) {
                throw new BillException('old_form');
            }

            self::giveParty($business, $row, $data);
            [$rows, $discount] = self::rows($business, $row, $data);

            if ($rows === []) {
                throw new BillException('nothing');
            }

            $outlet = self::outlet($business, $data['outlet_id'] ?? null, $userId);
            $sale = [
                'party_id' => $row->party_id, 'notes' => filled($data['notes'] ?? null) ? $data['notes'] : __('laundry_bills.notes.sale', ['n' => $row->serial], 'bn'), 'override_reason' => $data['override_reason'] ?? null, 'client_uuid' => $key,
                'bill_discount_type' => 'amount', 'bill_discount_value' => $discount['paisa'] > 0 ? Money::toTaka($discount['paisa']) : null, 'discount_by' => $discount['by'],
                'items' => array_map(fn (array $r) => ['item_id' => $r['item_id'], 'unit_id' => $r['unit_id'], 'qty' => $r['qty'], 'rate' => Money::toTaka($r['rate']), 'discount_type' => 'amount', 'discount_value' => $r['off'] > 0 ? Money::toTaka($r['off']) : null, 'line_name' => $r['name']], $rows),
            ];
            $total = PosSale::total($business, PosSale::input($outlet, $sale));
            // What was paid before, for this order or left over from others, pays first: "all of it" and the change are of the rest.
            $before = self::advances([(string) $row->getKey()])->get();
            $others = $row->party_id === null ? collect() : self::credits((string) $row->business_id, (string) $row->party_id)->whereNotIn('id', $before->modelKeys())->get();
            $rest = max(0, $total - self::free($before) - self::free($others));
            [$paid, $tendered, $change] = self::money($payments, $data, $rest, (string) $outlet->payment_account_id);

            $voucher = PosSale::create($business, $outlet, $sale + ['payments' => $paid, 'auto_pay' => false], $userId)['voucher'];
            $advance = self::applyCredits($row, $voucher);
            $bill = self::write($business, $row, $voucher, $rows, ['form_key' => $key, 'advance_paisa' => $advance, 'tendered_paisa' => $tendered, 'change_paisa' => $change], $userId);
            $row->forceFill(['bill_id' => $bill->getKey()])->save();
            $order->setRawAttributes($row->getAttributes(), true);

            return $bill;
        });
    }

    /**
     * Money at the counter: makes the bill if there is none, else a
     * collection against it (meta laundry_change_paisa = the change). Null
     * when there is nothing to pay and nothing to bill.
     *
     * @param  list<array{account_id: ?string, amount?: ?string}>  $payments
     * @param  array<string, mixed>  $data
     *
     * @throws BillException|\Throwable
     */
    public static function take(LaundryOrder $order, array $payments, string $userId, array $data = []): LaundryBill|Voucher|null
    {
        return DB::transaction(function () use ($order, $payments, $userId, $data) {
            $row = self::lock($order);
            $have = self::standing($row);

            if ($have === null) {
                $made = self::figures($row)['total'] > 0 ? self::create($row, $payments, $userId, $data) : null;
                $order->setRawAttributes($row->getAttributes(), true);

                return $made;
            }

            $key = self::key($data);

            if ($have->form_key === $key) {
                return $have;
            }
            if (($again = self::again((string) $row->business_id, $row->party_id, $key)) !== null) {
                return $again;
            }

            $typed = self::typed($payments, $data);

            if ($typed === []) {
                return null;
            }

            $due = self::figures($row)['due'];

            // "All that is due", and nothing is.
            if ($due <= 0 && blank($typed[0]['amount'] ?? null)) {
                return null;
            }
            if ($due <= 0 || $row->party_id === null) {
                throw new BillException('paid_already', ['number' => $have->number()]);
            }

            $business = Business::query()->findOrFail($row->business_id);
            [$paid, , $change] = self::money($payments, $data, $due, (string) SalesBook::cashAccountId($business));

            return self::collect($business, $row, $paid, $userId, $data, ['laundry_form_key' => $key, 'laundry_change_paisa' => $change], [(string) $have->voucher_id => null]);
        });
    }

    /** @throws BillException reversed|\App\Modules\Sales\Support\SalesException|\Throwable */
    public static function reverse(LaundryBill $bill, string $reason, string $userId): LaundryBill
    {
        return DB::transaction(function () use ($bill, $reason, $userId) {
            self::lock($bill->order);
            $row = LaundryBill::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($bill->getKey());

            if (! $row->stands()) {
                throw new BillException('reversed', ['number' => $row->number()], 'reason');
            }

            SalesService::reverseSale($row->voucher, $reason, $userId);

            return $row->refresh();
        });
    }

    /** The sale is reversed (LaundryKeeper, inside its transaction): the order waits for a bill again, and what was paid otherwise than in the sale itself stands ready for the next one. */
    public static function undone(LaundryBill $bill): void
    {
        $bill->forceFill(['state' => LaundryBill::REVERSED, 'reversed_at' => now()])->save();
        LaundryOrder::query()->withoutGlobalScope('business')->whereKey($bill->order_id)->where('bill_id', $bill->getKey())->update(['bill_id' => null]);
        $bill->party_id === null || self::setFree((string) $bill->business_id, (string) $bill->party_id, (string) $bill->voucher_id, (string) $bill->order_id);
    }

    /**
     * Money before the bill: a collection of the customer, who has or gets an account.
     *
     * @param  list<array{account_id: ?string, amount?: ?string}>  $payments
     * @param  array<string, mixed>  $data
     *
     * @throws BillException|\Throwable
     */
    public static function advance(LaundryOrder $order, array $payments, string $userId, array $data = []): Voucher
    {
        return DB::transaction(function () use ($order, $payments, $userId, $data) {
            $row = self::lock($order);
            $key = self::key($data);

            if (($again = self::again((string) $row->business_id, $row->party_id, $key)) !== null) {
                return $again;
            }
            if ($row->state === LaundryOrder::CANCELLED) {
                throw new BillException('cancelled');
            }
            if (($have = self::standing($row)) !== null) {
                throw new BillException('billed', ['number' => $have->number()]);
            }

            $business = Business::query()->findOrFail($row->business_id);
            self::giveParty($business, $row, $data);

            if ($row->party_id === null) {
                throw new BillException('advance_party', [], 'new_mobile');
            }

            $due = self::figures($row)['due'];
            $typed = self::typed($payments, $data);

            if ($due <= 0) {
                throw new BillException('advance_enough');
            }
            if ($typed === []) {
                throw new BillException('advance_amount');
            }

            [$paid, , $change] = self::money($payments, $data, $due, (string) SalesBook::cashAccountId($business));
            $voucher = self::collect($business, $row, $paid, $userId, $data, ['laundry_form_key' => $key, 'laundry_advance' => true, 'laundry_change_paisa' => $change], false);
            $order->setRawAttributes($row->getAttributes(), true);

            return $voucher;
        });
    }

    /** Called by Orders::cancel inside its transaction: an advance stays the customer's (the page of the bills offers to hand it back, giveBack()). @throws BillException cancel_billed */
    public static function cancelled(LaundryOrder $order, ?string $userId = null): void
    {
        if (($bill = self::standing($order)) !== null) {
            throw new BillException('cancel_billed', ['number' => $bill->number()], 'reason');
        }

        foreach (self::advances([(string) $order->getKey()])->lockForUpdate()->get() as $paid) {
            $paid->forceFill(['meta' => ['laundry_credit' => true] + (array) $paid->meta])->save();
        }
    }

    /**
     * What is left of the money of an order that was cancelled, or that paid
     * more than its bill came to, handed back today (voucher LX: Dr 1100 of
     * the customer / Cr money). Returns the paisa. What another bill has used
     * already is not touched. A reversal of the collection would change the
     * cash of the day it came in, so it is not done that way.
     *
     * @throws BillException waits, no_advance|\Throwable
     */
    public static function giveBack(LaundryOrder $order, string $reason, string $userId, ?string $accountId = null): int
    {
        return DB::transaction(function () use ($order, $reason, $userId, $accountId) {
            $row = self::lock($order);

            if ($row->state !== LaundryOrder::CANCELLED && $row->bill_id === null) {
                throw new BillException('waits', [], 'reason');
            }

            $left = self::advances([(string) $row->getKey()])->lockForUpdate()->get()->filter(fn (Voucher $v) => self::worth($v) > self::used($v));
            $sum = self::free($left);

            if ($sum <= 0) {
                throw new BillException('no_advance', [], 'reason');
            }

            $business = Business::query()->findOrFail($row->business_id);
            $lines = SaleBuilder::moneyLines($business, [['account_id' => $accountId ?: SalesBook::cashAccountId($business), 'amount' => Money::toTaka($sum)]], 'account_id');
            $refund = Vouchers::create($business, 'laundry_refund', ['voucher_date' => self::today(), 'party_id' => $row->party_id, 'notes' => __('laundry_bills.notes.back', ['n' => $row->serial], 'bn').': '.$reason,
                'meta' => ['laundry_order_id' => (string) $row->getKey(), 'laundry_order_number' => (string) $row->serial]], $lines, $userId);

            foreach ($left as $paid) {
                $meta = (array) $paid->meta;
                $meta['allocations'] = [...array_values((array) ($meta['allocations'] ?? [])), ['voucher_id' => (string) $refund->getKey(), 'number' => (string) $refund->number, 'amount_paisa' => self::worth($paid) - self::used($paid), 'given_back' => true]];
                $paid->forceFill(['meta' => $meta])->save();
            }

            return $sum;
        });
    }

    /** The voucher of money given back is reversed (LaundryKeeper): it stands for the customer again. */
    public static function refundUndone(Voucher $refund): void
    {
        self::setFree((string) $refund->business_id, (string) $refund->party_id, (string) $refund->getKey(), null);
    }

    // ------------------------------------------------------------- reading

    /** @return array{total: int, vat: int, advance: int, paid: int, due: int, billed: bool, letoff: int, bill_id: ?string} paisa; total with VAT; paid = the advance and what came with and after the bill; billed also when there is nothing to bill (the whole charge was let off) */
    public static function figures(LaundryOrder $order): array
    {
        return self::figuresOf(Business::query()->findOrFail($order->business_id), [$order])[(string) $order->getKey()];
    }

    /**
     * The same for a list of orders with a fixed number of queries.
     *
     * @param  iterable<LaundryOrder>  $orders
     * @return array<string, array{total: int, vat: int, advance: int, paid: int, due: int, billed: bool, letoff: int, bill_id: ?string}> by order id
     */
    public static function figuresOf(Business $business, iterable $orders): array
    {
        $orders = collect($orders instanceof \Traversable ? iterator_to_array($orders, false) : $orders)->keyBy(fn (LaundryOrder $o) => (string) $o->getKey());

        if ($orders->isEmpty()) {
            return [];
        }

        $ids = $orders->keys()->all();
        $bills = self::query($business)->standing()->whereIn('order_id', $ids)->with('voucher')->get()->keyBy('order_id');
        $money = self::moneyOf($business, $bills->pluck('voucher_id')->all(), $bills->pluck('party_id')->filter()->unique()->all());
        $before = self::advances($ids)->get()->groupBy(fn (Voucher $v) => (string) $v->metaValue('laundry_order_id'));
        $open = $orders->filter(fn (LaundryOrder $o, string $id) => ! $bills->has($id) && $o->state !== LaundryOrder::CANCELLED);
        $sums = self::sumsOf($business, $open->all());
        $out = [];

        foreach ($orders as $id => $order) {
            $id = (string) $id;

            if (($bill = $bills->get($id)) !== null) {
                $m = $money[(string) $bill->voucher_id] ?? ['back' => 0, 'refund' => 0, 'vat_back' => 0, 'set' => 0, 'advance' => 0];
                $total = (int) $bill->voucher->total_paisa - $m['back'];
                $paid = (int) $bill->voucher->paid_paisa - $m['refund'] + $m['set'];
                $out[$id] = ['total' => $total, 'vat' => $bill->vat_paisa, 'advance' => $m['advance'], 'paid' => $paid, 'due' => max(0, $total - $paid), 'billed' => true, 'letoff' => 0, 'bill_id' => (string) $bill->getKey()];

                continue;
            }

            $advance = self::free($before->get($id) ?? collect());
            $s = $sums[$id] ?? ['total' => 0, 'vat' => 0, 'letoff' => 0];
            $out[$id] = ['total' => $s['total'], 'vat' => $s['vat'], 'advance' => $advance, 'paid' => $advance, 'due' => max(0, $s['total'] - $advance), 'billed' => $s['total'] === 0 && $order->state !== LaundryOrder::CANCELLED, 'letoff' => $s['letoff'], 'bill_id' => null];
        }

        return $out;
    }

    /** What a customer has left of cancelled orders and smaller bills; it goes on the next bill by itself. */
    public static function credit(Business $business, ?string $partyId): int
    {
        return $partyId === null ? 0 : self::free(self::credits((string) $business->getKey(), $partyId)->get());
    }

    /** The bill of an order that stands. */
    public static function standing(LaundryOrder $order): ?LaundryBill
    {
        return LaundryBill::query()->withoutGlobalScope('business')->standing()->where('order_id', $order->getKey())->with('voucher')->first();
    }

    /** Orders that are ready or given out and wait for a bill. */
    public static function waiting(Business $business): Builder
    {
        return LaundryOrder::query()->withoutGlobalScope('business')->where('laundry_orders.business_id', $business->getKey())->whereIn('state', [LaundryOrder::READY, LaundryOrder::DELIVERED])->whereNull('bill_id')->where('total_paisa', '>', 0);
    }

    /** Collections taken before the bill (or on it) for these orders, posted. @param list<string> $orderIds */
    public static function advances(array $orderIds): Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'collection')->where('status', Voucher::POSTED)
            ->whereRaw("meta->>'laundry_order_id' IS NOT NULL")->whereRaw("meta->>'laundry_order_id' = ANY(?)", ['{'.implode(',', $orderIds).'}'])->orderBy('created_at')->orderBy('id');
    }

    /** What of these vouchers is set against no sale yet. @param iterable<Voucher> $vouchers */
    public static function free(iterable $vouchers): int
    {
        return (int) collect($vouchers)->sum(fn (Voucher $v) => max(0, self::worth($v) - self::used($v)));
    }

    public static function query(Business $business): Builder
    {
        return LaundryBill::query()->withoutGlobalScope('business')->where('laundry_bills.business_id', $business->getKey());
    }

    public static function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }

    // -------------------------------------------------------------- inside

    /** What can be set against sales: a collection whole, of a payment for clothes only what went on the account. */
    private static function worth(Voucher $voucher): int
    {
        return $voucher->voucher_type === 'laundry_claim' ? (int) $voucher->metaValue('credit_paisa', 0) : (int) $voucher->total_paisa;
    }

    private static function used(Voucher $voucher): int
    {
        return (int) array_sum(array_map(fn ($a) => (int) ($a['amount_paisa'] ?? 0), (array) $voucher->metaValue('allocations', [])));
    }

    private static function vouchers(string $businessId): Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('voucher_type', ['collection', 'laundry_claim'])->where('status', Voucher::POSTED);
    }

    private static function credits(string $businessId, string $partyId): Builder
    {
        return self::vouchers($businessId)->where('party_id', $partyId)->where(fn ($q) => $q->whereRaw("meta->>'laundry_credit' = 'true'")->orWhere('voucher_type', 'laundry_claim'))->orderBy('created_at')->orderBy('id');
    }

    /** Money that was set against a voucher which no longer stands is free again: for the order it was paid for, else for the next bill of the customer. */
    private static function setFree(string $businessId, string $partyId, string $voucherId, ?string $orderId): void
    {
        foreach (self::vouchers($businessId)->where('party_id', $partyId)->whereRaw("meta->'allocations' @> ?::jsonb", [json_encode([['voucher_id' => $voucherId]])])->orderBy('id')->lockForUpdate()->get() as $paid) {
            $meta = (array) $paid->meta;
            $meta['allocations'] = array_values(array_filter((array) $meta['allocations'], fn ($a) => (string) ($a['voucher_id'] ?? '') !== $voucherId));
            $paid->forceFill(['meta' => ['laundry_credit' => $orderId === null || (string) ($meta['laundry_order_id'] ?? '') !== $orderId] + $meta])->save();
        }
    }

    /** The money of this order first, then what the customer has left from before. Returns what of this order's went on it. */
    private static function applyCredits(LaundryOrder $order, Voucher $sale): int
    {
        if ($order->party_id === null) {
            return 0;
        }

        $id = (string) $order->getKey();
        $own = self::advances([$id])->lockForUpdate()->get();
        $others = self::credits((string) $order->business_id, (string) $order->party_id)->lockForUpdate()->get()->reject(fn (Voucher $v) => $own->contains($v));
        $open = (int) $sale->due_paisa;
        $advance = 0;

        foreach ($own->concat($others) as $paid) {
            $meta = (array) $paid->meta;
            $take = min($open, self::worth($paid) - self::used($paid));
            $mine = (string) ($meta['laundry_order_id'] ?? '') === $id;

            if ($take > 0) {
                $meta['allocations'] = [...array_values((array) ($meta['allocations'] ?? [])), ['voucher_id' => (string) $sale->getKey(), 'number' => (string) $sale->number, 'amount_paisa' => $take, 'from_order_advance' => true]];
                $open -= $take;
                $advance += $take;
            }
            // What this bill did not need waits for the next one.
            if ($mine) {
                $meta['laundry_credit'] = true;
            }

            $take > 0 || $mine ? $paid->forceFill(['meta' => $meta])->save() : null;
        }

        return $advance;
    }

    /** @param list<string> $saleIds @param list<string> $partyIds @return array<string, array{back: int, refund: int, vat_back: int, set: int, advance: int}> by sale id */
    private static function moneyOf(Business $business, array $saleIds, array $partyIds): array
    {
        $out = array_fill_keys(array_map('strval', $saleIds), ['back' => 0, 'refund' => 0, 'vat_back' => 0, 'set' => 0, 'advance' => 0]);

        if ($out === []) {
            return [];
        }

        foreach (Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'sale_return')->where('status', Voucher::POSTED)->whereIn('ref_voucher_id', $saleIds)->get(['id', 'ref_voucher_id', 'total_paisa', 'paid_paisa']) as $back) {
            $out[(string) $back->ref_voucher_id]['back'] += (int) $back->total_paisa;
            $out[(string) $back->ref_voucher_id]['refund'] += (int) $back->paid_paisa;
        }
        foreach ($partyIds === [] ? [] : Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('party_id', $partyIds)->whereIn('voucher_type', ['collection', 'service_let_off', 'salon_package_use', 'laundry_claim'])->where('status', Voucher::POSTED)->get(['id', 'meta']) as $paid) {
            foreach ((array) $paid->metaValue('allocations', []) as $a) {
                if (isset($out[$sale = (string) ($a['voucher_id'] ?? '')])) {
                    $out[$sale]['set'] += (int) ($a['amount_paisa'] ?? 0);
                    $out[$sale]['advance'] += empty($a['from_order_advance']) ? 0 : (int) $a['amount_paisa'];
                }
            }
        }

        return $out;
    }

    /**
     * What the bills of these orders will come to, worked out as SaleBuilder does it (the test compares the two).
     *
     * @param  array<string, LaundryOrder>  $orders
     * @return array<string, array{total: int, vat: int, letoff: int}>
     */
    private static function sumsOf(Business $business, array $orders): array
    {
        if ($orders === []) {
            return [];
        }

        $lines = LaundryLine::query()->withoutGlobalScope('business')->whereIn('order_id', array_keys($orders))->orderBy('position')->with('work:id,item_id')->get()->groupBy('order_id');
        $off = LetOffs::beforeBill(array_keys($orders));
        $vat = VatBook::enabled($business);
        [$inside, $rates, $extra] = [false, [], [LaundryBillLine::EXPRESS => null, LaundryBillLine::CARRY => null]];

        if ($vat) {
            $inside = VatBook::inclusive($business);
            $extra[LaundryBillLine::EXPRESS] = collect($orders)->contains(fn ($o) => $o->express_paisa > 0) ? (string) LaundryItems::express($business)->getKey() : null;
            $extra[LaundryBillLine::CARRY] = collect($orders)->contains(fn ($o) => $o->carry_paisa > 0) ? (string) LaundryItems::carry($business)->getKey() : null;
            $rates = VatBook::ratesFor($business, [...$lines->flatten()->map(fn (LaundryLine $l) => (string) $l->work->item_id)->unique()->all(), ...array_filter($extra)]);
        }

        $out = [];

        foreach ($orders as $id => $order) {
            $parts = [];
            $letoff = 0;

            foreach ($lines->get($id) ?? [] as $line) {
                $gone = min($line->amount_paisa, $off[(string) $line->getKey()] ?? 0);
                $letoff += $gone;
                $parts[] = [$line->amount_paisa - $gone, (string) $line->work->item_id];
            }

            $parts[] = [$order->express_paisa, $extra[LaundryBillLine::EXPRESS]];
            $parts[] = [$order->carry_paisa, $extra[LaundryBillLine::CARRY]];
            $parts = array_values(array_filter($parts, fn ($p) => $p[0] > 0));
            $net = array_column($parts, 0);
            $less = min(array_sum($net), SaleBuilder::discount((string) $order->discount_type, $order->discount_value, array_sum($net)));
            $total = array_sum($net) - $less;
            $sum = 0;

            if ($vat) {
                foreach (SaleBuilder::spread($less, $net) as $i => $share) {
                    $sum += VatBook::lineVatWith($rates[$parts[$i][1]] ?? null, $net[$i] - $share, $inside)['vat_paisa'];
                }
            }

            $out[(string) $id] = ['total' => $total + ($inside ? 0 : $sum), 'vat' => $sum, 'letoff' => $letoff];
        }

        return $out;
    }

    /**
     * The lines of the sale and the discount of the whole.
     *
     * @return array{0: list<array{kind: string, order_line_id: ?string, item_id: string, unit_id: string, qty: string, rate: int, off: int, name: string, qty_text: ?string, letoff: int}>, 1: array{paisa: int, by: ?string}}
     */
    private static function rows(Business $business, LaundryOrder $order, array $data): array
    {
        $off = LetOffs::beforeBill([(string) $order->getKey()]);
        $rows = [];

        foreach ($order->lines()->with(['work', 'garment'])->get() as $line) {
            /** @var LaundryLine $line */
            $gone = min($line->amount_paisa, $off[(string) $line->getKey()] ?? 0);

            if ($line->amount_paisa - $gone <= 0) {
                continue;
            }

            $item = LaundryItems::of($line->work);
            $kilo = $line->unit === LaundryWork::KG;
            $qty = rtrim(rtrim((string) $line->qty, '0'), '.');
            $rows[] = ['kind' => LaundryBillLine::WORK, 'order_line_id' => (string) $line->getKey(), 'item_id' => (string) $item->getKey(), 'unit_id' => (string) $item->base_unit_id, 'name' => (string) $line->name, 'qty_text' => $qty.($kilo ? ' '.__('laundry_bills.kilo', [], 'bn') : ''), 'letoff' => $gone]
                // A part let off: the rest is one price, whatever the number.
                + ($gone > 0 ? ['qty' => '1', 'rate' => $line->amount_paisa - $gone, 'off' => 0] : self::priced($line));
        }

        foreach ([[LaundryBillLine::EXPRESS, $order->express_paisa, $order->express_name], [LaundryBillLine::CARRY, $order->carry_paisa, null]] as [$kind, $paisa, $name]) {
            if ($paisa > 0) {
                $item = $kind === LaundryBillLine::EXPRESS ? LaundryItems::express($business) : LaundryItems::carry($business);
                $words = (string) __('laundry_bills.lines.'.$kind, [], 'bn');
                $rows[] = ['kind' => $kind, 'order_line_id' => null, 'item_id' => (string) $item->getKey(), 'unit_id' => (string) $item->base_unit_id, 'name' => filled($name) ? $words.' ('.$name.')' : $words, 'qty_text' => null, 'letoff' => 0, 'qty' => '1', 'rate' => $paisa, 'off' => 0];
            }
        }

        $sum = array_sum(array_map(fn ($r) => Num::mulDiv(Num::parse($r['qty'], 3), $r['rate'], 1000) - $r['off'], $rows));
        $agreed = SaleBuilder::discount((string) $order->discount_type, $order->discount_value, $sum);
        [$paisa, $by] = [min($sum, $agreed), $order->discount_by === null ? null : (string) $order->discount_by];

        // Another discount typed at the bill is that person's own.
        if (filled($data['bill_discount_value'] ?? null) && ($typed = SaleBuilder::discount((string) ($data['bill_discount_type'] ?? 'amount'), $data['bill_discount_value'], $sum)) !== $agreed) {
            if ($typed > $sum) {
                throw new BillException('discount_over', [], 'bill_discount_value');
            }

            [$paisa, $by] = [$typed, null];
        }

        return [$rows, ['paisa' => $paisa, 'by' => $by]];
    }

    /** Number, price of one by the list and what was agreed below it. @return array{qty: string, rate: int, off: int} */
    private static function priced(LaundryLine $line): array
    {
        $rate = max((int) $line->list_paisa, $line->price_paisa);
        $whole = Num::mulDiv(Num::parse((string) $line->qty, 3), $rate, 1000);

        return $whole >= $line->amount_paisa ? ['qty' => (string) $line->qty, 'rate' => $rate, 'off' => $whole - $line->amount_paisa] : ['qty' => '1', 'rate' => $line->amount_paisa, 'off' => 0];
    }

    /** @param list<array<string, mixed>> $rows @param array<string, mixed> $fields */
    private static function write(Business $business, LaundryOrder $order, Voucher $voucher, array $rows, array $fields, string $userId): LaundryBill
    {
        $lines = SalesBook::lines($voucher, 'item')->values();
        $out = [];

        foreach ($rows as $i => $row) {
            /** @var VoucherLine $line in the same order as they were given */
            $line = $lines[$i];
            $out[] = ['line_no' => $i + 1, 'voucher_line_id' => $line->getKey(), 'kind' => $row['kind'], 'order_line_id' => $row['order_line_id'], 'name' => mb_substr($row['name'], 0, 200), 'qty_text' => $row['qty_text'], 'letoff_paisa' => $row['letoff'],
                'net_paisa' => $line->netPaisa() - VatLines::inclusiveVat($line), 'discount_paisa' => (int) $line->discount_paisa, 'vat_paisa' => VatLines::vatOf($line)];
        }

        $bill = new LaundryBill;
        $bill->forceFill($fields + [
            'business_id' => $business->getKey(), 'order_id' => $order->getKey(), 'voucher_id' => $voucher->getKey(), 'outlet_id' => data_get($voucher->meta, 'outlet_id'), 'party_id' => $voucher->party_id, 'day' => SalesService::dateOf($voucher), 'state' => LaundryBill::OPEN,
            'total_paisa' => (int) $voucher->total_paisa, 'discount_paisa' => array_sum(array_column($out, 'discount_paisa')), 'vat_paisa' => array_sum(array_column($out, 'vat_paisa')), 'created_by' => $userId,
        ])->save();

        foreach ($out as $row) {
            (new LaundryBillLine)->forceFill($row + ['business_id' => $business->getKey(), 'laundry_bill_id' => $bill->getKey()])->save();
        }

        return $bill->setRelation('voucher', $voucher)->setRelation('order', $order)->load('lines');
    }

    /** @param array<string, ?int>|false $on sale id => paisa (null = all of the money), false = an advance */
    private static function collect(Business $business, LaundryOrder $order, array $paid, string $userId, array $data, array $meta, array|false $on): Voucher
    {
        $sum = array_sum(array_map(fn ($p) => Money::toPaisa($p['amount']), $paid));

        return SalesService::createCollection($business, [
            'party_id' => (string) $order->party_id, 'voucher_date' => self::today(), 'payments' => $paid, 'allocate' => $on !== false,
            'allocations' => $on === false ? null : array_map(fn (?int $p) => Money::toTaka($p ?? $sum), $on),
            'notes' => filled($data['notes'] ?? null) ? (string) $data['notes'] : __($on === false ? 'laundry_bills.notes.advance' : 'laundry_bills.notes.paid', ['n' => $order->serial], 'bn'),
            'meta' => ['laundry_order_id' => (string) $order->getKey(), 'laundry_order_number' => (string) $order->serial] + $meta,
        ], $userId);
    }

    /** Money sent a second time with the same form. */
    private static function again(string $businessId, ?string $partyId, string $key): ?Voucher
    {
        return $partyId === null ? null : self::vouchers($businessId)->where('party_id', $partyId)->whereRaw("meta->>'laundry_form_key' = ?", [$key])->first();
    }

    /** The money lines with a sum, or the one that stands for "all of it". */
    private static function typed(array $payments, array $data): array
    {
        $all = ! empty($data['auto_pay']);

        return array_values(array_filter($payments, fn ($p) => filled($p['account_id'] ?? null) && (($all && count($payments) === 1) || (filled($p['amount'] ?? null) && Money::toPaisa(SaleBuilder::taka($p['amount'])) > 0))));
    }

    /** @return array{0: list<array{account_id: string, amount: string}>, 1: int, 2: int} money lines, handed over, change */
    private static function money(array $payments, array $data, int $rest, string $drawer): array
    {
        $payments = self::typed($payments, $data);

        if (! empty($data['auto_pay']) && count($payments) === 1 && blank($payments[0]['amount'] ?? null)) {
            $payments[0]['amount'] = Money::toTaka($rest);
        }

        return PosSale::payments($payments, $rest, $drawer);
    }

    /** An order without an account gets one when a mobile is given. */
    private static function giveParty(Business $business, LaundryOrder $order, array $data): void
    {
        if ($order->party_id !== null || (blank($data['party_id'] ?? null) && blank($data['new_mobile'] ?? null))) {
            return;
        }

        $party = Buyers::of($business, ['new_name' => ($data['new_name'] ?? null) ?: $order->customer_name] + $data);
        $party === null || $order->forceFill(['party_id' => $party->getKey(), 'customer_name' => $order->customer_name ?: $party->name, 'mobile' => $order->mobile ?: $party->mobile])->save();
    }

    private static function key(array $data): string
    {
        return strtolower(filled($data['form_key'] ?? null) ? (string) $data['form_key'] : (string) Str::uuid());
    }

    private static function lock(LaundryOrder $order): LaundryOrder
    {
        return LaundryOrder::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($order->getKey());
    }

    private static function outlet(Business $business, ?string $id, string $userId): Outlet
    {
        if (filled($id)) {
            return Outlet::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($id) ?? throw new BillException('outlet', [], 'outlet_id');
        }

        PosOutlets::ensureDefault($business, $userId);

        return PosOutlets::last($business, $userId) ?? PosOutlets::forUser($business, $userId)->first() ?? throw new BillException('outlet', [], 'outlet_id');
    }
}
