<?php

namespace App\Modules\SellerOrders\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Ledger\Support\Money;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Models\OnlineListingVariant;
use App\Modules\Listings\Support\ListingPrices;
use App\Modules\Listings\Support\ListingStock;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\OnlineStock\Models\StockReservation;
use App\Modules\OnlineStock\Support\OnlineStockException;
use App\Modules\OnlineStock\Support\OnTheWay;
use App\Modules\OnlineStock\Support\Reservations;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesService;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Models\SellerOrderLine;
use App\Modules\SellerOrders\Models\SellerOrderStep;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Modules\Vat\Support\VatBook;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M15.08 Online orders from the seller's side: the only place that makes
 * one or moves it on. The cart and checkout (M17) call quote() and place();
 * the panel calls the steps; how to call it is in
 * app/Modules/SellerOrders/API.md. Added by hand (batch 12).
 *
 * Every step locks the order row first and the stock after it, always in
 * that order, and looks at the state again under the lock, so two people
 * pressing two buttons at once get one result and one clear message. The
 * goods stay reserved (Reservations, M09.05) from placing until they leave
 * the store; money and stock are written only by those services and by an
 * ordinary sale (SalesService).
 */
final class SellerOrders
{
    /** Stand-in buyer for a VAT preview (never saved). */
    private const PREVIEW_PARTY = '00000000-0000-4000-8000-000000000000';

    // ------------------------------------------------------------- for M17

    /**
     * What a buyer would pay this seller now, checked like an order but
     * nothing is kept yet.
     *
     * @param  list<array{variant_id: string, qty: int}>  $lines  qty in thousandths of the row's unit
     * @param  array{district?: ?string, upazila?: ?string}  $place
     * @return array{lines: list<array<string, mixed>>, items_paisa: int, vat_paisa: int, methods: array<string, array<string, mixed>>}
     *
     * A line holds listing, variant, qty, factor, qty_base, rate_paisa,
     * amount_paisa and tier; a method what DeliveryOptions::for() gives, with
     * total_paisa (null while the place is not known).
     *
     * @throws SellerOrderException not_on_sale, qty_min, qty_step, qty_max, no_price, stock … with field "lines.<index>"
     */
    public static function quote(Business $business, array $lines, array $place = []): array
    {
        $rows = self::check($business, array_values($lines));
        $items = array_sum(array_column($rows, 'amount_paisa'));
        $vat = self::vatOnTop($business, $rows, $items);
        $methods = DeliveryOptions::for($business, array_column($rows, 'listing'), ($place['district'] ?? null) ?: null, ($place['upazila'] ?? null) ?: null, $items);

        foreach ($methods as &$method) {
            $method['total_paisa'] = $method['charge_paisa'] === null ? null : $items + $vat + $method['charge_paisa'];
        }

        return ['lines' => $rows, 'items_paisa' => $items, 'vat_paisa' => $vat, 'methods' => $methods];
    }

