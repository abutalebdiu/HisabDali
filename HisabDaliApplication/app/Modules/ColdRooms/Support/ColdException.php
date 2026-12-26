<?php

namespace App\Modules\ColdRooms\Support;

use RuntimeException;

/** Something the pages of the cold storage refuse; the words are lang cold_lots.errors.<reason>. Added by hand (batch 37). */
final class ColdException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('cold_lots.errors.'.$this->reason, $this->values);
    }
}
