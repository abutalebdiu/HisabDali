<?php

namespace App\Modules\RepairSms\Support;

use App\Modules\Repairs\Models\RepairTicket;

/** M63.03 One ticket whose customer has to be told something now. Added by hand (batch 38). */
final class WaitingItem
{
    /** Why no SMS goes: off, not_fixed (said by a person), no_mobile, opted_out, not_agreed, failed; null = it goes by itself. */
    public ?string $noSms = null;

    public function __construct(
        public readonly RepairTicket $ticket,
        public readonly string $kind,
        /** Whole days since the thing is ready. */
        public readonly int $days,
        public readonly int $due,
    ) {}

    public function mobile(): ?string
    {
        return filled($this->ticket->party?->mobile) ? (string) $this->ticket->party->mobile : null;
    }
}
