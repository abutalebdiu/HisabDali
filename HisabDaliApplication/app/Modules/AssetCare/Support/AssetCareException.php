<?php

namespace App\Modules\AssetCare\Support;

use RuntimeException;

/** Something the services or holders of assets refuse; the words are lang asset_care.errors.<reason>. Added by hand (batch 21). */
final class AssetCareException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'asset')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('asset_care.errors.'.$this->reason, $this->values);
    }
}
