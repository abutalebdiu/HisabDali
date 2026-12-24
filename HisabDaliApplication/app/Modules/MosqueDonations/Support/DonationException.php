<?php

namespace App\Modules\MosqueDonations\Support;

use RuntimeException;

/** M48.02 Something the pages of donations refuse or ask back; the words are lang mosque_donations.errors.<reason>. Added by hand (batch 30). */
final class DonationException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('mosque_donations.errors.'.$this->reason, $this->values);
    }
}
