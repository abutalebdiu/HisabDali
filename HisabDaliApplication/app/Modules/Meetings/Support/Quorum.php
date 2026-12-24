<?php

namespace App\Modules\Meetings\Support;

use App\Models\Business;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\Meetings\Models\Meeting;

/**
 * M49.06 How many have to come. General meetings of a registered cooperative
 * go by section 17 of the Act (config hisabdali.meetings.quorum_law, to be
 * confirmed); all others by the share the business set, or by nothing. Only
 * ever a warning, never a refusal. Added by hand (batch 31).
 */
final class Quorum
{
    /** Does the rule of the Act stand for this meeting? */
    public static function byLaw(Business $business, Meeting $meeting): bool
    {
        return in_array($meeting->kind, Meeting::GENERAL, true) && in_array('M49', $business->enabledModules(), true) && CoopSettings::registered($business);
    }

    /** The least number out of $called; null = no rule, or nobody knows how many there are. */
    public static function least(Business $business, Meeting $meeting, ?int $called): ?int
    {
        if ($called === null || $called < 1) {
            return null;
        }

        if (self::byLaw($business, $meeting)) {
            foreach ((array) MeetingSettings::get('quorum_law') as [$until, $part]) {
                if ($until === null || $called <= $until) {
                    return (int) ceil($called / $part);
                }
            }
        }

        $percent = match (true) {
            in_array($meeting->kind, Meeting::GENERAL, true) => MeetingSettings::of($business)['quorum_general'],
            $meeting->kind === 'committee' => MeetingSettings::of($business)['quorum_committee'],
            default => null,
        };

        return $percent === null ? null : max(1, intdiv($called * (int) $percent + 99, 100));
    }
}
