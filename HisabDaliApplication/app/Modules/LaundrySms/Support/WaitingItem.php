<?php

namespace App\Modules\LaundrySms\Support;

use App\Modules\LaundryOrders\Models\LaundryOrder;

/** M43.06 One order whose customer has to be told something now. Added by hand (batch 27). */
final class WaitingItem
{
    /** Why no SMS goes: off, nobody (no account), no_mobile, opted_out, not_agreed, failed; null = it goes by itself. */
    public ?string $noSms = null;

    public function __construct(
        public readonly LaundryOrder $order,
        public readonly string $kind,
        /** Whole days since the clothes are ready. */
        public readonly int $days,
        /** Pieces that are here and done. */
        public readonly int $pieces,
        public readonly int $due,
    ) {}

    public function mobile(): ?string
    {
        return filled($this->order->mobile) ? (string) $this->order->mobile : (filled($this->order->party?->mobile) ? (string) $this->order->party->mobile : null);
    }
}
