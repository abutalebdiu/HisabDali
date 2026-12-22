<?php

namespace App\Modules\Couriers\Drivers;

use App\Modules\Couriers\Models\Parcel;
use App\Modules\Couriers\Support\CourierException;
use App\Modules\Ledger\Support\Money;
use App\Modules\SellerOrders\Models\SellerOrder;
use Illuminate\Support\Facades\Cache;

/**
 * M19.04 Pathao Courier merchant API: a pass for the merchant's account,
 * orders and an order's info. To be tried in Pathao's sandbox and with a
 * real merchant account before it is relied on. Added by hand (batch 17).
 */
final class PathaoDriver implements CourierDriver
{
    use CallsCourier;

    private const KEY = 'pathao';

    /** Pathao's own numbers: normal delivery, a parcel. */
    private const NORMAL = 48;

    private const PARCEL = 2;

    public static function fields(): array
    {
        return ['client_id' => false, 'client_secret' => true, 'username' => false, 'password' => true, 'store_id' => false];
    }

    public static function hasSandbox(): bool
    {
        return true;
    }

    public function check(): void
    {
        Cache::forget($this->cacheKey());
        $this->token();
    }

    public function book(Parcel $parcel, SellerOrder $order, array $area): Booked
    {
        // Pathao takes whole taka only; another sum than the order's would never agree with the books.
        if ($parcel->cod_paisa % 100 !== 0) {
            throw new CourierException('whole_taka');
        }

        $said = $this->said('book', fn () => $this->http()->withToken($this->token())->post($this->base().'/aladdin/api/v1/orders', array_filter([
            'store_id' => (int) $this->account->secret('store_id'),
            'merchant_order_id' => $parcel->invoice,
            'recipient_name' => self::plain($order->buyer_name, 100),
            'recipient_phone' => self::mobile((string) $order->buyer_mobile),
            'recipient_address' => self::plain($order->buyer_address.', '.$order->areaLabel(), 220),
            'recipient_city' => ctype_digit((string) $area['city']) ? (int) $area['city'] : null,
            'recipient_zone' => ctype_digit((string) $area['zone']) ? (int) $area['zone'] : null,
            'recipient_area' => ctype_digit((string) $area['area']) ? (int) $area['area'] : null,
            'delivery_type' => self::NORMAL,
            'item_type' => self::PARCEL,
            'special_instruction' => self::plain($parcel->note, 200) ?: null,
            'item_quantity' => 1,
            'item_weight' => (string) max(0.5, round(($parcel->grams ?? 500) / 1000, 2)),
            'amount_to_collect' => intdiv($parcel->cod_paisa, 100),
        ], fn ($v) => $v !== null)));
        $id = self::text(data_get($said, 'data.consignment_id'));

        if ($id === null) {
            throw ($said['type'] ?? null) === 'error' || isset($said['errors']) ? new CourierException(CourierException::REFUSED, ['why' => self::why($said)]) : new CourierException(CourierException::DOWN);
        }

        $fee = data_get($said, 'data.delivery_fee');

        return new Booked($id, $id, is_numeric($fee) && $fee >= 0 ? Money::toPaisa(number_format((float) $fee, 2, '.', '')) : null, self::text(data_get($said, 'data.order_status')));
    }

    public function find(Parcel $parcel): ?Said
    {
        // Pathao tells only by its own number.
        return null;
    }

    public function ask(Parcel $parcel): Said
    {
        $said = $this->said('info', fn () => $this->http()->withToken($this->token())->get($this->base().'/aladdin/api/v1/orders/'.rawurlencode((string) $parcel->consignment_no).'/info'));
        $theirs = self::text(data_get($said, 'data.order_status_slug') ?? data_get($said, 'data.order_status'), 80) ?? throw new CourierException(CourierException::DOWN);

        return new Said($theirs, match (self::word($theirs)) {
            'picked', 'at_the_sorting_hub', 'in_transit', 'received_at_last_mile_hub' => Parcel::MOVING,
            'assigned_for_delivery' => Parcel::OUT,
            'on_hold', 'delivery_failed' => Parcel::HELD,
            'delivered' => Parcel::DELIVERED,
            'partial_delivery', 'partial_delivered' => Parcel::PARTLY,
            'return', 'returned', 'return_in_transit' => Parcel::RETURNING,
            'paid_return' => Parcel::RETURNING,
            default => null,
        });
    }

    private function token(): string
    {
        $kept = Cache::get($this->cacheKey());

        if (is_string($kept)) {
            return decrypt($kept);
        }

        $said = $this->said('token', fn () => $this->http()->post($this->base().'/aladdin/api/v1/issue-token', [
            'client_id' => $this->account->secret('client_id'), 'client_secret' => $this->account->secret('client_secret'), 'grant_type' => 'password',
            'username' => $this->account->secret('username'), 'password' => $this->account->secret('password'),
        ]));
        $token = self::text($said['access_token'] ?? null, 4000) ?? throw new CourierException(CourierException::REFUSED, ['why' => self::why($said)]);
        Cache::put($this->cacheKey(), encrypt($token), min(86400, max(60, (int) ($said['expires_in'] ?? 3600) - 300)));

        return $token;
    }

    private function cacheKey(): string
    {
        return 'couriers.pathao.'.hash('sha256', $this->base().$this->account->getKey().$this->account->secret('client_id').$this->account->secret('username').$this->account->secret('password'));
    }
}
