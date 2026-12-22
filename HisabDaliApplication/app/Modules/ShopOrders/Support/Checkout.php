<?php

namespace App\Modules\ShopOrders\Support;

use App\Models\User;
use App\Modules\Addresses\Support\Addresses;
use App\Modules\BuyerEntries\Support\BuyerEntries;
use App\Modules\BuyerEntries\Support\BuyerEntryException;
use App\Modules\Cod\Support\CodRisk;
use App\Modules\Coupons\Support\CouponCount;
use App\Modules\Coupons\Support\CouponException;
use App\Modules\Coupons\Support\CouponUses;
use App\Modules\Ledger\Support\Money;
use App\Modules\OnlinePayments\Support\Gateways;
use App\Modules\PriceOffers\Support\Deals;
use App\Modules\PriceOffers\Support\PriceOfferException;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\Settings\ShopRules;
use App\Modules\ShopOrders\Models\ShopOrder;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\Site\ShopBag;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * M17.02 One press makes the buyer's whole order: a shop_orders row and one
 * order per seller under it (SellerOrders::place), all of them or none. The
 * goods are kept from that moment on.
 *
 * The page has its own key, so pressing twice, going back or a slow line
 * never makes a second order; the total the buyer saw is sent along, and a
 * price or charge that changed since sends them back to look again. Sellers
 * are always taken in the same order, so two checkouts of the same shops
 * never wait for each other. Added by hand (batch 13).
 */
final class Checkout
{
    /**
     * @param  array<string, mixed>  $form  CheckoutRequest::validated(): name, mobile, district, thana, address, note, payment, key, total, save_address, book
     * @param  array<string, mixed>  $cart  ShopBag::make() with the same place and ways
     *
     * @throws CheckoutException
     */
    public static function place(array $form, array $cart, ?User $user): ShopOrder
    {
        $mobile = (string) BanglaInput::mobile((string) $form['mobile']);

        if ($found = self::again((string) $form['key'], $mobile)) {
            return $found;
        }

        self::ready($cart);

        if ($user === null && ! ShopRules::get('guest_orders')) {
            throw new CheckoutException('sign_in');
        }

        if ((int) $form['total'] !== $cart['total_paisa']) {
            throw new CheckoutException('total', ['total' => Money::show($cart['total_paisa'])], 'total');
        }

        try {
            $order = DB::transaction(function () use ($form, $cart, $user, $mobile) {
                self::notTooMany($mobile);
                // M18.10 (batch 14): only what is sent and paid at the door.
                if ($form['payment'] === Gateways::COD) {
                    CodRisk::check($mobile, $user, (int) collect($cart['groups'])->where('method', SellerOrder::DELIVERY)->sum('total_paisa'));
                } elseif (! in_array($form['payment'], Gateways::forOrder((int) $cart['total_paisa']), true)) {
                    // M18.03 (batch 15): switched off meanwhile, or the sum is outside its limits.
                    throw new CheckoutException('pay_way', field: 'payment');
                }

                return self::make($form, $cart, $user, $mobile);
            });
        } catch (UniqueConstraintViolationException $e) {
            // The same page sent twice at the same moment: the first one is the order.
            return self::again((string) $form['key'], $mobile) ?? throw $e;
        }

        OrderAccess::remember($order);
        Cart::remove(array_column($cart['lines'], 'key'));
        CouponCount::drop();
        self::extras($order, $form, $user);

        return $order;
    }

    /** Can this bag be ordered at all? @throws CheckoutException one of CheckoutException::BAG */
    public static function ready(array $cart): void
    {
        match (true) {
            $cart['lines'] === [] => throw new CheckoutException('empty'),
            $cart['samples'] > 0 => throw new CheckoutException('samples', ['count' => Display::number($cart['samples'])]),
            $cart['blocked'] > 0 => throw new CheckoutException('blocked', ['count' => Display::number($cart['blocked'])]),
            $cart['problems'] > 0 => throw new CheckoutException('problems'),
            default => null,
        };
    }

