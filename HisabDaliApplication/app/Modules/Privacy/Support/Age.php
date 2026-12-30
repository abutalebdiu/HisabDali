<?php

namespace App\Modules\Privacy\Support;

use App\Models\User;

/**
 * M26.04 Under 18 or not, as the person said it (batch 49). The account keeps
 * no birthday: only is_minor and when it was asked (age_asked_at). is_minor is
 * false for somebody nobody asked, so a rule for grown-ups asks why() here and
 * never reads is_minor alone. Added by hand.
 */
final class Age
{
    /** Under 18, by their own word. */
    public const MINOR = 'minor';

    /** Nobody asked yet: the person answers first (route account.ask.show). */
    public const ASK = 'age';

    public static function asked(User $user): bool
    {
        return $user->is_minor || $user->age_asked_at !== null;
    }

    /** Why something for grown-ups is closed to this person: minor, age (not asked yet), or null. */
    public static function why(User $user): ?string
    {
        return match (true) {
            (bool) $user->is_minor => self::MINOR,
            $user->age_asked_at === null => self::ASK,
            default => null,
        };
    }

    public static function grownUp(User $user): bool
    {
        return self::why($user) === null;
    }

    /** The same by id, for a person who is only known by it. */
    public static function whyId(?string $userId): ?string
    {
        $user = $userId === null ? null : User::query()->select(['id', 'is_minor', 'age_asked_at'])->find($userId);

        return $user === null ? self::ASK : self::why($user);
    }

    /** Until when somebody under 18 may go on without the guardian's code: some days from the answer. */
    public static function graceOver(User $user): bool
    {
        return $user->age_asked_at === null || $user->age_asked_at->copy()->addDays((int) Consents::setting('guardian_grace_days', 14))->isPast();
    }
}
