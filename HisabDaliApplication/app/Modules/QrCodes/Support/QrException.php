<?php

namespace App\Modules\QrCodes\Support;

use RuntimeException;

/** Something the QR module refuses; the words are lang qr_codes.errors.<reason>. Added by hand (batch 18). */
final class QrException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [])
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('qr_codes.errors.'.$this->reason, $this->values);
    }
}
