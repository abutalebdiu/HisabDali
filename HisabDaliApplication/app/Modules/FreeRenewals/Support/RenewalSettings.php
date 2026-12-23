<?php

namespace App\Modules\FreeRenewals\Support;

use App\Models\Business;
use App\Modules\Documents\Support\ExpiryMath;
use App\Modules\FreeProjects\Support\FreeSettings;

/**
 * M47.05 Limits and lists of renewals: config hisabdali.free_renewals over
 * these. What a business sets for itself (renewal_notice, renewal_days)
 * stands with the other settings of M47 (FreeSettings). Added by hand
 * (batch 29).
 */
final class RenewalSettings
{
    private const DEFAULTS = [
        // Words in lang free_renewals.kinds.
        'kinds' => ['domain', 'hosting', 'ssl', 'email', 'maintenance', 'software', 'other'],
        // The first view of the page: over, or over within so many days.
        'soon_days' => 60, 'per_page' => 30,
        'max_months' => 120, 'max_days' => 365, 'max_steps' => 6,
        // Something that ended longer ago gets no "it has ended".
        'ended_catch_up_days' => 30,
        'notice_time' => '08:35',
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.free_renewals.'.$key, self::DEFAULTS[$key] ?? null);
    }

    /** @return list<string> */
    public static function kinds(): array
    {
        return array_values((array) self::get('kinds'));
    }

    /** Is the agency told in the app at all? */
    public static function notice(Business $business): bool
    {
        return (bool) (FreeSettings::of($business)['renewal_notice'] ?? true);
    }

    /** Days before the last day, the most first. @return list<int> */
    public static function days(Business $business): array
    {
        return ExpiryMath::clean((array) (FreeSettings::of($business)['renewal_days'] ?? [30, 7, 1]));
    }
}
