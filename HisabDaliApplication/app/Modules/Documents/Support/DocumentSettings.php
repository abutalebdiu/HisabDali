<?php

namespace App\Modules\Documents\Support;

use App\Models\Business;
use Carbon\CarbonImmutable;

/**
 * Settings of M34.02 to M34.04 from config('hisabdali.documents.expiry.*'),
 * with these defaults until the block is in config/hisabdali.php, and the
 * owner's own reminder choices (businesses.settings "document_expiry").
 * Added by hand (batch 11). The older values of M34.01 (sizes, quota) are
 * still read straight from config('hisabdali.documents.*').
 */
final class DocumentSettings
{
    /** Key of the owner's choices in businesses.settings. */
    public const KEY = 'document_expiry';

    public const DEFAULTS = [
        // Reminder days when neither the owner nor the paper's type says otherwise.
        'remind_days' => [30, 7, 1],
        // The most days before, and the most reminders of one paper, that can be asked for.
        'max_days' => 365,
        'max_steps' => 6,
        // Starting choices of a business. In-app is always on; push follows each person's own notification choices.
        'business' => ['enabled' => true, 'ended' => true, 'sms' => false, 'email' => false],
        // A paper that ended longer ago than this gets no "it has ended" notice (old papers added later).
        'ended_catch_up_days' => 30,
        // Who is told: members with this key who may also see the record the paper belongs to.
        'reminder_permission' => 'core.document.document.update',
        // Papers named in one SMS before "আরও n টি" (one SMS a day for all papers of a business).
        'sms_max_papers' => 1,
        'email_max_papers' => 20,
        // "Ends within" choices on the expiry page, days; the last one is its starting view.
        'within_days' => [7, 30, 60, 90],
        // A paper shows as "ends soon" on lists this many days before.
        'soon_days' => 30,
        'per_page' => 30,
        'card_max' => 5,
        'export_max_rows' => 5000,
        // Daily job, Asia/Dhaka.
        'job_time' => '07:40',
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.documents.expiry.'.$key, data_get(self::DEFAULTS, $key));
    }

    /** Today in Asia/Dhaka, "Y-m-d". */
    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /**
     * The owner's reminder choices with the starting values filled in.
     * days is null when each paper type keeps its own days.
     *
     * @return array{enabled: bool, ended: bool, sms: bool, email: bool, days: list<int>|null}
     */
    public static function forBusiness(Business $business): array
    {
        $own = (array) (($business->settings ?? [])[self::KEY] ?? []);
        $all = array_replace((array) self::get('business'), $own);
        $days = ExpiryMath::clean((array) ($own['days'] ?? []));

        return [
            'enabled' => (bool) $all['enabled'],
            'ended' => (bool) $all['ended'],
            'sms' => (bool) $all['sms'],
            'email' => (bool) $all['email'],
            'days' => $days === [] ? null : $days,
        ];
    }

    /** Reminder days of one paper type for a business: the owner's, else the type's, else the general ones. @return list<int> */
    public static function daysFor(array $choices, string $kind): array
    {
        return $choices['days'] ?? (DocumentTypes::remindDays($kind) ?: ExpiryMath::clean((array) self::get('remind_days')));
    }
}
