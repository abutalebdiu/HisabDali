<?php

namespace App\Modules\Couriers\Drivers;

use App\Modules\Couriers\Models\Parcel;
use App\Modules\Couriers\Support\CourierException;
use App\Modules\Ledger\Support\Money;
use App\Modules\SellerOrders\Models\SellerOrder;

/**
 * M19.04 Steadfast: create_order, status_by_cid, status_by_invoice and
 * get_balance of its published API (keys Api-Key and Secret-Key). To be
 * tried with a real merchant account before it is relied on. Added by hand
 * (batch 17).
 */
final class SteadfastDriver implements CourierDriver
{
    use CallsCourier;

    private const KEY = 'steadfast';

    public static function fields(): array
    {
        return ['api_key' => false, 'secret_key' => true];
    }

    public static function hasSandbox(): bool
    {
        return false;
    }

    public function check(): void
    {
        $said = $this->said('balance', fn () => $this->http()->withHeaders($this->keys())->get($this->base().'/get_balance'));

        if ((int) ($said['status'] ?? 0) !== 200) {
            throw new CourierException(CourierException::REFUSED, ['why' => self::why($said)]);
        }
    }

    public function book(Parcel $parcel, SellerOrder $order, array $area): Booked
    {
        $said = $this->said('book', fn () => $this->http()->withHeaders($this->keys())->post($this->base().'/create_order', [
            'invoice' => $parcel->invoice,
            'recipient_name' => self::plain($order->buyer_name, 100),
            'recipient_phone' => self::mobile((string) $order->buyer_mobile),
            'recipient_address' => self::plain($order->buyer_address.', '.$order->areaLabel(), 250),
            'cod_amount' => (float) Money::toTaka($parcel->cod_paisa),
            'note' => self::plain($parcel->note, 400),
        ]));
        $id = self::text(data_get($said, 'consignment.consignment_id'));

        if ($id === null) {
            // 200 with a list of what is wrong is a clear no; anything else says nothing.
            throw (int) ($said['status'] ?? 0) >= 400 || isset($said['errors']) ? new CourierException(CourierException::REFUSED, ['why' => self::why($said)]) : new CourierException(CourierException::DOWN);
        }

        return new Booked($id, self::text(data_get($said, 'consignment.tracking_code')), theirs: self::text(data_get($said, 'consignment.status')));
    }

    public function find(Parcel $parcel): ?Said
    {
        try {
            return $this->status('/status_by_invoice/'.rawurlencode($parcel->invoice));
        } catch (CourierException $e) {
            // It says no such invoice: the parcel was never made.
            return $e->reason === CourierException::REFUSED ? new Said('', there: false) : throw $e;
        }
    }

    public function ask(Parcel $parcel): Said
    {
        return $this->status($parcel->consignment_no !== null ? '/status_by_cid/'.rawurlencode($parcel->consignment_no) : '/status_by_invoice/'.rawurlencode($parcel->invoice));
    }

    private function status(string $path): Said
    {
        $said = $this->said('status', fn () => $this->http()->withHeaders($this->keys())->get($this->base().$path));
        $theirs = self::text($said['delivery_status'] ?? null, 80) ?? throw new CourierException((int) ($said['status'] ?? 0) >= 400 ? CourierException::REFUSED : CourierException::DOWN, ['why' => self::why($said)]);
        $word = self::word($theirs);

        return new Said($theirs, match (true) {
            $word === 'pending' => Parcel::MOVING,
            $word === 'hold' => Parcel::HELD,
            // The rider says so; Steadfast itself has not agreed yet.
            in_array($word, ['delivered_approval_pending', 'partial_delivered_approval_pending'], true) => Parcel::OUT,
            $word === 'delivered' => Parcel::DELIVERED,
            str_starts_with($word, 'partial_delivered') => Parcel::PARTLY,
            $word === 'cancelled_return_received' => Parcel::RETURNED,
            str_starts_with($word, 'cancelled') => Parcel::RETURNING,
            // in_review, unknown, exceptional and whatever is new.
            default => null,
        });
    }

    /** @return array<string, string> */
    private function keys(): array
    {
        return ['Api-Key' => $this->account->secret('api_key'), 'Secret-Key' => $this->account->secret('secret_key')];
    }
}
