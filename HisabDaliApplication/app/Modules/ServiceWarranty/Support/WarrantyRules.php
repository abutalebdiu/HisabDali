<?php

namespace App\Modules\ServiceWarranty\Support;

use App\Modules\ServiceCatalog\Support\ServiceSettings;

/** M81.13 Fixed numbers of the warranty and of the list of goods; config('hisabdali.services.warranty.<key>') may say something else. What the admin changes is in ServiceSettings. Added by hand (batch 24). */
final class WarrantyRules
{
    private const FIXED = [
        // After a free visit the work is covered for at least so many days again.
        'after_visit_days' => 7,
        // The free visit is at most so many days ahead, and at least so many minutes.
        'visit_within_days' => 7,
        'soonest_minutes' => 60,
        // Things on one list.
        'goods_lines' => 100,
        'per_page' => 30,
        // Claims without an answer that one run looks at.
        'batch' => 200,
    ];

    /** Why a provider refuses a free visit: words in lang service_warranty.reasons. */
    public const REFUSE = ['other_problem', 'part_not_ours', 'misused', 'all_right', 'other'];

    public static function get(string $key): int
    {
        return (int) config('hisabdali.services.warranty.'.$key, self::FIXED[$key]);
    }

    /** Hours a provider has to answer. */
    public static function hours(): int
    {
        return max(1, (int) ServiceSettings::get('claim_hours'));
    }

    /** Claims for one job. */
    public static function most(): int
    {
        return max(1, (int) ServiceSettings::get('claims_max'));
    }
}
