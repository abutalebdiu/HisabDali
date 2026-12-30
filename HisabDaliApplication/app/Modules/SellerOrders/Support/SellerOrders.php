<?php

namespace App\Modules\SellerOrders\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Agents\Support\AgentJobs;
use App\Modules\BuyerEntries\Support\BuyerEntries;
use App\Modules\Cod\Support\CodRecords;
use App\Modules\Commission\Support\CommissionRules;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\Coupons\Support\CouponUses;
use App\Modules\Couriers\Support\Parcels;
use App\Modules\Delivery\Support\DeliveryClasses;
use App\Modules\Delivery\Support\DoorCodes;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\ChartTemplates;
use App\Modules\Ledger\Support\Money;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Models\OnlineListingVariant;
use App\Modules\Listings\Support\ListingPrices;
use App\Modules\Listings\Support\ListingStock;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\OnlineStock\Models\StockOnWay;
use App\Modules\OnlineStock\Models\StockReservation;
use App\Modules\OnlineStock\Support\OnlineStockException;
use App\Modules\OnlineStock\Support\OnTheWay;
use App\Modules\OnlineStock\Support\Reservations;
use App\Modules\OnlinePayments\Support\Gateways;
use App\Modules\OnlinePayments\Support\Holds;
use App\Modules\OrderChanges\Support\OrderChanges;
use App\Modules\Parties\Models\Party;
use App\Modules\PriceOffers\Support\Deals;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesService;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Models\SellerOrderLine;
use App\Modules\SellerOrders\Models\SellerOrderStep;
use App\Modules\Settings\ShopRules;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Modules\Vat\Support\VatBook;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Numbering\Highest;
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
     * @param  list<array{variant_id: string, qty: int, rate_paisa?: ?int}>  $lines  qty in thousandths of the row's unit; rate_paisa an agreed price (M16.05); coupon_off_paisa what a coupon takes off one unit (M21.01)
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
        $vat = self::vatOnTop($business, array_map(fn ($r) => [
            (string) $r['variant']->item_id, (string) $r['listing']->stock_location_id, (string) $r['variant']->unit_id, $r['qty'], $r['rate_paisa'],
        ], $rows), $items);
        $methods = DeliveryOptions::for($business, array_column($rows, 'listing'), ($place['district'] ?? null) ?: null, ($place['upazila'] ?? null) ?: null, $items, array_sum(array_column($rows, 'milli_kg')));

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
     * user_id), and if wanted payment_method, expected_total_paisa (what the
     * buyer saw: another total refuses the order) and shop_order_id (the
     * buyer's whole order, M17.01).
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
                $online = self::paymentMethod($data) !== Gateways::COD;
                $order->forceFill([
                    'business_id' => $business->getKey(),
                    'shop_order_id' => ($data['shop_order_id'] ?? null) ?: null,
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
                    'heavy_paisa' => $way['heavy_paisa'] ?? 0,
                    'total_paisa' => $way['total_paisa'],
                    'free_by' => $way['free_by'] ?? null,
                    'pickup_info' => $method === SellerOrder::PICKUP ? array_intersect_key($way, array_flip(['place', 'days', 'opens', 'closes', 'note'])) : null,
                    'ready_hours' => $way['ready_hours'],
                    'hold_key' => 'so-'.$order->id.'-1',
                    'placed_at' => now(),
                ] + ($online ? ['state' => SellerOrder::UNPAID, 'pay_by' => now()->addMinutes((int) ShopRules::get('unpaid_minutes'))] : self::limits($way['tier'] ?? null)))->save();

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
                        // What was ordered, whatever is packed or taken later (M17.08), and today's commission (M18.02).
                        'ordered_qty' => Num::format($row['qty'], 3),
                        'ordered_rate_paisa' => $row['rate_paisa'],
                        // The usual price, the seller's offer and the coupon (M21.01, M21.02).
                        'before_paisa' => $row['before_paisa'],
                        'shop_offer_id' => $row['offer_id'],
                        'coupon_off_paisa' => $row['coupon_off_paisa'],
                        'commission_bp' => CommissionRules::percentFor($business, $row['listing']->category_id),
                        'return_rule' => $row['listing']->return_rule,
                    ])->save();
                }

                self::keepGoods($business, $order, $userId);
                self::step($order, 'placed', null, 'buyer', $userId);
                Audit::record('commerce.seller.order.placed', $order,
                    summary: __('seller_order.audit.placed', ['number' => $order->number], 'bn'), business: $business);

                // One to be paid online is the seller's only when its money is there (M18.03).
                if (! $online) {
                    DB::afterCommit(fn () => OrderNotices::placed($order));
                }

                return $order;
            });
        } catch (UniqueConstraintViolationException $e) {
            // The same checkout sent twice at the same moment: the first one is the order.
            return self::byKey($business, $key) ?? throw $e;
        }
    }

    /**
     * What a buyer asks about on the public page: one seller's order by its
     * own number, or every part of the whole order (HD-…, M17.02); only
     * with the mobile it was made with, else empty.
     *
     * @return Collection<int, SellerOrder>
     */
    public static function track(string $number, string $mobile): Collection
    {
        $number = mb_strtoupper(preg_replace('/\s+/', '', (string) BanglaInput::digits($number)));
        $mobile = (string) BanglaInput::mobile($mobile);

        if ($number === '' || $mobile === '') {
            return collect();
        }

        return SellerOrder::query()->withoutGlobalScope('business')->where('buyer_mobile', $mobile)
            ->where(fn ($q) => $q->where('number', $number)->orWhereHas('shopOrder', fn ($o) => $o->where('number', $number)))
            ->with(['lines.unit', 'steps', 'business'])->orderBy('number')->get();
    }

    // --------------------------------------------------- paid online (M18.03)

    /**
     * The payment provider has the money: now the seller sees the order and
     * its time starts.
     *
     * @internal only OnlinePayments, inside its transaction and after Holds::make()
     */
    public static function paidOnline(Business $business, SellerOrder $order): SellerOrder
    {
        return self::move($business, $order, [SellerOrder::UNPAID], function (SellerOrder $row) use ($business) {
            $row->forceFill(['state' => SellerOrder::NEW, 'payment_state' => SellerOrder::PAID, 'paid_at' => now(), 'pay_by' => null] + self::limits($row->tier))->save();
            self::done($business, $row, 'paid_online', SellerOrder::UNPAID, 'buyer', $row->buyer_user_id);
            DB::afterCommit(function () use ($row) {
                OrderNotices::placed($row);
                OrderNotices::toBuyer($row, 'paid_online');
            });
        });
    }

    /** The seller's answer and the delivery are counted from now (M17.07); a pickup gets its real limit when it is packed. @return array<string, mixed> */
    private static function limits(?string $tier): array
    {
        return [
            'answer_by' => ($hours = (int) ShopRules::get('cancel_hours')) > 0 ? now()->addHours($hours) : null,
            // At the door in the seller's own district sooner than far away.
            'deliver_by' => now()->addDays((int) ShopRules::get(in_array($tier ?? 'district', ['upazila', 'district'], true) ? 'near_days' : 'far_days')),
        ];
    }

    // ----------------------------------------------------- the seller's steps

    /** The seller will send it: the time to get it ready starts now. */
    public static function accept(Business $business, SellerOrder $order, ?string $userId): SellerOrder
    {
        return self::move($business, $order, [SellerOrder::NEW], function (SellerOrder $row) use ($business, $userId) {
            self::mustBeKept($business, $row);
            $row->forceFill(['state' => SellerOrder::ACCEPTED, 'accepted_at' => now(), 'ready_by' => now()->addHours((int) $row->ready_hours)])->save();
            self::done($business, $row, 'accepted', SellerOrder::NEW, 'seller', $userId);
            DB::afterCommit(fn () => OrderNotices::toBuyer($row, 'accepted'));
        });
    }

    /** The goods are in the packet with the slip. */
    public static function pack(Business $business, SellerOrder $order, ?string $userId): SellerOrder
    {
        return self::move($business, $order, [SellerOrder::ACCEPTED], function (SellerOrder $row) use ($business, $userId) {
            self::mustBeKept($business, $row);
            OrderChanges::mustBeAnswered($row);
            $row->forceFill(['state' => SellerOrder::PACKED, 'packed_at' => now()]
                + ($row->isPickup() ? ['deliver_by' => now()->addDays((int) ShopRules::get('pickup_days')), 'late_told_at' => null] : []))->save();
            self::done($business, $row, 'packed', SellerOrder::ACCEPTED, 'seller', $userId);

            if ($row->isPickup()) {
                DoorCodes::make($row);
                DB::afterCommit(fn () => OrderNotices::toBuyer($row, 'ready'));
            }
        });
    }

    /**
     * With the seller's own man, a courier or somebody else: the goods move
     * to "on the way" (OnTheWay::send), still the seller's and not sold
     * until delivered() or cameBack().
     *
     * @param  array{carrier_kind: string, carrier_name?: ?string, carrier_mobile?: ?string, tracking_no?: ?string}  $carrier
     */
    public static function handOver(Business $business, SellerOrder $order, array $carrier, ?string $userId): SellerOrder
    {
        return self::move($business, $order, [SellerOrder::PACKED], function (SellerOrder $row) use ($business, $carrier, $userId) {
            self::mustBe($row, SellerOrder::DELIVERY);
            self::mustBeKept($business, $row);
            OrderChanges::mustBeAnswered($row);
            DeliveryClasses::mustAllow($row, (string) $carrier['carrier_kind']);
            OnTheWay::send($business, $row->stockSource(), $userId);

            $row->forceFill([
                'state' => SellerOrder::HANDED_OVER,
                'left_at' => now(),
                'carrier_kind' => $carrier['carrier_kind'],
                'carrier_name' => ($carrier['carrier_name'] ?? null) ?: null,
                'carrier_mobile' => ($carrier['carrier_mobile'] ?? null) ?: null,
                'tracking_no' => ($carrier['tracking_no'] ?? null) ?: null,
            ])->save();
            self::done($business, $row, 'handed_over', SellerOrder::PACKED, 'seller', $userId);
            $row->isOnline() || CodRecords::sent($row, $userId);
            DoorCodes::make($row);
            DB::afterCommit(fn () => OrderNotices::toBuyer($row, 'handed_over'));
        });
    }

    /**
     * The buyer came, paid and took it: an ordinary sale out of the stores
     * the goods were kept in, with the order's own prices.
     *
     * @param  string|null  $accountId  the cash or bank account the money went into; for an order paid online it does not matter
     * @param  array{took?: array<string, int>, rates?: array<string, int>, proof?: array{code?: ?string, why?: ?string}}  $door  as for delivered()
     */
    public static function pickedUp(Business $business, SellerOrder $order, ?string $accountId, ?string $userId, array $door = []): SellerOrder
    {
        DoorCodes::check($order, $door['proof'] ?? null, $userId);

        return self::move($business, $order, [SellerOrder::PACKED], function (SellerOrder $row) use ($business, $accountId, $userId, $door) {
            self::mustBe($row, SellerOrder::PICKUP);
            self::mustBeKept($business, $row);
            OrderChanges::mustBeAnswered($row);
            DoorCodes::close($row, $door['proof'] ?? null, $userId);

            if (($real = self::real($row, $door)) !== []) {
                self::change($business, $row, $real, $userId);
            }

            $accountId = self::account($business, $row, $accountId) ?? throw new SellerOrderException('no_account', field: 'account_id');
            $sale = self::saleInput($business, $row);
            $sale['payments'] = [['account_id' => $accountId, 'amount' => Money::toTaka((int) $row->total_paisa)]];

            /** @var Voucher $voucher */
            $voucher = Reservations::handOver($business, $row->stockSource(), fn () => SalesService::createSale($business, $sale, $userId)[0], $userId);

            $row->forceFill([
                'state' => SellerOrder::PICKED_UP, 'left_at' => now(), 'delivered_at' => now(), 'closed_at' => now(), 'sale_voucher_id' => $voucher->getKey(),
                'payment_state' => SellerOrder::PAID, 'paid_at' => $row->paid_at ?? now(),
            ])->save();
            self::countSold($row);
            self::done($business, $row, 'picked_up', SellerOrder::PACKED, 'seller', $userId);
            $row->isOnline() ? Holds::delivered($row) : CodRecords::received($row, $accountId, $userId);
            SellerLedger::sold($row);
            CouponUses::sold($row);
            DB::afterCommit(fn () => BuyerEntries::arrived($row));
        });
    }

    /**
     * The buyer has the goods (M17.03): now they are sold, out of the
     * transit store and with the order's own prices (M17.06). With an
     * account the money came at once; without one it is still with the
     * courier or the buyer and the sale is written on the buyer's name,
     * until paid(). The delivery charge is income of its own.
     *
     * What the buyer did not take goes back to its store, and the order, the
     * sale and the money become the real ones (M17.08).
     *
     * $door, all optional: took (order line id => thousandths of its unit the
     * buyer took, 0 = none of it; left out = all), rates (order line id =>
     * the lower price of one unit agreed at the door, paisa), spoiled (order
     * line id => thousandths of what came back that cannot be sold), holder
     * (who has the money while there is no account: carrier or buyer), proof
     * (code, or why there is none; M19.02).
     *
     * @param  string|null  $accountId  the cash or bank account the whole total went into, or null
     * @param  array{took?: array<string, int>, rates?: array<string, int>, spoiled?: array<string, int>, holder?: ?string, proof?: array{code?: ?string, why?: ?string}}  $door
     */
    public static function delivered(Business $business, SellerOrder $order, ?string $accountId, ?string $userId, array $door = []): SellerOrder
    {
        DoorCodes::check($order, $door['proof'] ?? null, $userId);

        return self::move($business, $order, [SellerOrder::HANDED_OVER], function (SellerOrder $row) use ($business, $accountId, $userId, $door) {
            DoorCodes::close($row, $door['proof'] ?? null, $userId);
            $real = self::real($row, $door);

            if ($real !== []) {
                // The goods are in the transit store, not kept in their own any more: only the figures change here.
                self::figures($business, $row, $real);
                self::step($row, 'changed', $row->state, 'seller', $userId);
            }

            $accountId = self::account($business, $row, $accountId);
            $goods = (int) $row->total_paisa - (int) $row->delivery_paisa;
            [$took, $bad] = self::waysOf($row, $door['spoiled'] ?? []);

            $sale = OnTheWay::deliver($business, $row->stockSource(), function ($ways, $transit) use ($business, $row, $accountId, $userId, $goods) {
                $input = self::saleInput($business, $row, (string) $transit->getKey());

                if ($accountId !== null) {
                    $input['payments'] = [['account_id' => $accountId, 'amount' => Money::toTaka($goods)]];
                } else {
                    $input += self::buyerParty($business, $row);
                }

                return SalesService::createSale($business, $input, $userId)[0];
            }, $took, $userId, $bad);

            $row->forceFill([
                'state' => SellerOrder::DELIVERED, 'delivered_at' => now(), 'closed_at' => now(), 'sale_voucher_id' => $sale->getKey(),
                'delivery_voucher_id' => self::deliveryIncome($business, $row, $sale, $accountId, $userId)?->getKey(),
            ] + ($accountId === null ? [] : ['payment_state' => SellerOrder::PAID, 'paid_at' => $row->paid_at ?? now()]))->save();
            self::countSold($row);
            self::done($business, $row, 'delivered', SellerOrder::HANDED_OVER, 'seller', $userId);
            match (true) {
                $row->isOnline() => Holds::delivered($row),
                $accountId === null => CodRecords::collected($row, $door['holder'] ?? null, $userId),
                default => CodRecords::received($row, $accountId, $userId),
            };
            SellerLedger::sold($row);
            CouponUses::sold($row);
            DB::afterCommit(function () use ($row) {
                OrderNotices::toBuyer($row, 'delivered');
                BuyerEntries::arrived($row);
            });
        });
    }

    /** The money of goods already delivered came in: a collection against the sale (M17.03, the payment apart from the delivery). */
    public static function paid(Business $business, SellerOrder $order, string $accountId, ?string $userId, ?string $day = null): SellerOrder
    {
        return self::move($business, $order, [SellerOrder::DELIVERED], function (SellerOrder $row) use ($business, $accountId, $userId, $day) {
            $left = self::leftToPay($business, $row);

            if ($row->isPaid() || $left < 1) {
                throw new SellerOrderException('paid_already', ['number' => $row->number]);
            }

            $sale = $row->sale;
            $voucher = SalesService::createCollection($business, [
                'party_id' => (string) $sale->party_id,
                'voucher_date' => $day ?? Carbon::now('Asia/Dhaka')->toDateString(),
                'payments' => [['account_id' => $accountId, 'amount' => Money::toTaka($left)]],
                // This order's sale only, never the buyer's older dues; what is over it is the delivery charge.
                'allocations' => [(string) $sale->getKey() => Money::toTaka(max(0, min($left, $left - (int) $row->delivery_paisa)))],
                'notes' => __('seller_order.payment_note', ['number' => $row->number], 'bn'),
            ], $userId);
            $row->forceFill(['payment_state' => SellerOrder::PAID, 'paid_at' => now(), 'payment_voucher_id' => $voucher->getKey()])->save();
            self::done($business, $row, 'paid', $row->state, 'seller', $userId);
            CodRecords::received($row, $accountId, $userId, $left);
        });
    }

    /** The money of paid() was written by mistake (M18.07, batch 16): its voucher is reversed and the carrier has the money again. */
    public static function unpaid(Business $business, SellerOrder $order, string $reason, ?string $userId): SellerOrder
    {
        return self::move($business, $order, [SellerOrder::DELIVERED], function (SellerOrder $row) use ($business, $reason, $userId) {
            $voucher = $row->payment ?? throw new SellerOrderException(SellerOrderException::STATE, ['number' => $row->number, 'state' => $row->stateLabel()]);
            $voucher->isReversed() || SalesService::reverseCollection($voucher, $reason, $userId);
            $row->forceFill(['payment_state' => SellerOrder::DUE, 'paid_at' => null, 'payment_voucher_id' => null])->save();
            self::done($business, $row, 'unpaid', $row->state, 'seller', $userId, $reason);
            CodRecords::takenBack($row, (int) $voucher->total_paisa, $userId);
        });
    }

    /** What the buyer still owes for a delivered order: its total less what was taken back meanwhile (M17.04) and what a courier handed over in parts (M18.07). */
    public static function leftToPay(Business $business, SellerOrder $order): int
    {
        return $order->isPaid() ? 0 : max(0, (int) $order->total_paisa - (int) Voucher::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('voucher_type', 'sale_return')->where('ref_voucher_id', $order->sale_voucher_id)->where('status', 'posted')->sum('total_paisa') - CodRecords::partOf($order));
    }

    /**
     * The buyer was not there or did not take it: the goods come back to
     * the store they left, nothing was sold.
     *
     * @param  array<string, int>  $spoiled  order line id => spoiled quantity, thousandths of the line's unit
     * @param  string  $kind  whose doing it was: buyer (did not take it), away (not there) or seller; the first two count against the number (M18.10)
     */
    public static function cameBack(Business $business, SellerOrder $order, string $reason, array $spoiled, ?string $userId, string $kind = 'seller'): SellerOrder
    {
        return self::move($business, $order, [SellerOrder::HANDED_OVER], function (SellerOrder $row) use ($business, $reason, $spoiled, $userId, $kind) {
            $reason = mb_substr(trim($reason), 0, 300);
            [, $bad] = self::waysOf($row, $spoiled, all: true);
            OnTheWay::bringBack($business, $row->stockSource(), $reason, $bad, $userId);
            $row->forceFill(['state' => SellerOrder::CAME_BACK, 'came_back_kind' => $kind, 'closed_at' => now(), 'close_reason' => $reason, 'closed_by' => 'seller'])->save();
            self::done($business, $row, 'came_back', SellerOrder::HANDED_OVER, 'seller', $userId, $reason);
            $row->isOnline() ? Holds::backToBuyer($row, 'came_back') : CodRecords::nothing($row, $userId);
            DB::afterCommit(fn () => OrderNotices::toBuyer($row, 'came_back'));
        });
    }

    /** The buyer says they have it; the seller is told and still closes the order with its money. Twice is the same as once. */
    public static function buyerGot(Business $business, SellerOrder $order, ?string $userId): SellerOrder
    {
        return self::move($business, $order, [SellerOrder::HANDED_OVER], function (SellerOrder $row) use ($business, $userId) {
            if ($row->buyer_got_at !== null) {
                return;
            }

            $row->forceFill(['buyer_got_at' => now()])->save();
            self::done($business, $row, 'buyer_got', $row->state, 'buyer', $userId);
            DB::afterCommit(fn () => OrderNotices::buyerGot($row));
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
        $from = $side === 'seller' ? [SellerOrder::ACCEPTED, SellerOrder::PACKED] : [SellerOrder::UNPAID, ...SellerOrder::OPEN];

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

    // -------------------------------------------- the real figures (M17.08)

    /**
     * Other quantities or lower prices for goods still in the store: the
     * order, what is kept for it and its money follow. OrderChanges decides
     * whether the buyer must agree first; at the counter pickedUp() calls it.
     *
     * @internal only under the order's lock (OrderChanges, pickedUp)
     *
     * @param  array<string, array{qty: int, rate_paisa: int}>  $real  order line id => the new figures
     */
    public static function change(Business $business, SellerOrder $row, array $real, ?string $userId, string $side = 'seller', ?string $note = null): void
    {
        $kept = self::kept($business, $row);
        self::figures($business, $row, $real);

        foreach ($row->lines as $line) {
            $reservation = $kept->get($line->line_no);
            $qty = Num::parse((string) $line->qty_base, Num::QTY);

            if ($reservation === null || $reservation->qty() === $qty) {
                continue;
            }

            try {
                $qty === 0 ? Reservations::releaseOne($business, $reservation, (string) __('seller_order.not_taken', [], 'bn'), $userId) : Reservations::resize($business, $reservation, $qty);
            } catch (OnlineStockException) {
                throw new SellerOrderException(SellerOrderException::STOCK, ['item' => $line->title()], 'lines.'.$line->getKey());
            }
        }

        self::done($business, $row, 'changed', $row->state, $side, $userId, $note);
    }

    /**
     * What these figures would make of the order; nothing is saved.
     *
     * @param  array<string, array{qty: int, rate_paisa: int}>  $real
     * @return array{lines: array<string, array{qty: int, qty_base: int, rate_paisa: int, amount_paisa: int}>, items_paisa: int, vat_paisa: int, total_paisa: int}
     */
    public static function figuresFor(Business $business, SellerOrder $row, array $real): array
    {
        $lines = [];
        $rows = [];

        foreach ($row->lines as $line) {
            $id = (string) $line->getKey();
            $qty = $real[$id]['qty'] ?? Num::parse((string) $line->qty, Num::QTY);
            $rate = $real[$id]['rate_paisa'] ?? (int) $line->rate_paisa;
            $lines[$id] = ['qty' => $qty, 'qty_base' => Num::toBase($qty, Num::parse((string) $line->factor, Num::FACTOR)), 'rate_paisa' => $rate, 'amount_paisa' => Num::mulDiv($rate, $qty, 1000)];

            if ($qty > 0) {
                $rows[] = [(string) $line->item_id, (string) $line->stock_location_id, (string) $line->unit_id, $qty, $rate];
            }
        }

        $items = array_sum(array_column($lines, 'amount_paisa'));

        if ($items < 1) {
            throw new SellerOrderException('nothing_left', ['number' => $row->number]);
        }

        $vat = self::vatOnTop($business, $rows, $items);
        $most = Holds::most($row);

        // More than the buyer paid online cannot be asked for any more (M18.04).
        if ($most !== null && $items + $vat + (int) $row->delivery_paisa > $most) {
            throw new SellerOrderException('online_more', ['paid' => Money::show($most)]);
        }

        return ['lines' => $lines, 'items_paisa' => $items, 'vat_paisa' => $vat, 'total_paisa' => $items + $vat + (int) $row->delivery_paisa];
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

        return $order->takenLines()->filter(function (SellerOrderLine $line) use ($kept) {
            $row = $kept->get($line->line_no);

            return $row === null || $row->status !== StockReservation::CONFIRMED || $row->qty() !== Num::parse((string) $line->qty_base, Num::QTY);
        })->values();
    }

    // -------------------------------------------------------------- inside

    /** Save new figures of the lines and the order's own sums. @param array<string, array{qty: int, rate_paisa: int}> $real */
    private static function figures(Business $business, SellerOrder $row, array $real): void
    {
        $new = self::figuresFor($business, $row, $real);

        foreach ($row->lines as $line) {
            $f = $new['lines'][(string) $line->getKey()];
            $line->forceFill(['qty' => Num::format($f['qty'], 3), 'qty_base' => Num::format($f['qty_base'], 3), 'rate_paisa' => $f['rate_paisa'], 'amount_paisa' => $f['amount_paisa']])->save();
        }

        $row->forceFill(['items_paisa' => $new['items_paisa'], 'vat_paisa' => $new['vat_paisa'], 'total_paisa' => $new['total_paisa']])->save();
    }

    /**
     * What the buyer took and paid at the door, only the lines that differ:
     * never more than was sent and never dearer than ordered.
     *
     * @return array<string, array{qty: int, rate_paisa: int}>
     */
    private static function real(SellerOrder $row, array $door): array
    {
        $out = [];

        foreach ($row->lines as $line) {
            $id = (string) $line->getKey();
            $was = Num::parse((string) $line->qty, Num::QTY);
            $qty = $door['took'][$id] ?? $was;
            $rate = $door['rates'][$id] ?? (int) $line->rate_paisa;

            if ($qty < 0 || $qty > $was) {
                throw new SellerOrderException('took_too_much', ['item' => $line->title(), 'qty' => $line->qtyText()], 'took.'.$id);
            }

            if ($rate < 1 || $rate > (int) $line->rate_paisa) {
                throw new SellerOrderException('rate_higher', ['item' => $line->title(), 'rate' => Money::show($line->rate_paisa)], 'rates.'.$id);
            }

            if ($qty !== $was || $rate !== (int) $line->rate_paisa) {
                $out[$id] = ['qty' => $qty, 'rate_paisa' => $rate];
            }
        }

        return $out;
    }

    /**
     * The order's lines as the goods on the way: what was taken and what of
     * the rest is spoiled, by row of stock_on_way, in the base unit.
     *
     * @param  array<string, int>  $spoiled  order line id => thousandths of the line's unit
     * @param  bool  $all  everything came back
     * @return array{0: array<string, int>, 1: array<string, int>}
     */
    private static function waysOf(SellerOrder $row, array $spoiled, bool $all = false): array
    {
        $lines = $row->lines()->get()->keyBy('line_no');
        $took = [];
        $bad = [];

        foreach (StockOnWay::withoutGlobalScope('business')->with('reservation')->where('source_type', $row->stockSource()['type'])->where('source_id', $row->getKey())->get() as $way) {
            $line = $lines->get($way->reservation?->line_no);

            if ($line === null) {
                continue;
            }

            $id = (string) $way->getKey();
            $taken = $all ? 0 : Num::parse((string) $line->qty_base, Num::QTY);
            $took[$id] = $taken;
            $qty = min($way->qty() - $taken, Num::toBase(max(0, $spoiled[(string) $line->getKey()] ?? 0), Num::parse((string) $line->factor, Num::FACTOR)));

            if ($qty > 0) {
                $bad[$id] = $qty;
            }
        }

        return [$took, $bad];
    }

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
            OrderChanges::drop($row);
            Holds::backToBuyer($row, 'called_off');
            self::done($business, $row, $to, $was, $side, $userId, $reason);

            // The seller never saw one that was not paid (M18.03).
            DB::afterCommit(fn () => match ($was === SellerOrder::UNPAID && $side !== 'buyer' ? 'nobody' : $side) {
                'nobody' => OrderNotices::toBuyer($row, 'cancelled'),
                'buyer' => $was === SellerOrder::UNPAID ? null : OrderNotices::cancelledByBuyer($row),
                'system' => OrderNotices::cancelledBySystem($row),
                default => OrderNotices::toBuyer($row, $to),
            });
        });
    }

    private static function done(Business $business, SellerOrder $order, string $action, string $from, string $side, ?string $userId, ?string $note = null): void
    {
        // An agent's job goes with its order (M19.06, batch 17).
        AgentJobs::follow($order);
        // So does a parcel at a courier (M19.04, batch 17).
        Parcels::follow($order);
        // And the use of a coupon (M21.01, batch 18).
        CouponUses::follow($order);
        // And a price that was agreed for it (M16.05, batch 51).
        Deals::follow($order);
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
        $lines = $order->lines()->where('qty', '>', 0)->get();

        try {
            Reservations::hold($business, $lines->map(fn (SellerOrderLine $l) => [
                'item' => (string) $l->item_id,
                'store' => (string) $l->stock_location_id,
                'qty_base' => Num::parse((string) $l->qty_base, Num::QTY),
            ])->all(), $order->stockSource(), (string) $order->hold_key, userId: $userId);
            $rows = Reservations::confirm($business, (string) $order->hold_key)->keyBy('line_no');

            // A line of nothing (M17.08) is not kept, so the others keep the number of their own line; the last one first.
            foreach ($lines->reverse() as $i => $line) {
                if ((int) $line->line_no !== $i + 1) {
                    $rows[$i + 1]->forceFill(['line_no' => $line->line_no])->save();
                }
            }
        } catch (OnlineStockException $e) {
            $line = $e->rowKey === null ? null : $lines->get((int) $e->rowKey);

            throw new SellerOrderException(SellerOrderException::STOCK, ['item' => (string) $line?->title()], 'lines.'.(int) $e->rowKey);
        }
    }

    /** Who owes the money of goods not paid yet: the customer with this mobile, or a new one. @return array<string, string> */
    private static function buyerParty(Business $business, SellerOrder $order): array
    {
        $party = Party::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', 'active')->where('mobile', $order->buyer_mobile)->first();

        return $party !== null ? ['party_id' => (string) $party->getKey()]
            : ['new_party_name' => (string) $order->buyer_name, 'new_party_mobile' => (string) $order->buyer_mobile];
    }

    /** The delivery charge the buyer pays, as income beside the sale: under its own heading where the chart has one. */
    private static function deliveryIncome(Business $business, SellerOrder $order, Voucher $sale, ?string $accountId, ?string $userId): ?Voucher
    {
        if ((int) $order->delivery_paisa < 1) {
            return null;
        }

        $codes = (array) SellerOrderSettings::get('delivery_income_accounts');
        $wanted = array_values(array_unique([$codes[ChartTemplates::templateFor($business->type)] ?? $codes['other'], $codes['other']]));
        $accounts = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('code', $wanted)->where('account_type', 'income')
            ->where('status', Account::ACTIVE)->get()->keyBy('code');
        $heading = $accounts->get($wanted[0]) ?? $accounts->first() ?? throw new SellerOrderException('no_delivery_account', ['code' => $codes['other']]);

        return CategoryVouchers::record($business, 'income', [
            'voucher_date' => Carbon::now('Asia/Dhaka')->toDateString(),
            'party_id' => $accountId === null ? (string) $sale->party_id : null,
            'notes' => __('seller_order.delivery_note', ['number' => $order->number], 'bn'),
            'lines' => [['account_id' => (string) $heading->getKey(), 'amount_paisa' => (int) $order->delivery_paisa]],
            'payments' => $accountId === null ? [] : [['account_id' => $accountId, 'amount_paisa' => (int) $order->delivery_paisa]],
        ], $userId);
    }

    /** One more buyer for each product, counted when the buyer has the goods. */
    private static function countSold(SellerOrder $order): void
    {
        OnlineListing::query()->withoutGlobalScope('business')->whereKey($order->lines()->where('qty', '>', 0)->pluck('online_listing_id')->unique()->values()->all())
            ->toBase()->increment('sold_count');
    }

    /**
     * SalesService::createSale input without the money.
     *
     * @param  string|null  $storeId  sell out of this store (the transit store) instead of the lines' own
     * @return array<string, mixed>
     */
    private static function saleInput(Business $business, SellerOrder $order, ?string $storeId = null): array
    {
        $today = Carbon::now('Asia/Dhaka')->toDateString();
        $items = [];

        foreach ($order->lines()->where('qty', '>', 0)->with('item')->get() as $line) {
            if (ItemUnits::factor($line->item, $business, (string) $line->unit_id, $today) !== Num::parse((string) $line->factor, Num::FACTOR)) {
                throw new SellerOrderException('unit_changed', ['item' => $line->title()]);
            }

            $items[] = [
                'item_id' => (string) $line->item_id,
                'stock_location_id' => $storeId ?? (string) $line->stock_location_id,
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

        $goods = (int) $order->total_paisa - (int) $order->delivery_paisa;

        if ($total !== $goods) {
            throw new SellerOrderException('sale_differs', ['order' => Money::show($goods), 'sale' => Money::show($total)]);
        }

        return $input;
    }

    /**
     * Every line of a wanted order, or the first thing wrong with it.
     *
     * @param  list<array{variant_id: string, qty: int, rate_paisa?: ?int}>  $lines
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

            // M16.05 (batch 17): a price this buyer and the seller agreed on; only the checkout gives one, after Deals::take().
            if (isset($line['rate_paisa']) && $quote['rate_paisa'] !== null) {
                $quote = array_replace($quote, ['rate_paisa' => (int) $line['rate_paisa'], 'amount_paisa' => Num::mulDiv((int) $line['rate_paisa'], $quote['qty'], 1000), 'tier' => null, 'offer' => null]);
            }

            // M21.01 (batch 18): what a coupon takes off one unit, worked out by CouponCount from the same prices.
            $less = (int) ($line['coupon_off_paisa'] ?? 0);
            $before = $less > 0 || $quote['offer'] !== null ? ($quote['offer'] !== null ? $quote['base_paisa'] : $quote['rate_paisa']) : null;

            if ($less > 0 && $quote['rate_paisa'] !== null) {
                $rate = max(1, $quote['rate_paisa'] - $less);
                $quote = array_replace($quote, ['rate_paisa' => $rate, 'amount_paisa' => Num::mulDiv($rate, $quote['qty'], 1000)]);
            }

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
                'before_paisa' => $before,
                'offer_id' => $quote['offer']?->getKey(),
                'coupon_off_paisa' => $less,
                'milli_kg' => ParcelWeight::ofLine($business, $listing, $variant->item, $quote['qty'], ListingStock::toBase($business, $variant, $quote['qty'])),
            ];
        }

        return $out;
    }

    /**
     * VAT a seller adds on top of their prices (M13.18, prices typed without
     * VAT), as the sale will count it: the buyer must see it before ordering.
     *
     * @param  list<array{0: string, 1: string, 2: string, 3: int, 4: int}>  $rows  item, store, unit, quantity in thousandths, rate in paisa
     */
    private static function vatOnTop(Business $business, array $rows, int $items): int
    {
        if (! VatBook::enabled($business) || VatBook::inclusive($business)) {
            return 0;
        }

        $built = SaleBuilder::build($business, [
            'voucher_date' => Carbon::now('Asia/Dhaka')->toDateString(),
            'party_id' => self::PREVIEW_PARTY,
            'items' => array_map(fn (array $r) => [
                'item_id' => $r[0], 'stock_location_id' => $r[1], 'unit_id' => $r[2], 'qty' => Num::format($r[3], 3), 'rate' => Money::toTaka($r[4]),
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

    /** Where the money of a sale goes in the books: for an order paid online the account for money at the payment provider, whatever was picked. */
    private static function account(Business $business, SellerOrder $order, ?string $accountId): ?string
    {
        return $order->isOnline() ? Holds::accountId($business) : $accountId;
    }

    private static function paymentMethod(array $data): string
    {
        $method = (string) ($data['payment_method'] ?? 'cod');

        // The limits of a gateway are for the buyer's whole order: Checkout looks at them.
        if (! in_array($method, [...(array) SellerOrderSettings::get('payment_methods'), ...Gateways::forOrder()], true)) {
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
        $prefix = (string) SellerOrderSettings::get('number_prefix');
        $tail = '-'.Carbon::now('Asia/Dhaka')->format('y').'-';

        if (DB::getDriverName() === 'pgsql') {
            DB::select("SELECT pg_advisory_xact_lock(hashtext('seller_orders.number'))");
        }

        return $prefix.$tail.str_pad((string) (Highest::of('seller_orders', 'number', $prefix, $tail) + 1), (int) SellerOrderSettings::get('number_pad'), '0', STR_PAD_LEFT);
    }
}
