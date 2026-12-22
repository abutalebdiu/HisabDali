<?php

namespace App\Modules\SellerOrders\Support;

use App\Models\Business;
use App\Modules\SellerOrders\Models\SellerDeliveryRule;
use App\Modules\Sellers\Models\SellerStore;
use App\Modules\Sellers\Support\SellerStores;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M15.06 A seller's delivery and pickup rules: reading them (a seller who
 * never opened the page has usual values) and saving them. Whether the shop
 * has a pickup is kept once, on the store page when there is one, so the
 * two forms cannot say different things. Added by hand (batch 12).
 */
final class DeliveryRules
{
    /** The rules in use now; not saved yet when the seller never saved the page. */
    public static function for(Business $business): SellerDeliveryRule
    {
        $rule = SellerDeliveryRule::withoutGlobalScope('business')->where('business_id', $business->getKey())->first();
        $store = SellerStores::for($business);

        if ($rule === null) {
            $rule = new SellerDeliveryRule([
                'pickup_days' => $store?->open_days,
                'pickup_opens' => $store?->opens_at,
                'pickup_closes' => $store?->closes_at,
            ]);
            $rule->forceFill(['business_id' => $business->getKey()]);
        }

        if ($store !== null) {
            $rule->pickup = (bool) $store->has_pickup;
        }

        // A pickup always says where: the address on the store page, else the one of the business.
        if (blank($rule->pickup_place)) {
            $rule->pickup_place = mb_substr((string) ($store?->address_line ?: $business->address), 0, 200) ?: null;
        }

        return $rule;
    }

    /** @param array<string, mixed> $data validated fields of the page */
    public static function save(Business $business, array $data, ?string $userId): SellerDeliveryRule
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            // Two people saving a page that has no row yet.
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $rule = SellerDeliveryRule::withoutGlobalScope('business')->where('business_id', $business->getKey())->lockForUpdate()->first();
            $new = $rule === null;
            $rule ??= (new SellerDeliveryRule)->forceFill(['business_id' => $business->getKey()]);
            $rule->fill($data)->forceFill(['updated_by' => $userId])->save();
            $changes = $new ? [] : Audit::diff($rule, ['updated_by']);

            SellerStore::query()->where('business_id', $business->getKey())->update(['has_pickup' => $rule->pickup]);

            Audit::record('commerce.seller.delivery.updated', $rule,
                summary: __('seller_delivery_rules.audit.saved', [], 'bn'), changes: $changes, business: $business);

            return $rule;
        });
    }
}
