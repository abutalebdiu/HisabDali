<?php

namespace App\Modules\EidSeasons\Support;

use RuntimeException;

/** Something the seasons of a shop refuse; the words are lang eid_seasons.errors.<reason>. Added by hand (batch 38). */
final class SeasonException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('eid_seasons.errors.'.$this->reason, $this->values);
    }
}
