<?php

namespace App\Modules\FurnitureOrders\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\BuyerAdvances\Support\AdvanceBackType;
use App\Modules\FurnitureOrders\Models\FurnitureOrder;
use App\Modules\FurnitureOrders\Models\FurnitureOrderPiece;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\SalePlans\Models\SalePlan;
use App\Modules\SalePlans\Support\SalePlans;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesBook;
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
 * M71.01 The money of an order for furniture.
 *
 *  - All money is an ordinary collection with furniture_order_id in its meta,
 *    never set against other sales: until the bill it stands as an advance
 *    (1100 below zero), never as income.
 *  - The bill is one ordinary sale of services with a line for each piece; its
 *    income carries the operation of the order. settle() sets the money
 *    against it. Instalments (SalePlans) are a plan on this sale.
 *  - Called off: what is kept is an income (4090) with the operation, what
 *    goes back is a voucher KF (advance_back), the rest stands for the
 *    customer.
 *  - Nothing is kept here that the vouchers know: figures() reads them, so a
 *    paper that is taken back on a common page is right at once;
 *    FurnitureKeeper sets the order and the advances right.
 *  - Locks: FurnitureOrders::lock first, then the vouchers.
 *
 * Pattern EventMoney\Support\EventMoney. Added by hand (batch 42).
 */
final class FurnitureMoney
{
    /** Heading of money that was kept when an order was called off. */
    public const KEPT = '4090';

    private const SETS = ['collection', 'service_let_off', 'salon_package_use', 'laundry_claim', 'party_set_off'];

    // -------------------------------------------------------------- writing