    private static function make(array $form, array $cart, ?User $user, string $mobile): ShopOrder
    {
        $sends = (bool) $cart['sends'];
        $buyer = [
            'name' => $form['name'],
            'mobile' => $mobile,
            'district' => $form['district'] ?? null ?: null,
            'upazila' => $form['thana'] ?? null ?: null,
            'address' => $sends ? $form['address'] : null,
            'note' => $form['note'] ?? null ?: null,
            'user_id' => $user?->getKey(),
        ];

        $order = new ShopOrder;
        $order->forceFill([
            'number' => self::nextNumber(),
            'client_key' => $form['key'],
            'buyer_user_id' => $buyer['user_id'],
            'buyer_name' => $buyer['name'],
            'buyer_mobile' => $mobile,
            'buyer_district' => $buyer['district'],
            'buyer_upazila' => $buyer['upazila'],
            'buyer_address' => $buyer['address'],
            'buyer_note' => $buyer['note'],
            'payment_method' => $form['payment'],
            'sellers' => count($cart['groups']),
            'items_paisa' => $cart['subtotal_paisa'],
            'vat_paisa' => $cart['vat_paisa'],
            'delivery_paisa' => (int) $cart['delivery_paisa'],
            'total_paisa' => $cart['total_paisa'],
            'placed_at' => now(),
        ])->save();

        // M16.05 (batch 17): prices agreed on with a seller, looked at again under their lock and used up with the order.
        $deals = fn (array $lines) => array_values(array_filter(array_map(fn (array $l) => $l['deal']['line_id'] ?? null, $lines)));

        try {
            Deals::take($deals($cart['lines']), (string) $user?->getKey());
        } catch (PriceOfferException $e) {
            throw new CheckoutException($e->reason, text: $e->userMessage());
        }

        // M21.01 (batch 18): the coupons, looked at again with the mobile and under their lock.
        $coupons = CouponCount::used($cart);

        try {
            CouponUses::take($coupons, $coupons->map(fn ($c, $id) => (int) collect($cart['groups'])->sum(fn (array $g) => (string) ($g['coupon']['coupon']->id ?? '') === $id ? $g['coupon']['off_paisa'] : 0))->all(), $user === null ? null : (string) $user->getKey(), $mobile);
        } catch (CouponException $e) {
            CouponCount::drop($coupons->pluck('code')->all());
            throw new CheckoutException('coupon', text: $e->userMessage().' '.__('coupon.errors.taken_out'));
        }

        foreach (collect($cart['groups'])->sortBy(fn (array $g) => (string) $g['business']->getKey()) as $group) {
            try {
                $part = SellerOrders::place($group['business'], [
                    'client_key' => $form['key'].'-'.$group['business']->getKey(),
                    'method' => $group['method'],
                    'payment_method' => $form['payment'],
                    'lines' => array_map(ShopBag::orderLine(...), $group['lines']),
                    'buyer' => $buyer,
                    'expected_total_paisa' => $group['total_paisa'],
                    'shop_order_id' => (string) $order->getKey(),
                ], $user === null ? null : (string) $user->getKey());
            } catch (SellerOrderException $e) {
                throw CheckoutException::from($e, (string) $group['business']->name);
            }

            Deals::used($deals($group['lines']), $part);

            if ($group['coupon'] !== null) {
                CouponUses::used($group['coupon']['coupon'], $group['coupon']['off_paisa'], $part);
            }
        }

        Audit::record('commerce.shop.order.placed', $order,
            summary: __('shop_order.audit.placed', ['number' => $order->number], 'bn'), meta: ['sellers' => $order->sellers], business: false);

        return $order;
    }

    /** The order this page already made, for the one who made it. */
    private static function again(string $key, string $mobile): ?ShopOrder
    {
        $order = ShopOrder::query()->where('client_key', $key)->first();

        if ($order === null) {
            return null;
        }

        // A visitor's second press can come before the first one's answer, so the browser does not know its order yet.
        if (! OrderAccess::may($order)) {
            if ($order->buyer_user_id !== null || $order->buyer_mobile !== $mobile) {
                throw new CheckoutException('page_old');
            }

            OrderAccess::remember($order);
        }

        return $order;
    }

    /** Orders of one mobile number that are still under way: a stranger cannot empty a shop by ordering for others. */
    private static function notTooMany(string $mobile): void
    {
        $max = (int) ShopRules::get('max_open_orders');

        if ($max < 1) {
            return;
        }

        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['shop_orders.mobile.'.$mobile]);

        $open = SellerOrder::query()->withoutGlobalScope('business')->where('buyer_mobile', $mobile)
            ->whereIn('state', [SellerOrder::UNPAID, ...SellerOrder::OPEN, SellerOrder::HANDED_OVER])->whereNotNull('shop_order_id')->distinct()->count('shop_order_id');

        if ($open >= $max) {
            throw new CheckoutException('too_many', ['max' => Display::number($max)], 'mobile');
        }
    }

    /** What the buyer ticked beside the order. The order stands, whatever happens here. */
    private static function extras(ShopOrder $order, array $form, ?User $user): void
    {
        if ($user === null) {
            return;
        }

        if (($form['save_address'] ?? false) && $order->buyer_address !== null && $order->buyer_upazila !== null) {
            Addresses::remember($user, (string) $order->buyer_district, (string) $order->buyer_upazila, (string) $order->buyer_address);
        }

        if (filled($form['book'] ?? null)) {
            [$businessId, $kind] = explode(':', (string) $form['book'], 2);

            foreach ($order->parts()->get() as $part) {
                try {
                    BuyerEntries::want($part, $businessId, $kind, (string) $user->getKey());
                } catch (BuyerEntryException|InvalidArgumentException) {
                    // Their own shop's goods, or a book closed meanwhile: the order page offers it again.
                }
            }
        }
    }

    /** HD-261222-0001. */
    private static function nextNumber(): string
    {
        $stem = config('hisabdali.shop_orders.number_prefix').'-'.Carbon::now('Asia/Dhaka')->format('ymd').'-';
        DB::select("SELECT pg_advisory_xact_lock(hashtext('shop_orders.number'))");
        $last = DB::table('shop_orders')->where('number', 'like', $stem.'%')->orderByRaw('length(number) DESC, number DESC')->value('number');

        return $stem.str_pad((string) ((int) mb_substr((string) $last, mb_strlen($stem)) + 1), (int) config('hisabdali.shop_orders.number_pad'), '0', STR_PAD_LEFT);
    }
}
