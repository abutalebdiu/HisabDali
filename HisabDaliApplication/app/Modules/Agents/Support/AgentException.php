<?php

namespace App\Modules\Agents\Support;

use RuntimeException;

/** Something the agent service refuses; the words are lang agents.errors.<reason>. Added by hand (batch 17). */
final class AgentException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'agent')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('agents.errors.'.$this->reason, $this->values);
    }
}
