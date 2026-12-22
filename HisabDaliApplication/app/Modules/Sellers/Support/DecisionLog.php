<?php

namespace App\Modules\Sellers\Support;

use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Sellers\Models\SellerDecision;
use App\Modules\Sellers\Models\SellerLicence;
use App\Modules\Sellers\Models\SellerProfile;

/**
 * Writes one step of an application, a licence or an online listing
 * (seller_decisions). Call it inside the transaction that changes the status. Added by hand (batch 10).
 */
final class DecisionLog
{
    public static function add(SellerProfile|SellerLicence|OnlineListing $subject, string $action, ?string $from, string $to, ?string $reason, string $actorType, ?string $actorId): SellerDecision
    {
        $row = new SellerDecision;
        $row->forceFill([
            'business_id' => $subject->business_id,
            'subject_type' => match (true) {
                $subject instanceof SellerProfile => SellerDecision::PROFILE,
                $subject instanceof SellerLicence => SellerDecision::LICENCE,
                default => SellerDecision::LISTING,
            },
            'subject_id' => $subject->getKey(),
            'action' => $action,
            'from_status' => $from,
            'to_status' => $to,
            'reason' => $reason,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
        ])->save();

        return $row;
    }
}
