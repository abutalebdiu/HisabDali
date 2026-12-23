<?php

namespace App\Modules\Commission\Support;

use App\Models\Business;
use App\Modules\Sellers\Models\SellerProfile;
use App\Modules\ServiceProviders\Models\Provider;

/**
 * M18.09, M81.09 What a business that owes HisabDali has to lose: products in
 * the shop, new bookings of services, or both. Pages and notices take their
 * words from it. Added by hand (batch 23).
 */
final class DuesParts
{
    /** @return array{shop: bool, service: bool} a business with neither page is spoken to as a shop, as before */
    public static function of(Business|string $business): array
    {
        $id = $business instanceof Business ? (string) $business->getKey() : $business;
        $service = Provider::query()->where('business_id', $id)->whereIn('state', [Provider::ACTIVE, Provider::PAUSED])->exists();

        return ['shop' => ! $service || SellerProfile::query()->withoutGlobalScopes()->where('business_id', $id)->exists(), 'service' => $service];
    }
}
