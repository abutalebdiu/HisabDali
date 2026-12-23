<?php

namespace App\Modules\SalonReminders\Support;

use App\Modules\Parties\Models\Party;
use App\Modules\SalonReminders\Models\SalonReminder;
use App\Modules\SalonReminders\Models\SalonReminderRule;
use Carbon\CarbonImmutable;

/** M42.06 One customer to be told about one thing now, worked out by DueList; kept nowhere. Added by hand (batch 26). */
final class DueItem
{
    /** Why no SMS goes by itself: off, rule, nobody, no_mobile, opted_out, not_agreed, failed; null = one may go. */
    public ?string $noSms = null;

    /** @param array<string, string|int> $values what the words are filled with, see ReminderWords::fields() */
    public function __construct(
        public readonly string $kind,
        public readonly ?SalonReminderRule $rule,
        public readonly string $key,
        public readonly string $name,
        public readonly array $values,
        public readonly ?Party $party = null,
        public readonly ?string $mobile = null,
        public readonly ?string $appointmentId = null,
        public readonly ?CarbonImmutable $at = null,
    ) {}

    /** About a visit that is agreed. */
    public function isBooking(): bool
    {
        return in_array($this->kind, SalonReminder::BOOKING_KINDS, true);
    }
}