    /**
     * Money for an order: an advance before the bill, or what is owed after it. The same form again gives the first paper.
     *
     * @param  array<string, mixed>  $data  form_key, amount (taka, a string), account_id
     *
     * @throws FurnitureException amount, over_left, not_ordered, cancelled|\App\Modules\Sales\Support\SalesException
     */
    public static function take(FurnitureOrder $order, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($order, $data, $userId) {
            $row = FurnitureOrders::lock($order);
            $key = self::key($data);

            if (($again = self::own([(string) $row->getKey()])->whereRaw("meta->>'furniture_form_key' = ?", [$key])->first()) !== null) {
                return $again;
            }

            $row->isQuote() && throw new FurnitureException('not_ordered', [], 'paid');
            $row->state === FurnitureOrder::CANCELLED && throw new FurnitureException('cancelled', [], 'paid');
            $paisa = Money::toPaisa((string) ($data['amount'] ?? '0'));
            $paisa <= 0 && throw new FurnitureException('amount', [], 'paid');
            $due = self::figures($row)['due'];
            $paisa > $due && throw new FurnitureException('over_left', ['left' => Money::show($due)], 'paid');
            $business = Business::query()->findOrFail($row->business_id);
            $voucher = SalesService::createCollection($business, [
                'party_id' => (string) $row->party_id, 'voucher_date' => FurnitureOrder::today(), 'notes' => __('furniture_orders.papers.money', ['code' => $row->code()], 'bn'), 'allocate' => false,
                'payments' => [['account_id' => ($data['account_id'] ?? null) ?: SalesBook::cashAccountId($business), 'amount' => Money::toTaka($paisa)]],
                'meta' => ['furniture_order_id' => (string) $row->getKey(), 'furniture_order_number' => $row->code(), 'furniture_form_key' => $key],
            ], $userId);
            self::settle($row);
            $order->setRawAttributes($row->getAttributes(), true);

            return $voucher;
        });
    }

    /**
     * The bill: one sale with a line for each piece; the advance is set against it and what is owed stays with the customer. With "delivered" the furniture went with it, without it goes later. Money taken now is on $data too. Twice pressed = once.
     *
     * @param  array<string, mixed>  $data  form_key, billed_on (day, empty = today), delivered (bool), amount (taka or empty), account_id, override_reason
     *
     * @throws FurnitureException state, bill_day, price, over_left|\App\Modules\Sales\Support\SalesException
     */
    public static function bill(FurnitureOrder $order, array $data, string $userId): FurnitureOrder
    {
        return DB::transaction(function () use ($order, $data, $userId) {
            $row = FurnitureOrders::lock($order);

            if ($row->isBilled()) {
                return $order->setRawAttributes($row->getAttributes(), true)->setRelations([]);
            }

            $row->isOpen() || throw new FurnitureException('state', ['state' => $row->stateLabel()]);
            $gone = ! empty($data['delivered']);
            $day = filled($data['billed_on'] ?? null) ? (string) $data['billed_on'] : FurnitureOrder::today();
            $first = max($row->ordered_on->toDateString(), $gone ? (string) $row->started_on?->toDateString() : '');
            $day < $first || $day > FurnitureOrder::today() ? throw new FurnitureException('bill_day', ['day' => Display::date(CarbonImmutable::parse($first))], 'billed_on') : null;
            $business = Business::query()->findOrFail($row->business_id);
            // Money first, so that the credit limit sees what is really owed.
            filled($data['amount'] ?? null) && Money::toPaisa((string) $data['amount']) > 0 && self::take($row, $data, $userId);
            $voucher = self::sell($business, $row->load('pieces'), $day, $data['override_reason'] ?? null, $userId);
            $row->forceFill(['voucher_id' => $voucher?->getKey(), 'billed_on' => $day])->save();
            Audit::record('commerce.furniture.order.billed', $row->operation, summary: __('furniture_orders.audit.billed', ['code' => $row->code()], 'bn'), business: $business);
            $gone && FurnitureOrders::delivered($row, $day);
            self::settle($row);

            return $order->setRawAttributes($row->getAttributes(), true)->setRelations([]);
        });
    }

    /** The bill was written by mistake: it goes, the furniture is not delivered any more and money that was taken stays as an advance. @throws FurnitureException not_billed, reason|\App\Modules\Sales\Support\SalesException */
    public static function undoBill(FurnitureOrder $order, string $reason, string $userId): void
    {
        DB::transaction(function () use ($order, $reason, $userId) {
            $row = FurnitureOrders::lock($order);
            $row->isBilled() || throw new FurnitureException('not_billed', [], 'reason');
            mb_strlen(trim($reason)) < 3 && throw new FurnitureException('reason', [], 'reason');

            // With a sale FurnitureKeeper does the rest, as it does from any other page.
            $row->bill?->status === Voucher::POSTED ? SalesService::reverseSale($row->bill, mb_substr(__('furniture_orders.papers.undone', ['code' => $row->code()], 'bn').': '.trim($reason), 0, 250), $userId) : self::unbilled($row);
            $order->setRawAttributes(FurnitureOrder::query()->withoutGlobalScope('business')->findOrFail($row->getKey())->getAttributes(), true)->setRelations([]);
        });
    }

    /** The bill does not stand any more. Called by undoBill() and FurnitureKeeper, inside a transaction. */
    public static function unbilled(FurnitureOrder $order): void
    {
        $row = FurnitureOrders::lock($order);

        if ($row->isBilled()) {
            $row->forceFill(['voucher_id' => null, 'billed_on' => null])->save();
            Audit::record('commerce.furniture.order.unbilled', $row->operation, summary: __('furniture_orders.audit.unbilled', ['code' => $row->code()], 'bn'), business: (string) $row->business_id);
            // Delivered needs a bill: it stands as ready again.
            $row->state === FurnitureOrder::DELIVERED && FurnitureOrders::undelivered($row);
        }

        self::settle($row);
    }

    /**
     * The order is called off before the bill. What stays with the workshop and what goes back is typed, nothing is proposed; the rest stands for the customer.
     *
     * @param  array<string, mixed>  $data  form_key, reason, keep_paisa, back_paisa, account_id
     *
     * @throws FurnitureException state, billed, reason, keep_over
     */
    public static function callOff(FurnitureOrder $order, array $data, string $userId): FurnitureOrder
    {
        return DB::transaction(function () use ($order, $data, $userId) {
            $row = FurnitureOrders::lock($order);

            if ($row->state === FurnitureOrder::CANCELLED) {
                return $order->setRawAttributes($row->getAttributes(), true)->setRelations([]);
            }

            $row->isBilled() && throw new FurnitureException('billed', [], 'reason');
            $row->isOpen() || throw new FurnitureException('state', ['state' => $row->stateLabel()], 'reason');
            $reason = mb_substr(trim((string) ($data['reason'] ?? '')), 0, 200);
            $paid = self::figures($row)['paid'];
            $keep = max(0, (int) ($data['keep_paisa'] ?? 0));
            $back = max(0, (int) ($data['back_paisa'] ?? 0));
            mb_strlen($reason) < 3 && throw new FurnitureException('reason', [], 'reason');
            $keep + $back > $paid && throw new FurnitureException('keep_over', ['paid' => Money::show($paid)], 'keep');
            $keep > 0 && self::spend($row, $keep, 'kept', $userId);
            $back > 0 && self::spend($row, $back, 'given_back', $userId, $data['account_id'] ?? null);
            FurnitureOrders::move($row, FurnitureOrder::CANCELLED, $reason, ['cancel_reason' => $reason, 'cancelled_at' => now()]);
            Audit::record('commerce.furniture.order.cancelled', $row->operation, summary: __('furniture_orders.audit.cancelled', ['code' => $row->code()], 'bn'), meta: ['reason' => $reason], business: (string) $row->business_id);

            return $order->setRawAttributes($row->getAttributes(), true)->setRelations([]);
        });
    }

    /**
     * Money that is over (the order was called off, or it cost less than was paid) goes back to the customer, or stays as an income.
     *
     * @throws FurnitureException form, nothing_left, back_over
     */
    public static function settleOver(FurnitureOrder $order, int $paisa, bool $keep, ?string $accountId, string $userId, string $formKey): void
    {
        DB::transaction(function () use ($order, $paisa, $keep, $accountId, $userId, $formKey) {
            $row = FurnitureOrders::lock($order);

            // The same form a second time: it is done already.
            if (self::holding($row, ['furniture_key' => strtolower($formKey)])->exists()) {
                return;
            }

            self::settle($row);
            $over = self::figures($row)['over'];

            if ($over <= 0) {
                throw new FurnitureException('nothing_left', [], 'back');
            }
            if ($paisa <= 0 || $paisa > $over) {
                throw new FurnitureException('back_over', ['left' => Money::show($over)], 'back');
            }

            self::spend($row, $paisa, $keep ? 'kept' : 'given_back', $userId, $accountId, strtolower($formKey));
        });
    }

    /**
     * Sets the money of the order against its bill: money that is set against a bill that does not stand, or for more than is owed on it, is free again; then free money pays what is open.
     */
    public static function settle(FurnitureOrder $order): void
    {
        $sale = $order->voucher_id === null ? null : Voucher::query()->withoutGlobalScope('business')->where('status', Voucher::POSTED)->find($order->voucher_id);
        $sales = $sale === null ? [] : [$sale];
        $open = self::openOf((string) $order->business_id, (string) $order->party_id, $sales);
        $moved = false;

        foreach (self::own([(string) $order->getKey()])->lockForUpdate()->get() as $paid) {
            $meta = (array) $paid->meta;
            $rows = [];
            $free = (int) $paid->total_paisa;

            foreach ((array) ($meta['allocations'] ?? []) as $a) {
                $id = (string) ($a['voucher_id'] ?? '');
                $sum = (int) ($a['amount_paisa'] ?? 0);

                if (! empty($a['furniture_done'])) {
                    // Given back or kept: FurnitureKeeper takes it out when that is undone.
                } elseif (! isset($open[$id])) {
                    // Set against a bill of this order that is gone; money that a person set against another sale on a common page is left alone.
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
                $moved = true;
            }
        }

        // Its instalments, if there are any, follow what is open now.
        $moved && $sale !== null && SalePlan::query()->withoutGlobalScope('business')->where('voucher_id', $sale->getKey())->get()->each(fn (SalePlan $p) => SalePlans::follow($p));
    }

    // ------------------------------------------------------------- reading

    /** @return array{total: int, vat: int, billed: int, taken: int, paid: int, due: int, free: int, over: int, kept: int, back: int} paisa, see figuresOf() */
    public static function figures(FurnitureOrder $order): array
    {
        return self::figuresOf(Business::query()->findOrFail($order->business_id), [$order])[(string) $order->getKey()];
    }

    /**
     * All, paid and left of orders, with a fixed number of queries. total = the bill (less returns), or before it what was agreed with the VAT it will have; nothing for one that
     * was called off. taken = all money that came; paid = what of it still counts for this order; free = set against nothing; over = more than all; kept and back = what an order that was called off left here, and what went back.
     *
     * @param  iterable<FurnitureOrder>  $orders
     * @return array<string, array{total: int, vat: int, billed: int, taken: int, paid: int, due: int, free: int, over: int, kept: int, back: int}>
     */
    public static function figuresOf(Business $business, iterable $orders): array
    {
        $orders = collect($orders)->keyBy(fn (FurnitureOrder $o) => (string) $o->getKey());

        if ($orders->isEmpty()) {
            return [];
        }

        $sales = Voucher::query()->withoutGlobalScope('business')->whereIn('id', $orders->pluck('voucher_id')->filter()->values()->all())->where('status', Voucher::POSTED)->get()->keyBy(fn (Voucher $v) => (string) $v->getKey());
        $open = self::openOf((string) $business->getKey(), $orders->pluck('party_id')->filter()->unique()->values()->all(), $sales, $worth);
        $money = self::own($orders->keys()->all())->get()->groupBy(fn (Voucher $v) => (string) $v->metaValue('furniture_order_id'));
        $vat = self::vatToCome($business, $orders->filter(fn (FurnitureOrder $o) => $o->isOpen() && ! $o->isBilled())->values());
        $out = [];

        foreach ($orders as $id => $order) {
            $mine = $money->get($id) ?? collect();
            $done = ['kept' => 0, 'given_back' => 0];

            foreach ($mine as $paid) {
                foreach ((array) $paid->metaValue('allocations', []) as $a) {
                    isset($done[$a['furniture_done'] ?? '']) && $done[$a['furniture_done']] += (int) ($a['amount_paisa'] ?? 0);
                }
            }

            $free = (int) $mine->sum(fn (Voucher $v) => self::freeOf($v));
            $sale = (string) $order->voucher_id;
            $billed = $worth[$sale] ?? 0;
            // Billed, delivered or not: what the bill is worth. A quote has a sum on its page, nothing that is owed.
            $total = $order->isBilled() ? $billed : ($order->isOpen() ? $order->total_paisa + ($vat[$id]['more'] ?? 0) : 0);
            $paid = $billed - ($open[$sale] ?? 0) + $free;
            $out[(string) $id] = ['total' => $total, 'vat' => $order->isBilled() ? (int) ($sales->get($sale)?->metaValue('vat_total_paisa') ?? 0) : ($vat[$id]['vat'] ?? 0), 'billed' => $billed, 'taken' => (int) $mine->sum('total_paisa'), 'paid' => $paid,
                'due' => max(0, $total - $paid), 'free' => $free, 'over' => max(0, $paid - $total), 'kept' => $done['kept'], 'back' => $done['given_back']];
        }

        return $out;
    }

    /** What a quote or an order comes to with the VAT that will be on its bill, whatever its state. @return array{total: int, vat: int} */
    public static function asked(FurnitureOrder $order): array
    {
        $vat = self::vatToCome(Business::query()->findOrFail($order->business_id), collect([$order]))[(string) $order->getKey()] ?? ['vat' => 0, 'more' => 0];

        return ['total' => $order->total_paisa + $vat['more'], 'vat' => $vat['vat']];
    }

    /** "1500", or "1500.50": for a box. */
    public static function plain(int $paisa): string
    {
        return $paisa % 100 === 0 ? (string) intdiv($paisa, 100) : Money::toTaka($paisa);
    }

    /** Papers of the order for its page: money in, money back or kept, bills; those that do not stand too; the newest last. @return Collection<int, Voucher> */
    public static function papers(FurnitureOrder $order): Collection
    {
        $id = (string) $order->getKey();
        $of = fn (string $type) => Voucher::query()->withoutGlobalScope('business')->where('business_id', $order->business_id)->where('party_id', $order->party_id)->where('voucher_type', $type);

        return self::own([$id], false)->get()->concat($of('advance_back')->whereRaw("meta->>'furniture_order_id' = ?", [$id])->get())->concat($of('sale')->whereRaw("meta->>'furniture_order_id' = ?", [$id])->get())
            ->concat($of('income')->where('operation_id', $order->operation_id)->get())->sortBy('created_at')->values();
    }

    /** Collections of these orders. @param list<string> $ids */
    public static function own(array $ids, bool $standing = true): Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'collection')->when($standing, fn ($q) => $q->where('status', Voucher::POSTED))
            ->whereRaw("meta->>'furniture_order_id' IS NOT NULL")->whereRaw("meta->>'furniture_order_id' = ANY(?)", ['{'.implode(',', $ids).'}'])->orderBy('created_at')->orderBy('id');
    }

    /** What of a collection is set against nothing. */
    public static function freeOf(Voucher $paid): int
    {
        return max(0, (int) $paid->total_paisa - (int) array_sum(array_map(fn ($a) => (int) ($a['amount_paisa'] ?? 0), (array) $paid->metaValue('allocations', []))));
    }

    // -------------------------------------------------------------- inside

    /** The sale of an order; null when there is nothing to pay. */
    private static function sell(Business $business, FurnitureOrder $row, string $day, ?string $overrideReason, string $userId): ?Voucher
    {
        if ($row->total_paisa <= 0) {
            return null;
        }

        $item = OrderItem::of($business);
        $items = $row->pieces->filter(fn (FurnitureOrderPiece $p) => $p->paisa > 0)->map(fn (FurnitureOrderPiece $p) => [
            'item_id' => (string) $item->getKey(), 'unit_id' => (string) $item->base_unit_id, 'qty' => (string) $p->qty, 'rate' => Money::toTaka((int) $p->price_paisa), 'line_name' => mb_substr(implode(', ', array_filter([$p->what, $p->size('bn'), $p->wood], filled(...))), 0, 200),
        ])->values()->all();

        [$voucher] = SalesService::createSale($business, [
            'party_id' => (string) $row->party_id, 'voucher_date' => $day, 'notes' => __('furniture_orders.papers.bill', ['code' => $row->code()], 'bn'), 'override_reason' => $overrideReason, 'items' => $items,
            'bill_discount_type' => 'amount', 'bill_discount_value' => $row->discount_paisa > 0 ? Money::toTaka($row->discount_paisa) : null, 'discount_by' => $row->discount_paisa > 0 ? self::agreedBy($business, $row, $userId) : null,
            'job_operation_id' => (string) $row->operation_id, 'extra_meta' => ['furniture_order_id' => (string) $row->getKey(), 'furniture_order_number' => $row->code()],
        ], $userId);

        return $voucher;
    }

    /** Whoever agreed to the discount, while their limit still covers it; else (the person left, the limit is lower now) who writes the bill. */
    private static function agreedBy(Business $business, FurnitureOrder $row, string $userId): string
    {
        $limit = $row->discount_by === null ? 0.0 : DiscountLimits::limitFor($business, (string) $row->discount_by);

        return $limit === null || DiscountLimits::within($row->discount_paisa, $row->goods_paisa, $limit) ? (string) $row->discount_by : $userId;
    }

    /** Free money of the order is spent on a paper: kept (income 4090 that the customer "owes", no money moves) or given back (KF, Dr 1100 of the customer / Cr money). Inside a transaction that has the lock. */
    private static function spend(FurnitureOrder $row, int $paisa, string $how, string $userId, ?string $accountId = null, ?string $formKey = null): void
    {
        $business = Business::query()->findOrFail($row->business_id);

        if ($how === 'kept') {
            $voucher = CategoryVouchers::record($business, 'income', ['voucher_date' => FurnitureOrder::today(), 'party_id' => (string) $row->party_id, 'operation_id' => (string) $row->operation_id, 'notes' => __('furniture_orders.papers.kept', ['code' => $row->code()], 'bn'),
                'lines' => [['account_id' => SalesBook::accountId((string) $business->getKey(), self::KEPT), 'amount_paisa' => $paisa, 'operation_id' => (string) $row->operation_id, 'description' => __('furniture_orders.papers.kept_line', [], 'bn')]]], $userId);
        } else {
            $lines = SaleBuilder::moneyLines($business, [['account_id' => $accountId ?: SalesBook::cashAccountId($business), 'amount' => Money::toTaka($paisa)]], 'account_id');
            $voucher = Vouchers::create($business, 'advance_back', ['voucher_date' => FurnitureOrder::today(), 'party_id' => (string) $row->party_id, 'notes' => __('furniture_orders.papers.back', ['code' => $row->code()], 'bn'), 'meta' => ['furniture_order_id' => (string) $row->getKey()]],
                [['line_kind' => 'account', 'account_id' => SalesBook::accountId((string) $business->getKey(), AdvanceBackType::DUE), 'amount_paisa' => $paisa], ...$lines], $userId);
        }

        $left = $paisa;
        $mark = ['furniture_done' => $how] + ($formKey === null ? [] : ['furniture_key' => $formKey]);

        foreach (self::own([(string) $row->getKey()])->lockForUpdate()->get() as $paid) {
            $take = min($left, self::freeOf($paid));

            if ($take > 0) {
                $meta = (array) $paid->meta;
                $meta['allocations'] = [...array_values((array) ($meta['allocations'] ?? [])), ['voucher_id' => (string) $voucher->getKey(), 'number' => (string) $voucher->number, 'amount_paisa' => $take] + $mark];
                $paid->forceFill(['meta' => $meta])->save();
                $left -= $take;
            }
        }

        $left > 0 && $left = self::spendOther($row, $left, $mark, $voucher);

        if ($left > 0) {
            throw new FurnitureException('nothing_left', [], 'back');
        }

        Audit::record('commerce.furniture.order.'.$how, $row->operation, summary: __('furniture_orders.audit.'.$how, ['code' => $row->code()], 'bn'), business: $business);
    }

    /**
     * Goods came back of a bill that was paid on the common page of collections: what is set against the bill beyond its worth goes to the paper instead.
     *
     * @param  array<string, string>  $mark
     * @return int what could not be found
     */
    private static function spendOther(FurnitureOrder $row, int $left, array $mark, Voucher $voucher): int
    {
        $sale = $row->voucher_id === null ? null : Voucher::query()->withoutGlobalScope('business')->where('status', Voucher::POSTED)->find($row->voucher_id);
        $over = $sale === null ? 0 : -min(0, self::openOf((string) $row->business_id, (string) $row->party_id, [$sale])[(string) $sale->getKey()]);

        foreach ($over > 0 ? self::holding($row, ['voucher_id' => (string) $sale->getKey()])->orderByDesc('created_at')->orderByDesc('id')->lockForUpdate()->get() : [] as $paid) {
            [$meta, $rows, $took] = [(array) $paid->meta, [], 0];

            foreach ((array) ($meta['allocations'] ?? []) as $a) {
                $off = empty($a['furniture_done']) && (string) ($a['voucher_id'] ?? '') === (string) $sale->getKey() ? min($left, $over, (int) ($a['amount_paisa'] ?? 0)) : 0;
                [$left, $over, $took] = [$left - $off, $over - $off, $took + $off];
                (int) ($a['amount_paisa'] ?? 0) - $off > 0 && $rows[] = ['amount_paisa' => (int) $a['amount_paisa'] - $off] + $a;
            }

            $took > 0 && $paid->forceFill(['meta' => ['allocations' => [...$rows, ['voucher_id' => (string) $voucher->getKey(), 'number' => (string) $voucher->number, 'amount_paisa' => $took] + $mark]] + $meta])->save();
        }

        return $left;
    }

    /** Collections of the customer that stand and have such a row among what they are set against. @param array<string, string> $row */
    private static function holding(FurnitureOrder $order, array $row): Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $order->business_id)->where('party_id', $order->party_id)->where('voucher_type', 'collection')->where('status', Voucher::POSTED)->whereRaw("meta->'allocations' @> ?::jsonb", [json_encode([$row])]);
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
     * The VAT that the bill of an open order will have, reckoned as the sale reckons it.
     *
     * @param  Collection<int, FurnitureOrder>  $orders
     * @return array<string, array{vat: int, more: int}> more = what comes on top of what was agreed
     */
    private static function vatToCome(Business $business, Collection $orders): array
    {
        if ($orders->isEmpty() || ! VatBook::enabled($business)) {
            return [];
        }

        $id = OrderItem::id($business);
        $rate = $id === null ? VatBook::defaultRate($business) : (VatBook::ratesFor($business, [$id])[$id] ?? null);
        $inside = VatBook::inclusive($business);
        $lines = FurnitureOrderPiece::query()->withoutGlobalScope('business')->whereIn('order_id', $orders->map(fn (FurnitureOrder $o) => (string) $o->getKey())->all())->where('paisa', '>', 0)->orderBy('position')->get()->groupBy('order_id');
        $out = [];

        foreach ($orders as $order) {
            $mine = ($lines->get((string) $order->getKey()) ?? collect())->values();
            $net = $mine->pluck('paisa')->map(fn ($p) => (int) $p)->all();
            $sum = 0;

            foreach ($net === [] ? [] : SaleBuilder::spread(min(array_sum($net), $order->discount_paisa), $net) as $i => $share) {
                $sum += VatBook::lineVatWith($rate, $net[$i] - $share, $inside)['vat_paisa'];
            }

            $out[(string) $order->getKey()] = ['vat' => $sum, 'more' => $inside ? 0 : $sum];
        }

        return $out;
    }

    /** @throws FurnitureException form */
    private static function key(array $data): string
    {
        $key = $data['form_key'] ?? null;

        return is_string($key) && Str::isUuid($key) ? strtolower($key) : throw new FurnitureException('form');
    }
}
