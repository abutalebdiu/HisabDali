<?php

namespace App\Modules\MosqueAssets\Support;

use RuntimeException;

/** Something the assets of a mosque refuse; the words are lang mosque_assets.errors.<reason>. Added by hand (batch 30). */
final class AssetsException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('mosque_assets.errors.'.$this->reason, $this->values);
    }
}
