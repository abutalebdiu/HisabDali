<?php

namespace App\Modules\ServiceProviders\Support;

use RuntimeException;

/** Something the page of a provider refuses; the words are lang service_providers.errors.<reason>. Added by hand (batch 22). */
final class ServiceProviderException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'provider')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('service_providers.errors.'.$this->reason, $this->values);
    }
}
