<?php

namespace App\Modules\TailorOrders\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\BuyerAdvances\Support\AdvanceBackType;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Support\Num;
use App\Modules\TailorMeasures\Support\TailorException;
use App\Modules\TailorMeasures\Support\TailorItems;
use App\Modules\TailorOrders\Models\TailorBill;
use App\Modules\TailorOrders\Models\TailorLine;
use App\Modules\TailorOrders\Models\TailorOrder;
use App\Modules\TailorOrders\Models\TailorPiece;
use App\Modules\TailorWork\Support\Work;
use App\Modules\Vat\Support\VatBook;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M62.03 The money of an order, and the only writer of tailor_bills.
 *
 *  - Cloth out of the stock is an ordinary sale, made with the order (Orders).
 *  - Sewing is billed when pieces are handed over: a real sale of services
 *    for these pieces, with their share of the discount; the last pieces
 *    take what rounding left. The urgent charge goes with the first.
 *  - All money of an order is an ordinary collection with tailor_order_id in
 *    its meta, never set against older sales. settle() sets it against the
 *    sales of the order, cloth first; what is over stands as an advance
 *    (1100 below zero), never as income.
 *  - Nothing is kept here that the vouchers know: figures() reads them, so a
 *    paper that is taken back on a common page is right at once. TailorKeeper
 *    sets the pieces and the advances right.
 *  - Locks: the order first (Orders::lock), then its vouchers.
 *
 * Added by hand (batch 37).
 */
final class OrderMoney
{
    /** Heading of money that was kept when an order was called off. */
    public const KEPT = '4090';

    private const SETS = ['collection', 'service_let_off', 'salon_package_use', 'laundry_claim', 'party_set_off'];

    // -------------------------------------------------------------- writing

