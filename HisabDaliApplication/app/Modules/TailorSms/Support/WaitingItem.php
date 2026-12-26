<?php

namespace App\Modules\TailorSms\Support;

use App\Modules\TailorOrders\Models\TailorOrder;

/** M62.03 One order whose customer has to be told something now. Added by hand (batch 37). */
final class WaitingItem
{
    /** Why no SMS goes: off, no_mobile, opted_out, not_agreed, failed; null = it goes by itself. */
    public ?string $noSms = null;

    public function __construct(
        public readonly TailorOrder $order,
        public readonly string $kind,
        /** Whole days since the clothes are ready. */
        public readonly int $days,
        /** Pieces that are here and done. */
        public readonly int $pieces,
        public readonly int $due,
    ) {}

    public function mobile(): ?string
    {
        return filled($this->order->party?->mobile) ? (string) $this->order->party->mobile : null;
    }
}
