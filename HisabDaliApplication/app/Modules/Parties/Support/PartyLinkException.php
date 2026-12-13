<?php

namespace App\Modules\Parties\Support;

/**
 * A refusal of a party link step, with its language key under
 * party_links.msg (MSG-M10.03-xx) and the API-style code (link_pending,
 * rate_limited, invalid_transition ...). Added by hand (batch 8).
 */
final class PartyLinkException extends \RuntimeException
{
    public function __construct(public readonly string $rule, public readonly array $values = [], public readonly string $codeKey = 'validation_failed')
    {
        parent::__construct($rule);
    }

    public function userMessage(): string
    {
        return (string) __('party_links.msg.'.$this->rule, $this->values);
    }
}
