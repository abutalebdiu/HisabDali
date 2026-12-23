<?php

namespace App\Modules\CityBus\Support;

use RuntimeException;

/** Something the pages of a bus refuse; the words are lang city_bus.errors.<reason> or bus_shares.errors.<reason>. Added by hand (batch 26). */
final class BusException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'sheet', private readonly string $book = 'city_bus')
    {
        parent::__construct($reason);
    }

    /** @param array<string, mixed> $values */
    public static function share(string $reason, array $values = [], string $field = 'share'): self
    {
        return new self($reason, $values, $field, 'bus_shares');
    }

    public function userMessage(): string
    {
        return (string) __($this->book.'.errors.'.$this->reason, $this->values);
    }
}
