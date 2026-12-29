<?php

namespace App\Modules\EventPackages\Support;

use RuntimeException;

/** Something the pages of packages refuse; the words are lang event_packages.errors.<reason>. Added by hand (batch 40). */
final class PackageException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('event_packages.errors.'.$this->reason, $this->values);
    }
}
