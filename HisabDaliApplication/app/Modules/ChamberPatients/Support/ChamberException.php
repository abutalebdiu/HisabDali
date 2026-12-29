<?php

namespace App\Modules\ChamberPatients\Support;

use RuntimeException;

/** Something the patients, hours and serials of a chamber refuse, or ask first ($asks: a yes in the field $field goes on); the words are lang <words>.errors.<reason>. Added by hand (batch 44). */
final class ChamberException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form', public readonly string $words = 'chamber_serials', public readonly bool $asks = false)
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        // Batch 45: a centre has a few words of its own, the others are those of a chamber.
        if ($this->words === 'diag_patients') {
            return (string) PatientHouses::say(PatientHouses::DIAGNOSTIC, 'errors.'.$this->reason, $this->values);
        }

        return (string) __($this->words.'.errors.'.$this->reason, $this->values);
    }
}
