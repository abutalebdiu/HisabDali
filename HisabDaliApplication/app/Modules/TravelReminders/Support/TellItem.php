<?php

namespace App\Modules\TravelReminders\Support;

use App\Modules\TravelBookings\Models\TravelBooking;

/** M44.06 One thing one customer has to be told now. Added by hand (batch 28). */
final class TellItem
{
    /** Why no SMS goes: off, no_mobile, opted_out, not_agreed, no_gather, failed; null = it goes by itself. */
    public ?string $noSms = null;

    public function __construct(
        public readonly TravelBooking $booking,
        public readonly string $kind,
        /** The day it is about: of the departure, or on which the instalment is due. */
        public readonly string $about,
        /** Whole days until then. */
        public readonly int $days,
        /** What is left of the instalment, in paisa. */
        public readonly int $due = 0,
    ) {}

    public function mobile(): ?string
    {
        return filled($this->booking->party?->mobile) ? (string) $this->booking->party->mobile : null;
    }

    public function key(): string
    {
        return $this->booking->getKey().$this->kind.$this->about;
    }
}