    /**
     * Make one seller's order. Everything is worked out again here: what is
     * on sale, prices, area, charge and stock; the goods are kept at once.
     *
     * $data: client_key (the checkout's own key, 8 to 80 characters; the same
     * key gives the same order back), method (delivery, pickup), lines (as in
     * quote()), buyer (name, mobile, district, upazila, address, note,
     * user_id), and if wanted payment_method and expected_total_paisa (what
     * the buyer saw: another total refuses the order).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws SellerOrderException
     */
    public static function place(Business $business, array $data, ?string $userId = null): SellerOrder
    {
        $key = (string) ($data['client_key'] ?? '');

        if (strlen($key) < 8 || strlen($key) > 80) {
            throw new \InvalidArgumentException('An order needs a client key of 8 to 80 characters.');
        }

        if ($found = self::byKey($business, $key)) {
            return $found;
        }

        $buyer = self::buyer($data);
        $method = (string) ($data['method'] ?? '');
        $quote = self::quote($business, (array) $data['lines'], $buyer);
        $way = $quote['methods'][$method] ?? null;

        if ($way === null) {
            $why = $method === SellerOrder::DELIVERY ? DeliveryOptions::whyNoDelivery($business, array_column($quote['lines'], 'listing'), $buyer['district']) : null;
            throw new SellerOrderException($why !== null ? 'no_delivery' : 'no_method', $why !== null ? ['why' => (string) __('seller_order.no_delivery.'.$why)] : [], 'method');
        }

        if (isset($data['expected_total_paisa']) && (int) $data['expected_total_paisa'] !== $way['total_paisa']) {
            throw new SellerOrderException(SellerOrderException::TOTAL_CHANGED, ['total' => Money::show($way['total_paisa'])]);
        }

        try {
            return DB::transaction(function () use ($business, $data, $userId, $key, $buyer, $method, $quote, $way) {
                $order = new SellerOrder;
                $order->id = (string) Str::uuid7();
                $order->forceFill([
                    'business_id' => $business->getKey(),
                    'number' => self::nextNumber(),
                    'client_key' => $key,
                    'buyer_user_id' => $buyer['user_id'],
                    'method' => $method,
                    'payment_method' => self::paymentMethod($data),
                    'buyer_name' => $buyer['name'],
                    'buyer_mobile' => $buyer['mobile'],
                    'buyer_district' => $buyer['district'],
                    'buyer_upazila' => $buyer['upazila'],
                    'buyer_address' => $buyer['address'],
                    'buyer_note' => $buyer['note'],
                    'tier' => $way['tier'] ?? null,
                    'items_paisa' => $quote['items_paisa'],
                    'vat_paisa' => $quote['vat_paisa'],
                    'delivery_paisa' => $way['charge_paisa'],
                    'total_paisa' => $way['total_paisa'],
                    'free_by' => $way['free_by'] ?? null,
                    'pickup_info' => $method === SellerOrder::PICKUP ? array_intersect_key($way, array_flip(['place', 'days', 'opens', 'closes', 'note'])) : null,
                    'ready_hours' => $way['ready_hours'],
                    'hold_key' => 'so-'.$order->id.'-1',
                    'placed_at' => now(),
                ])->save();

                foreach ($quote['lines'] as $i => $row) {
                    (new SellerOrderLine)->forceFill([
                        'business_id' => $business->getKey(),
                        'seller_order_id' => $order->id,
                        'line_no' => $i + 1,
                        'online_listing_id' => $row['listing']->id,
                        'online_listing_variant_id' => $row['variant']->id,
                        'item_id' => $row['variant']->item_id,
                        'unit_id' => $row['variant']->unit_id,
                        'stock_location_id' => $row['listing']->stock_location_id,
                        'name' => $row['listing']->name,
                        'label' => filled($row['variant']->label) ? $row['variant']->label : null,
                        'unit_label' => (string) $row['variant']->unit?->name_bn,
                        'qty' => Num::format($row['qty'], 3),
                        'factor' => Num::format($row['factor'], 6),
                        'qty_base' => Num::format($row['qty_base'], 3),
                        'rate_paisa' => $row['rate_paisa'],
                        'amount_paisa' => $row['amount_paisa'],
                    ])->save();
                }

                self::keepGoods($business, $order, $userId);
                self::step($order, 'placed', null, 'buyer', $userId);
                Audit::record('commerce.seller.order.placed', $order,
                    summary: __('seller_order.audit.placed', ['number' => $order->number], 'bn'), business: $business);
                DB::afterCommit(fn () => OrderNotices::placed($order));

                return $order;
            });
        } catch (UniqueConstraintViolationException $e) {
            // The same checkout sent twice at the same moment: the first one is the order.
            return self::byKey($business, $key) ?? throw $e;
        }
    }

    /**
     * The order a buyer asks about on the public page: only with its number
     * and the mobile it was made with, or null.
     */
    public static function track(string $number, string $mobile): ?SellerOrder
    {
        $number = mb_strtoupper(preg_replace('/\s+/', '', (string) BanglaInput::digits($number)));
        $mobile = (string) BanglaInput::mobile($mobile);

        if ($number === '' || $mobile === '') {
            return null;
        }

        return SellerOrder::query()->withoutGlobalScope('business')->where('number', $number)->where('buyer_mobile', $mobile)
            ->with(['lines.unit', 'steps', 'business'])->first();
    }

    // ----------------------------------------------------- the seller's steps

    /** The seller will send it: the time to get it ready starts now. */
    public static function accept(Business $business, SellerOrder $order, ?string $userId): SellerOrder
    {
        return self::move($business, $order, [SellerOrder::NEW], function (SellerOrder $row) use ($business, $userId) {
            self::mustBeKept($business, $row);
            $row->forceFill(['state' => SellerOrder::ACCEPTED, 'accepted_at' => now(), 'ready_by' => now()->addHours((int) $row->ready_hours)])->save();
            self::done($business, $row, 'accepted', SellerOrder::NEW, 'seller', $userId);
        });
    }

