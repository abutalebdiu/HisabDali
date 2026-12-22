<?php

namespace App\Modules\AreaMessages\Support;

use RuntimeException;

/** M22.05 Why a step with a message cannot be taken; the words are area_messages.errors.*. Added by hand (batch 18). */
class AreaMessageException extends RuntimeException
{
    /** @param array<string, string> $with */
    public function __construct(public readonly string $reason, public readonly array $with = [], public readonly string $field = 'state')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('area_messages.errors.'.$this->reason, $this->with);
    }
}
