<?php

namespace App\Modules\VetVaccines\Support;

use App\Modules\Parties\Models\Party;
use App\Modules\VetVaccines\Models\VetMessage;

/** M78.03 One owner and one vaccine day of his animals, for the list and the SMS. Added by hand (batch 45). */
final class OwnerDay
{
    /** @param ?string $noSms why no SMS can go to him: no_mobile, opted_out, not_agreed; null = it can */
    public function __construct(public readonly Party $party, public readonly string $day, public readonly int $animals, public readonly ?VetMessage $told, public readonly ?bool $agreed, public readonly ?string $noSms) {}

    public function mobile(): ?string
    {
        return filled($this->party->mobile) ? (string) $this->party->mobile : null;
    }

    /** Told already, by an SMS or a person. */
    public function isTold(): bool
    {
        return $this->told !== null && $this->told->state !== VetMessage::FAILED;
    }
}