    /**
     * Money for an order: before, between or after. Returns the collection (the same form again gives the first one).
     *
     * @param  array<string, mixed>  $data  form_key, amount (taka, a string), account_id
     *
     * @throws TailorException amount, over_left, cancelled|\App\Modules\Sales\Support\SalesException
     */
    public static function take(TailorOrder $order, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($order, $data, $userId) {
            $row = Orders::lock($order);
            $key = self::key($data);

            if (($again = self::own([(string) $row->getKey()])->whereRaw("meta->>'tailor_form_key' = ?", [$key])->first()) !== null) {
                return $again;
            }

            $paisa = Money::toPaisa((string) ($data['amount'] ?? '0'));

            if ($paisa <= 0) {
                throw new TailorException('tailor_orders.amount', [], 'paid');
            }

            $due = self::figures($row)['due'];

            if ($paisa > $due) {
                throw new TailorException('tailor_orders.over_left', ['left' => Money::show($due)], 'paid');
            }

            $voucher = self::collect($row, $paisa, $data['account_id'] ?? null, $key, $userId);
            self::settle($row);

            return $voucher;
        });
    }

    /** An ordinary collection that belongs to this order and is set against nothing yet; inside a transaction that has the order. */
    public static function collect(TailorOrder $order, int $paisa, ?string $accountId, string $key, string $userId): Voucher
    {
        $business = Business::query()->findOrFail($order->business_id);

        return SalesService::createCollection($business, [
            'party_id' => (string) $order->party_id, 'voucher_date' => self::today(), 'notes' => __('tailor_orders.papers.money', ['n' => $order->serial], 'bn'), 'allocate' => false,
            'payments' => [['account_id' => $accountId ?: SalesBook::cashAccountId($business), 'amount' => Money::toTaka($paisa)]],
            'meta' => ['tailor_order_id' => (string) $order->getKey(), 'tailor_order_number' => (string) $order->serial, 'tailor_form_key' => $key],
        ], $userId);
    }

    /**
     * Pieces are handed over: those that were never billed are billed now, those that came back for a fitting go without a new charge. Money taken with it is on $data too.
     *
     * @param  list<string>  $pieceIds
     * @param  array<string, mixed>  $data  form_key, amount (taka or empty), account_id, override_reason
     *
     * @throws TailorException no_pieces, not_ready, cancelled|\App\Modules\Sales\Support\SalesException
     */
    public static function deliver(TailorOrder $order, array $pieceIds, array $data, string $userId): ?TailorBill
    {
        return DB::transaction(function () use ($order, $pieceIds, $data, $userId) {
            $row = Orders::lock($order);
            $business = Business::query()->findOrFail($row->business_id);
            $key = self::key($data);

            if (($again = self::bills($business)->where('form_key', $key)->first()) !== null) {
                return $again;
            }
            if (! $row->isOpen()) {
                throw new TailorException('tailor_orders.state', ['state' => __('tailor_orders.states.'.$row->state)]);
            }

            $pieces = $row->pieces()->whereIn('id', array_filter($pieceIds, Str::isUuid(...)))->with('line.garment')->get();

            if ($pieces->isEmpty()) {
                throw new TailorException('tailor_orders.no_pieces', [], 'pieces');
            }
            if (($not = $pieces->first(fn (TailorPiece $p) => $p->step !== TailorPiece::DONE)) !== null) {
                throw new TailorException('tailor_orders.not_ready', ['tag' => $not->tagText()], 'pieces');
            }

            $fresh = $pieces->whereNull('bill_id')->values();
            $before = self::figures($row);
            $paisa = filled($data['amount'] ?? null) ? Money::toPaisa((string) $data['amount']) : 0;

            if ($paisa > $before['due']) {
                throw new TailorException('tailor_orders.over_left', ['left' => Money::show($before['due'])], 'paid');
            }

            // Money first, so that the credit limit sees what is really owed.
            $paisa > 0 && self::collect($row, $paisa, $data['account_id'] ?? null, $key, $userId);
            $bill = $fresh->isEmpty() ? null : self::bill($business, $row, $fresh, $key, $data, $userId);
            TailorPiece::query()->withoutGlobalScope('business')->whereIn('id', $pieces->modelKeys())->update(['step' => TailorPiece::GIVEN, 'given_at' => DB::raw("COALESCE(given_at, '".now()->utc()->format('Y-m-d H:i:sP')."'::timestamptz)"), 'updated_at' => now()]);
            $bill === null || TailorPiece::query()->withoutGlobalScope('business')->whereIn('id', $fresh->modelKeys())->update(['bill_id' => $bill->getKey()]);
            Work::follow($row);
            self::settle($row);
            Audit::record('commerce.tailoring.order.given', $row->operation, summary: __('tailor_orders.audit.given', ['code' => $row->code(), 'n' => $pieces->count()], 'bn'), business: $business);
            $order->setRawAttributes($row->getAttributes(), true);

            return $bill;
        });
    }

    /** A delivery written by mistake: the bill goes, the pieces are here and ready again; money that was taken stays for the order. @throws TailorException reversed, reason|\App\Modules\Sales\Support\SalesException */
    public static function undo(TailorBill $bill, string $reason, string $userId): void
    {
        DB::transaction(function () use ($bill, $reason, $userId) {
            $order = Orders::lock($bill->order);
            $row = TailorBill::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($bill->getKey());

            if (! $row->stands()) {
                throw new TailorException('tailor_orders.reversed', [], 'reason');
            }
            if (mb_strlen(trim($reason)) < 3) {
                throw new TailorException('tailor_orders.reason', [], 'reason');
            }

            // With a sale TailorKeeper does the rest, as it does from any other page.
            $row->voucher === null ? self::undone($row) : SalesService::reverseSale($row->voucher, mb_substr(__('tailor_orders.papers.undone', ['n' => $order->serial], 'bn').': '.trim($reason), 0, 250), $userId);
            Audit::record('commerce.tailoring.order.undone', $order->operation, summary: __('tailor_orders.audit.undone', ['code' => $order->code()], 'bn'), meta: ['reason' => trim($reason)], business: $order->business_id);
        });
    }

    /** The bill does not stand any more: its pieces were never handed over. Called by undo() and TailorKeeper. */
    public static function undone(TailorBill $bill): void
    {
        $bill->forceFill(['state' => TailorBill::REVERSED, 'reversed_at' => now()])->save();
        $order = Orders::lock($bill->order);
        $pieces = fn () => TailorPiece::query()->withoutGlobalScope('business')->where('bill_id', $bill->getKey());
        $pieces()->where('step', TailorPiece::GIVEN)->update(['step' => TailorPiece::DONE]);
        $pieces()->update(['bill_id' => null, 'given_at' => null, 'updated_at' => now()]);

        if ($order->state !== TailorOrder::CANCELLED) {
            Work::follow($order);
        }

        self::settle($order);
    }

    /** Work done on an order that is called off, billed for a sum he says. Inside Orders::cancel(). */
    public static function chargeWork(Business $business, TailorOrder $order, int $paisa, string $key, ?string $overrideReason, string $userId): TailorBill
    {
        $item = TailorItems::work($business);

        return self::sell($business, $order, TailorBill::WORK, [self::saleRow($item, '1', $paisa, (string) $item->name)], ['pieces' => 0, 'sewing_paisa' => $paisa], 0, $key, ['override_reason' => $overrideReason], $userId);
    }

    /**
     * What is left of the money of an order that is over goes back to the customer (KF, Dr 1100 of the customer / Cr money), or stays with the shop as an income.
     *
     * @throws TailorException nothing_left, back_over
     */
    public static function giveBack(TailorOrder $order, int $paisa, ?string $accountId, string $userId): void
    {
        self::spend($order, $paisa, 'given_back', function (Business $business, TailorOrder $row) use ($paisa, $accountId, $userId) {
            $lines = SaleBuilder::moneyLines($business, [['account_id' => $accountId ?: SalesBook::cashAccountId($business), 'amount' => Money::toTaka($paisa)]], 'account_id');

            return Vouchers::create($business, 'advance_back', ['voucher_date' => self::today(), 'party_id' => (string) $row->party_id, 'notes' => __('tailor_orders.papers.back', ['n' => $row->serial], 'bn'), 'meta' => ['tailor_order_id' => (string) $row->getKey()]],
                [['line_kind' => 'account', 'account_id' => SalesBook::accountId((string) $business->getKey(), AdvanceBackType::DUE), 'amount_paisa' => $paisa], ...$lines], $userId);
        });
    }

    /** @throws TailorException nothing_left, back_over */
    public static function keep(TailorOrder $order, int $paisa, string $userId): void
    {
        // An income that the customer "owes": it takes the advance on the account, no money moves.
        self::spend($order, $paisa, 'kept', fn (Business $business, TailorOrder $row) => CategoryVouchers::record($business, 'income', ['voucher_date' => self::today(), 'party_id' => (string) $row->party_id, 'notes' => __('tailor_orders.papers.kept', ['n' => $row->serial], 'bn'),
            'lines' => [['account_id' => SalesBook::accountId((string) $business->getKey(), self::KEPT), 'amount_paisa' => $paisa, 'description' => __('tailor_orders.papers.kept_line', [], 'bn')]]], $userId));
    }

    /**
     * Sets the money of the order against its sales, cloth first: money that is set against a sale which does not stand, or for more than is owed on it, is free again; then free money pays what is open.
     */
    public static function settle(TailorOrder $order): void
    {
        $sales = self::sales($order);
        $open = self::openOf((string) $order->business_id, (string) $order->party_id, $sales);

        foreach (self::own([(string) $order->getKey()])->lockForUpdate()->get() as $paid) {
            $meta = (array) $paid->meta;
            $rows = [];
            $free = (int) $paid->total_paisa;

            foreach ((array) ($meta['allocations'] ?? []) as $a) {
                $id = (string) ($a['voucher_id'] ?? '');
                $sum = (int) ($a['amount_paisa'] ?? 0);

                if (! empty($a['tailor_done'])) {
                    // Given back or kept: TailorKeeper takes it out when that is undone.
                } elseif (! isset($open[$id])) {
                    // A sale of this order that does not stand; one of another order (common page) is left alone.
                    $sum = in_array($id, array_map(strval(...), [$order->cloth_voucher_id, ...$order->bills->pluck('voucher_id')->all()]), true) ? 0 : $sum;
                } elseif ($open[$id] < 0) {
                    $less = min($sum, -$open[$id]);
                    [$sum, $open[$id]] = [$sum - $less, $open[$id] + $less];
                }

                $sum > 0 && $rows[] = ['amount_paisa' => $sum] + $a;
                $free -= $sum;
            }

            foreach ($sales as $sale) {
                $id = (string) $sale->getKey();
                $take = min($free, max(0, $open[$id]));

                if ($take > 0) {
                    $rows[] = ['voucher_id' => $id, 'number' => (string) $sale->number, 'amount_paisa' => $take];
                    [$free, $open[$id]] = [$free - $take, $open[$id] - $take];
                }
            }

            if ($rows != array_values((array) ($meta['allocations'] ?? []))) {
                $paid->forceFill(['meta' => ['allocations' => $rows] + $meta])->save();
            }
        }
    }

    // ------------------------------------------------------------- reading

    /** @return array{cloth: int, sewing: int, vat: int, total: int, paid: int, due: int, free: int, over: int} paisa, see figuresOf() */
    public static function figures(TailorOrder $order): array
    {
        return self::figuresOf(Business::query()->findOrFail($order->business_id), [$order])[(string) $order->getKey()];
    }

    /**
     * All, paid and left of orders, with a fixed number of queries. total = cloth sold + sewing billed (less returns) + sewing that
     * is still to be billed (VAT with it); paid = money set against these sales and money that waits for the next bill; free = money that
     * is set against nothing; over = more than all.
     *
     * @param  iterable<TailorOrder>  $orders
     * @return array<string, array{cloth: int, sewing: int, vat: int, total: int, paid: int, due: int, free: int, over: int}>
     */
    public static function figuresOf(Business $business, iterable $orders): array
    {
        $orders = collect($orders)->keyBy(fn (TailorOrder $o) => (string) $o->getKey());

        if ($orders->isEmpty()) {
            return [];
        }

        $ids = $orders->keys()->all();
        $bills = self::bills($business)->whereIn('order_id', $ids)->where('state', TailorBill::OPEN)->get()->groupBy('order_id');
        $saleIds = $orders->pluck('cloth_voucher_id')->concat($bills->flatten()->pluck('voucher_id'))->filter()->unique()->values()->all();
        $sales = Voucher::query()->withoutGlobalScope('business')->whereIn('id', $saleIds)->where('status', Voucher::POSTED)->get()->keyBy(fn (Voucher $v) => (string) $v->getKey());
        $open = self::openOf((string) $business->getKey(), $orders->pluck('party_id')->unique()->all(), $sales, $worth);
        $free = self::own($ids)->get()->groupBy(fn (Voucher $v) => (string) $v->metaValue('tailor_order_id'))->map(fn (Collection $all) => $all->sum(fn (Voucher $v) => self::freeOf($v)));
        $rest = self::restOf($business, $orders, $bills);
        $out = [];

        foreach ($orders as $id => $order) {
            $cloth = $worth[(string) $order->cloth_voucher_id] ?? 0;
            $billed = $left = 0;

            foreach ($bills->get($id) ?? [] as $bill) {
                $billed += $worth[(string) $bill->voucher_id] ?? 0;
                $left += $open[(string) $bill->voucher_id] ?? 0;
            }

            $left += $open[(string) $order->cloth_voucher_id] ?? 0;
            $total = $cloth + $billed + $rest[$id]['total'];
            $paid = $cloth + $billed - $left + (int) ($free[$id] ?? 0);
            $out[(string) $id] = ['cloth' => $cloth, 'sewing' => $billed + $rest[$id]['total'], 'vat' => $rest[$id]['vat'], 'total' => $total, 'paid' => $paid, 'due' => max(0, $total - $paid), 'free' => (int) ($free[$id] ?? 0), 'over' => max(0, $paid - $total)];
        }

        return $out;
    }

    /** Papers of the order for its page: bills that stand or not, and money, the newest last. @return Collection<int, Voucher> */
    public static function moneyPapers(TailorOrder $order): Collection
    {
        return self::own([(string) $order->getKey()], false)->with('lines')->get()
            ->concat(Voucher::query()->withoutGlobalScope('business')->where('business_id', $order->business_id)->where('party_id', $order->party_id)->where('voucher_type', 'advance_back')->whereRaw("meta->>'tailor_order_id' = ?", [(string) $order->getKey()])->get())->sortBy('created_at')->values();
    }

    /** Collections of these orders. @param list<string> $orderIds */
    public static function own(array $orderIds, bool $standing = true): Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'collection')->when($standing, fn ($q) => $q->where('status', Voucher::POSTED))
            ->whereRaw("meta->>'tailor_order_id' IS NOT NULL")->whereRaw("meta->>'tailor_order_id' = ANY(?)", ['{'.implode(',', $orderIds).'}'])->orderBy('created_at')->orderBy('id');
    }

    public static function bills(Business $business): Builder
    {
        return TailorBill::query()->withoutGlobalScope('business')->where('tailor_bills.business_id', $business->getKey());
    }

    /** What of a collection is set against nothing. */
    public static function freeOf(Voucher $paid): int
    {
        return max(0, (int) $paid->total_paisa - (int) array_sum(array_map(fn ($a) => (int) ($a['amount_paisa'] ?? 0), (array) $paid->metaValue('allocations', []))));
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    // -------------------------------------------------------------- inside

    /** @param Collection<int, TailorPiece> $pieces never billed before */
    private static function bill(Business $business, TailorOrder $order, Collection $pieces, string $key, array $data, string $userId): TailorBill
    {
        $stand = self::bills($business)->where('order_id', $order->getKey())->where('state', TailorBill::OPEN)->where('kind', TailorBill::DELIVERY)->get();
        $urgent = $stand->contains(fn (TailorBill $b) => $b->urgent_paisa > 0) ? 0 : $order->urgent_paisa;
        $rows = [];

        foreach ($pieces->groupBy('line_id') as $group) {
            /** @var TailorLine $line */
            $line = $group->first()->line;
            $line->price_paisa > 0 && $rows[] = self::saleRow(TailorItems::sewing($line->garment), (string) $group->count(), $line->price_paisa, (string) __('tailor_measures.items.sewing', ['name' => $line->name], 'bn'));
        }

        $urgent > 0 && $rows[] = self::saleRow($item = TailorItems::urgent($business), '1', $urgent, (string) $item->name);
        $sewing = $pieces->sum(fn (TailorPiece $p) => $p->line->price_paisa);
        $all = $order->sewing_paisa + $order->urgent_paisa;
        // The share of the discount: of all that is billed by now, less what earlier bills gave. The last bill comes to the rest.
        $done = $stand->sum('sewing_paisa') + $stand->sum('urgent_paisa') + $sewing + $urgent;
        $discount = $all <= 0 ? 0 : min($sewing + $urgent, max(0, Num::mulDiv($order->discount_paisa, min($done, $all), $all) - (int) $stand->sum('discount_paisa')));

        return self::sell($business, $order, TailorBill::DELIVERY, $rows, ['pieces' => $pieces->count(), 'sewing_paisa' => $sewing, 'urgent_paisa' => $urgent, 'discount_paisa' => $discount], $discount, $key, $data, $userId);
    }

    /** @param list<array<string, mixed>> $rows @param array<string, int> $facts */
    private static function sell(Business $business, TailorOrder $order, string $kind, array $rows, array $facts, int $discount, string $key, array $data, string $userId): TailorBill
    {
        $voucher = null;

        // Nothing to pay for these pieces: no sale, but they are billed.
        if ($facts['sewing_paisa'] + ($facts['urgent_paisa'] ?? 0) - $discount > 0) {
            [$voucher] = SalesService::createSale($business, [
                'party_id' => (string) $order->party_id, 'voucher_date' => self::today(), 'notes' => __('tailor_orders.papers.'.$kind, ['n' => $order->serial], 'bn'), 'override_reason' => $data['override_reason'] ?? null, 'items' => $rows,
                'bill_discount_type' => 'amount', 'bill_discount_value' => $discount > 0 ? Money::toTaka($discount) : null, 'discount_by' => $discount > 0 ? $order->discount_by : null,
                'extra_meta' => ['tailor_order_id' => (string) $order->getKey(), 'tailor_order_number' => (string) $order->serial],
            ], $userId);
        }

        $bill = (new TailorBill)->forceFill($facts + ['order_id' => $order->getKey(), 'business_id' => $business->getKey(), 'kind' => $kind, 'voucher_id' => $voucher?->getKey(), 'state' => TailorBill::OPEN, 'billed_on' => self::today(), 'form_key' => $key, 'created_by' => $userId]);
        $bill->save();

        return $bill;
    }

    /** @return array<string, mixed> */
    private static function saleRow(Item $item, string $qty, int $paisa, string $name): array
    {
        return ['item_id' => (string) $item->getKey(), 'unit_id' => (string) $item->base_unit_id, 'qty' => $qty, 'rate' => Money::toTaka($paisa), 'line_name' => $name];
    }

    /** @param \Closure(Business, TailorOrder): Voucher $paper */
    private static function spend(TailorOrder $order, int $paisa, string $how, \Closure $paper): void
    {
        DB::transaction(function () use ($order, $paisa, $how, $paper) {
            $row = Orders::lock($order);
            self::settle($row);
            $figures = self::figures($row);

            if ($figures['over'] <= 0) {
                throw new TailorException('tailor_orders.nothing_left', [], 'back');
            }
            if ($paisa <= 0 || $paisa > $figures['over']) {
                throw new TailorException('tailor_orders.back_over', ['left' => Money::show($figures['over'])], 'back');
            }

            $voucher = $paper(Business::query()->findOrFail($row->business_id), $row);
            $left = $paisa;

            foreach (self::own([(string) $row->getKey()])->lockForUpdate()->get() as $paid) {
                $take = min($left, self::freeOf($paid));

                if ($take > 0) {
                    $meta = (array) $paid->meta;
                    $meta['allocations'] = [...array_values((array) ($meta['allocations'] ?? [])), ['voucher_id' => (string) $voucher->getKey(), 'number' => (string) $voucher->number, 'amount_paisa' => $take, 'tailor_done' => $how]];
                    $paid->forceFill(['meta' => $meta])->save();
                    $left -= $take;
                }
            }

            Audit::record('commerce.tailoring.order.'.$how, $row->operation, summary: __('tailor_orders.audit.'.$how, ['code' => $row->code(), 'sum' => Money::toTaka($paisa)], 'bn'), business: $row->business_id);
        });
    }

    /** The sales of an order that stand: cloth first, then the bills as they came. @return Collection<int, Voucher> */
    private static function sales(TailorOrder $order): Collection
    {
        $order->load('bills');
        $ids = array_values(array_filter([$order->cloth_voucher_id, ...$order->bills->where('state', TailorBill::OPEN)->pluck('voucher_id')->all()]));
        $found = Voucher::query()->withoutGlobalScope('business')->whereIn('id', $ids)->where('status', Voucher::POSTED)->get()->keyBy(fn (Voucher $v) => (string) $v->getKey());

        return collect($ids)->map(fn ($id) => $found->get((string) $id))->filter()->values();
    }

    /**
     * What is owed on each of these sales now; below zero = more was set against it than it comes to (goods came back).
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
     * Sewing that is still to be billed, with the VAT it will have.
     *
     * @param  Collection<string, TailorOrder>  $orders
     * @param  Collection<string, Collection<int, TailorBill>>  $bills  that stand, by order
     * @return array<string, array{total: int, vat: int}>
     */
    private static function restOf(Business $business, Collection $orders, Collection $bills): array
    {
        $out = $orders->map(fn () => ['total' => 0, 'vat' => 0])->all();
        $open = $orders->filter(fn (TailorOrder $o) => $o->state !== TailorOrder::CANCELLED);

        if ($open->isEmpty()) {
            return $out;
        }

        $left = DB::table('tailor_pieces')->join('tailor_order_lines', 'tailor_order_lines.id', '=', 'tailor_pieces.line_id')->join('tailor_garments', 'tailor_garments.id', '=', 'tailor_order_lines.garment_id')
            ->whereIn('tailor_pieces.order_id', $open->keys()->all())->whereNull('tailor_pieces.bill_id')->groupBy('tailor_pieces.order_id', 'tailor_order_lines.id', 'tailor_garments.item_id')
            // As bill() makes its lines, so that the VAT rounds the same way.
            ->selectRaw('tailor_pieces.order_id, tailor_garments.item_id, sum(tailor_order_lines.price_paisa) as paisa')->orderByRaw('min(tailor_pieces.no)')->get()->groupBy('order_id');
        $vat = VatBook::enabled($business);
        $rates = $vat ? VatBook::ratesFor($business, $left->flatten()->pluck('item_id')->filter()->unique()->values()->all()) : [];
        $usual = $vat ? VatBook::defaultRate($business) : null;
        $inside = $vat && VatBook::inclusive($business);

        foreach ($open as $id => $order) {
            $stand = $bills->get($id) ?? collect();
            $parts = ($left->get($id) ?? collect())->map(fn ($r) => [(int) $r->paisa, $r->item_id === null ? $usual : ($rates[(string) $r->item_id] ?? null)])->all();
            $order->urgent_paisa > 0 && ! $stand->contains(fn (TailorBill $b) => $b->urgent_paisa > 0) && $parts[] = [$order->urgent_paisa, $usual];
            $parts = array_values(array_filter($parts, fn (array $p) => $p[0] > 0));
            $net = array_column($parts, 0);
            $discount = min(array_sum($net), max(0, $order->discount_paisa - (int) $stand->sum('discount_paisa')));
            $sum = 0;

            if ($vat && $net !== []) {
                foreach (SaleBuilder::spread($discount, $net) as $i => $share) {
                    $sum += VatBook::lineVatWith($parts[$i][1], $net[$i] - $share, $inside)['vat_paisa'];
                }
            }

            $out[(string) $id] = ['total' => array_sum($net) - $discount + ($inside ? 0 : $sum), 'vat' => $sum];
        }

        return $out;
    }

    /** @throws TailorException form */
    private static function key(array $data): string
    {
        $key = $data['form_key'] ?? null;

        return is_string($key) && Str::isUuid($key) ? strtolower($key) : throw new TailorException('tailor_orders.form');
    }
}
