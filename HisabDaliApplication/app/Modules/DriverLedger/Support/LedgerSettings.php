<?php

namespace App\Modules\DriverLedger\Support;

/** M38.06 Limits of the drivers' accounts: config('hisabdali.driver_ledger'), or these. Added by hand (batch 24). */
final class LedgerSettings
{
    private const FIXED = [
        // Last day of each age of arrears, in days; older is the last column.
        'ages' => [7, 30, 90],
        // How many days that are over the share of days with a full deposit looks at.
        'full_days' => 30,
        // Days the driver sees of the own account, and the longest span of a statement in the panel, years.
        'own_days' => 90,
        'max_years' => 5,
        // How often the own account can be opened for one driver in so many days: each time asks somebody at that number.
        'opens' => 3,
        'opens_days' => 30,
        // Notes "the account does not match" of one driver a day, and the letters of one and of its answer.
        'notes_a_day' => 5,
        'note' => [3, 300],
        'per_page' => 25,
        // Months after which a closed view and its notes are deleted.
        'keep_months' => 12,
        'job_time' => '01:15',
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.driver_ledger.'.$key, self::FIXED[$key] ?? null);
    }
}