    /** The goods are in the packet with the slip. */
    public static function pack(Business $business, SellerOrder $order, ?string $userId): SellerOrder
    {
        return self::move($business, $order, [SellerOrder::ACCEPTED], function (SellerOrder $row) use ($business, $userId) {
            self::mustBeKept($business, $row);
            $row->forceFill(['state' => SellerOrder::PACKED, 'packed_at' => now()])->save();
            self::done($business, $row, 'packed', SellerOrder::ACCEPTED, 'seller', $userId);
        });
    }

    /**
     * With the seller's own man, a courier or somebody else: the goods move
     * to "on the way" (OnTheWay::send), still the seller's and not sold.
     * What happens at the door (OTP, delivered, not taken) is M19.02: it
     * calls OnTheWay::deliver() or bringBack() with $order->stockSource().
     *
     * @param  array{carrier_kind: string, carrier_name?: ?string, carrier_mobile?: ?string, tracking_no?: ?string}  $carrier
     */
    public static function handOver(Business $business, SellerOrder $order, array $carrier, ?string $userId): SellerOrder
    {
        return self::move($business, $order, [SellerOrder::PACKED], function (SellerOrder $row) use ($business, $carrier, $userId) {
            self::mustBe($row, SellerOrder::DELIVERY);
            self::mustBeKept($business, $row);
            OnTheWay::send($business, $row->stockSource(), $userId);

            $row->forceFill([
                'state' => SellerOrder::HANDED_OVER,
                'left_at' => now(),
                'carrier_kind' => $carrier['carrier_kind'],
                'carrier_name' => ($carrier['carrier_name'] ?? null) ?: null,
                'carrier_mobile' => ($carrier['carrier_mobile'] ?? null) ?: null,
                'tracking_no' => ($carrier['tracking_no'] ?? null) ?: null,
            ])->save();
            self::countSold($row);
            self::done($business, $row, 'handed_over', SellerOrder::PACKED, 'seller', $userId);
        });
    }

    /**
     * The buyer came, paid and took it: an ordinary sale out of the stores
     * the goods were kept in, with the order's own prices.
     *
     * @param  string  $accountId  the cash or bank account the money went into
     */
    public static function pickedUp(Business $business, SellerOrder $order, string $accountId, ?string $userId): SellerOrder
    {
        return self::move($business, $order, [SellerOrder::PACKED], function (SellerOrder $row) use ($business, $accountId, $userId) {
            self::mustBe($row, SellerOrder::PICKUP);
            self::mustBeKept($business, $row);
            $sale = self::saleInput($business, $row);
            $sale['payments'] = [['account_id' => $accountId, 'amount' => Money::toTaka((int) $row->total_paisa)]];

            /** @var Voucher $voucher */
            $voucher = Reservations::handOver($business, $row->stockSource(), fn () => SalesService::createSale($business, $sale, $userId)[0], $userId);

            $row->forceFill(['state' => SellerOrder::PICKED_UP, 'left_at' => now(), 'closed_at' => now(), 'sale_voucher_id' => $voucher->getKey()])->save();
            self::countSold($row);
            self::done($business, $row, 'picked_up', SellerOrder::PACKED, 'seller', $userId);
        });
    }

    /** The seller cannot take a new order. The reason is shown to the buyer. */
    public static function refuse(Business $business, SellerOrder $order, string $reason, ?string $userId): SellerOrder
    {
        return self::close($business, $order, [SellerOrder::NEW], SellerOrder::REFUSED, $reason, 'seller', $userId);
    }

    /**
     * Called off before the goods left. The seller cancels one already
     * accepted (a new one is refused); the buyer (M17) and the system
     * (M17.07: no answer in time) also a new one.
     *
     * @param  string  $side  seller, buyer or system
     */
    public static function cancel(Business $business, SellerOrder $order, string $reason, ?string $userId, string $side = 'seller'): SellerOrder
    {
        $from = $side === 'seller' ? [SellerOrder::ACCEPTED, SellerOrder::PACKED] : SellerOrder::OPEN;

        return self::close($business, $order, $from, SellerOrder::CANCELLED, $reason, $side, $userId);
    }

