<?php

namespace App\Modules\Couriers\Drivers;

use App\Modules\Couriers\Models\Parcel;
use App\Modules\Couriers\Support\CourierException;
use App\Modules\SellerOrders\Models\SellerOrder;

/** M19.04 One courier's server. A driver keeps nothing and decides nothing about the order. Added by hand (batch 17). */
interface CourierDriver
{
    /** The keys of a seller's account => is it a secret (typed as a password). @return array<string, bool> */
    public static function fields(): array;

    /** Is there a place to try it without a real parcel? */
    public static function hasSandbox(): bool;

    /** Are the keys good? @throws CourierException down, refused */
    public function check(): void;

    /** @param array<string, ?string> $area the courier's own numbers of the buyer's place: city, zone, area @throws CourierException down, refused */
    public function book(Parcel $parcel, SellerOrder $order, array $area): Booked;

    /** Whether a parcel we asked for without an answer is there after all; null when this courier cannot tell. @throws CourierException down */
    public function find(Parcel $parcel): ?Said;

    /** Where a booked parcel is. @throws CourierException down, refused */
    public function ask(Parcel $parcel): Said;
}
