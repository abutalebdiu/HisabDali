<?php

namespace App\Modules\Sellers\Support;

use App\Modules\Sellers\Models\SellerDecision;
use App\Modules\Sellers\Models\SellerLicence;
use App\Modules\Sellers\Models\SellerProfile;

/**
 * Writes one step of an application or licence (seller_decisions). Call it
 * inside the transaction that changes the status. Added by hand (batch 10).
 */
final class DecisionLog
{
    public static function add(SellerProfile|SellerLicence $subject, string $action, ?string $from, string $to, ?string $reason, string $actorType, ?string $actorId): SellerDecision
    {
        $row = new SellerDecision;
        $row->forceFill([
            'business_id' => $subject->business_id,
            'subject_type' => $subject instanceof SellerProfile ? SellerDecision::PROFILE : SellerDecision::LICENCE,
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