    /**
     * Goods let go by hand on the stock page are kept again, when the store
     * still has them; else the seller cancels the order.
     */
    public static function keepAgain(Business $business, SellerOrder $order, ?string $userId): SellerOrder
    {
        return self::move($business, $order, SellerOrder::OPEN, function (SellerOrder $row) use ($business, $userId) {
            if (self::letGo($business, $row)->isEmpty()) {
                return;
            }

            Reservations::release($business, $row->stockSource(), (string) __('seller_order.kept_again', [], 'bn'), $userId);
            $row->forceFill(['hold_key' => 'so-'.$row->getKey().'-'.((int) Str::afterLast((string) $row->hold_key, '-') + 1)])->save();
            self::keepGoods($business, $row, $userId);
            self::done($business, $row, 'kept_again', $row->state, 'seller', $userId);
        });
    }

    // ------------------------------------------------------- for the pages

    /** The open reservations of an order by its line number. @return Collection<int, StockReservation> */
    public static function kept(Business $business, SellerOrder $order): Collection
    {
        return StockReservation::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('client_key', (string) $order->hold_key)->open()->with(['item.baseUnit', 'item.packUnit'])->get()->keyBy('line_no');
    }

    /** Lines whose goods are no longer kept for this open order. @return Collection<int, SellerOrderLine> */
    public static function letGo(Business $business, SellerOrder $order, ?Collection $kept = null): Collection
    {
        $kept ??= self::kept($business, $order);

        return $order->lines->filter(function (SellerOrderLine $line) use ($kept) {
            $row = $kept->get($line->line_no);

            return $row === null || $row->status !== StockReservation::CONFIRMED || $row->qty() !== Num::parse((string) $line->qty_base, Num::QTY);
        })->values();
    }

    // -------------------------------------------------------------- inside

