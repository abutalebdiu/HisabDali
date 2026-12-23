<?php

namespace App\Modules\AdPackages\Support;

use RuntimeException;

/** Something AdPackageOrders, AdPackages or AdShops refuses; the words are lang ad_package.errors.<reason>. Added by hand (batch 22). */
final class AdPackageException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'package')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('ad_package.errors.'.$this->reason, $this->values);
    }
}
