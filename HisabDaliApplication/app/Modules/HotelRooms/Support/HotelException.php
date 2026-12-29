<?php

namespace App\Modules\HotelRooms\Support;

use RuntimeException;

/** Something the pages of a hotel refuse, said in the user's language: $key is "file.reason" and the words are lang <file>.errors.<reason>, shown at $field. Shared by the modules of M69. Added by hand (batch 41). */
final class HotelException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $key, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($key);
    }

    public function reason(): string
    {
        return substr($this->key, strpos($this->key, '.') + 1);
    }

    public function userMessage(): string
    {
        return (string) __(preg_replace('/\./', '.errors.', $this->key, 1), $this->values);
    }
}