    /** Under the order's lock, only from the given states. @param list<string> $from */
    private static function move(Business $business, SellerOrder $order, array $from, Closure $do): SellerOrder
    {
        return DB::transaction(function () use ($business, $order, $from, $do) {
            $row = SellerOrder::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())
                ->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($row->state, $from, true)) {
                throw new SellerOrderException(SellerOrderException::STATE, ['number' => $row->number, 'state' => $row->stateLabel()]);
            }

            $do($row);

            return $row->refresh();
        });
    }

    /** @param list<string> $from */
    private static function close(Business $business, SellerOrder $order, array $from, string $to, string $reason, string $side, ?string $userId): SellerOrder
    {
        return self::move($business, $order, $from, function (SellerOrder $row) use ($business, $to, $reason, $side, $userId) {
            $was = $row->state;
            $reason = mb_substr(trim($reason), 0, 300);
            Reservations::release($business, $row->stockSource(), $reason, $userId);
            $row->forceFill(['state' => $to, 'closed_at' => now(), 'close_reason' => $reason, 'closed_by' => $side])->save();
            self::done($business, $row, $to, $was, $side, $userId, $reason);

            if ($side === 'buyer') {
                DB::afterCommit(fn () => OrderNotices::cancelledByBuyer($row));
            }
        });
    }

    private static function done(Business $business, SellerOrder $order, string $action, string $from, string $side, ?string $userId, ?string $note = null): void
    {
        self::step($order, $action, $from, $side, $userId, $note);
        Audit::record('commerce.seller.order.'.$action, $order,
            summary: __('seller_order.audit.'.$action, ['number' => $order->number], 'bn'),
            changes: $from === $order->state ? [] : ['state' => [$from, $order->state]],
            meta: array_filter(['reason' => $note, 'side' => $side === 'seller' ? null : $side]), business: $business);
    }

    private static function step(SellerOrder $order, string $action, ?string $from, string $side, ?string $userId, ?string $note = null): void
    {
        (new SellerOrderStep)->forceFill([
            'business_id' => $order->business_id,
            'seller_order_id' => $order->getKey(),
            'action' => $action,
            'from_state' => $from,
            'to_state' => $order->state,
            'side' => $side,
            'user_id' => $userId,
            'note' => $note,
        ])->save();
    }

    private static function mustBe(SellerOrder $order, string $method): void
    {
        if ($order->method !== $method) {
            throw new SellerOrderException('wrong_method.'.$order->method, ['number' => $order->number]);
        }
    }

    private static function mustBeKept(Business $business, SellerOrder $order): void
    {
        $gone = self::letGo($business, $order);

        if ($gone->isNotEmpty()) {
            throw new SellerOrderException(SellerOrderException::LET_GO, ['items' => $gone->map(fn ($l) => $l->title())->implode(', ')]);
        }
    }

    /** All its goods or none, for as long as the order is open. */
    private static function keepGoods(Business $business, SellerOrder $order, ?string $userId): void
    {
        $lines = $order->lines()->get();

        try {
            Reservations::hold($business, $lines->map(fn (SellerOrderLine $l) => [
                'item' => (string) $l->item_id,
                'store' => (string) $l->stock_location_id,
                'qty_base' => Num::parse((string) $l->qty_base, Num::QTY),
            ])->all(), $order->stockSource(), (string) $order->hold_key, userId: $userId);
            Reservations::confirm($business, (string) $order->hold_key);
        } catch (OnlineStockException $e) {
            $line = $e->rowKey === null ? null : $lines->get((int) $e->rowKey);

            throw new SellerOrderException(SellerOrderException::STOCK, ['item' => (string) $line?->title()], 'lines.'.(int) $e->rowKey);
        }
    }

    /** One more buyer for each product, counted when the goods leave the shop. */
    private static function countSold(SellerOrder $order): void
    {
        OnlineListing::query()->withoutGlobalScope('business')->whereKey($order->lines()->pluck('online_listing_id')->unique()->values()->all())
            ->toBase()->increment('sold_count');
    }

    /** @return array<string, mixed> SalesService::createSale input without the money */
    private static function saleInput(Business $business, SellerOrder $order): array
    {
        $today = Carbon::now('Asia/Dhaka')->toDateString();
        $items = [];

        foreach ($order->lines()->with('item')->get() as $line) {
            if (ItemUnits::factor($line->item, $business, (string) $line->unit_id, $today) !== Num::parse((string) $line->factor, Num::FACTOR)) {
                throw new SellerOrderException('unit_changed', ['item' => $line->title()]);
            }

            $items[] = [
                'item_id' => (string) $line->item_id,
                'stock_location_id' => (string) $line->stock_location_id,
                'unit_id' => (string) $line->unit_id,
                'qty' => (string) $line->qty,
                'rate' => Money::toTaka((int) $line->rate_paisa),
            ];
        }

        $input = [
            'voucher_date' => $today,
            'items' => $items,
            'notes' => __('seller_order.sale_note', ['number' => $order->number, 'buyer' => $order->buyer_name], 'bn'),
            'extra_meta' => ['seller_order' => ['id' => (string) $order->getKey(), 'number' => (string) $order->number, 'buyer_name' => (string) $order->buyer_name]],
        ];

        // The buyer pays what the order said: a VAT setting changed since then must not change the bill.
        $total = (int) SaleBuilder::build($business, [...$input, 'party_id' => self::PREVIEW_PARTY])['totals']['total'];

        if ($total !== (int) $order->total_paisa) {
            throw new SellerOrderException('sale_differs', ['order' => Money::show((int) $order->total_paisa), 'sale' => Money::show($total)]);
        }

        return $input;
    }

    /**
     * Every line of a wanted order, or the first thing wrong with it.
     *
     * @param  list<array{variant_id: string, qty: int}>  $lines
     * @return list<array<string, mixed>>
     */
    private static function check(Business $business, array $lines): array
    {
        $max = (int) SellerOrderSettings::get('max_lines');

        if ($lines === [] || count($lines) > $max) {
            throw new SellerOrderException($lines === [] ? 'no_lines' : 'too_many_lines', ['max' => $max], 'lines');
        }

        $ids = array_map(fn ($l) => (string) ($l['variant_id'] ?? ''), $lines);
        $slugs = OnlineListing::query()->withoutGlobalScope('business')->join('online_listing_variants as v', 'v.online_listing_id', '=', 'online_listings.id')
            ->where('v.business_id', $business->getKey())->whereIn('v.id', array_values(array_filter($ids, Str::isUuid(...))))
            ->pluck('online_listings.slug', 'v.id');
        $listings = [];
        $left = [];
        $out = [];

        foreach ($lines as $i => $line) {
            $slug = $slugs[$ids[$i]] ?? null;
            /** @var OnlineListing|null $listing */
            $listing = $slug === null ? null : ($listings[$slug] ??= PublicListings::find($slug));
            /** @var OnlineListingVariant|null $variant */
            $variant = $listing?->variants->first(fn ($v) => (string) $v->id === $ids[$i]);

            if ($variant === null) {
                throw new SellerOrderException('not_on_sale', [], 'lines.'.$i);
            }

            $name = $listing->title().(filled($variant->label) ? ' ('.$variant->label.')' : '');
            $quote = ListingPrices::quote($business, $variant, (int) $line['qty']);

            if ($quote['error'] !== null || $quote['amount_paisa'] < 1) {
                throw new SellerOrderException(match ($quote['error']) {
                    'min', 'step', 'max' => 'qty_'.$quote['error'],
                    default => 'no_price',
                }, ['item' => $name] + $quote['values'], 'lines.'.$i);
            }

            // Two rows may sell the same product in two units: what one takes the other cannot.
            $have = $left[$ids[$i]] ??= ListingStock::orderable($business, $listing, $variant);

            if ($quote['qty'] > $have) {
                throw new SellerOrderException(SellerOrderException::STOCK, ['item' => $name], 'lines.'.$i);
            }

            $left[$ids[$i]] -= $quote['qty'];
            $out[] = [
                'listing' => $listing,
                'variant' => $variant,
                'qty' => $quote['qty'],
                'factor' => (int) ItemUnits::factor($variant->item, $business, (string) $variant->unit_id),
                'qty_base' => ListingStock::toBase($business, $variant, $quote['qty']),
                'rate_paisa' => $quote['rate_paisa'],
                'amount_paisa' => $quote['amount_paisa'],
                'tier' => $quote['tier'],
            ];
        }

        return $out;
    }

    /**
     * VAT a seller adds on top of their prices (M13.18, prices typed without
     * VAT), as the sale will count it: the buyer must see it before ordering.
     */
    private static function vatOnTop(Business $business, array $rows, int $items): int
    {
        if (! VatBook::enabled($business) || VatBook::inclusive($business)) {
            return 0;
        }

        $built = SaleBuilder::build($business, [
            'voucher_date' => Carbon::now('Asia/Dhaka')->toDateString(),
            'party_id' => self::PREVIEW_PARTY,
            'items' => array_map(fn ($r) => [
                'item_id' => (string) $r['variant']->item_id,
                'stock_location_id' => (string) $r['listing']->stock_location_id,
                'unit_id' => (string) $r['variant']->unit_id,
                'qty' => Num::format($r['qty'], 3),
                'rate' => Money::toTaka($r['rate_paisa']),
            ], $rows),
        ]);

        return max(0, (int) $built['totals']['total'] - $items);
    }

    /** @return array{name: string, mobile: string, district: ?string, upazila: ?string, address: ?string, note: ?string, user_id: ?string} */
    private static function buyer(array $data): array
    {
        $in = (array) ($data['buyer'] ?? []);
        $text = fn (string $key, int $max) => mb_substr(trim((string) ($in[$key] ?? '')), 0, $max) ?: null;
        $buyer = [
            'name' => $text('name', 100),
            'mobile' => (string) BanglaInput::mobile((string) ($in['mobile'] ?? '')),
            'district' => $text('district', 30),
            'upazila' => $text('upazila', 100),
            'address' => $text('address', 300),
            'note' => $text('note', 500),
            'user_id' => ($in['user_id'] ?? null) ?: null,
        ];

        if ($buyer['name'] === null) {
            throw new SellerOrderException('buyer_name', field: 'name');
        }

        if (! preg_match('/^\+8801[3-9]\d{8}$/', $buyer['mobile'])) {
            throw new SellerOrderException('buyer_mobile', field: 'mobile');
        }

        if (($data['method'] ?? null) === SellerOrder::DELIVERY && ($buyer['district'] === null || $buyer['address'] === null)) {
            throw new SellerOrderException('buyer_place', field: $buyer['district'] === null ? 'district' : 'address');
        }

        return $buyer;
    }

    private static function paymentMethod(array $data): string
    {
        $method = (string) ($data['payment_method'] ?? 'cod');

        if (! in_array($method, (array) SellerOrderSettings::get('payment_methods'), true)) {
            throw new SellerOrderException('payment_method', field: 'payment_method');
        }

        return $method;
    }

    private static function byKey(Business $business, string $key): ?SellerOrder
    {
        return SellerOrder::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('client_key', $key)->first();
    }

    /** SO-26-000001, one series for all of HisabDali; only one order at a time takes a number. */
    private static function nextNumber(): string
    {
        $stem = SellerOrderSettings::get('number_prefix').'-'.Carbon::now('Asia/Dhaka')->format('y').'-';

        if (DB::getDriverName() === 'pgsql') {
            DB::select("SELECT pg_advisory_xact_lock(hashtext('seller_orders.number'))");
        }

        $last = DB::table('seller_orders')->where('number', 'like', $stem.'%')
            ->orderByRaw('length(number) desc')->orderByDesc('number')->value('number');

        return $stem.str_pad((string) ((int) substr((string) $last, strlen($stem)) + 1), (int) SellerOrderSettings::get('number_pad'), '0', STR_PAD_LEFT);
    }
}
