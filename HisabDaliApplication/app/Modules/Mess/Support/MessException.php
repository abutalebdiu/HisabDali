<?php

namespace App\Modules\Mess\Support;

use RuntimeException;

/** Something of a mess that cannot be done, in plain words: a key of mess.errors, or a whole key of another file ("mess_money.errors.closed"). field = where the form shows it. Added by hand (batch 33). */
class MessException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $key, public readonly string $field = 'form', public readonly array $values = [])
    {
        parent::__construct((string) __(str_contains($key, '.') ? $key : 'mess.errors.'.$key, $values));
    }
}
