<?php

namespace App\Modules\Breaches\Support;

use RuntimeException;

/**
 * M26.08 refusal: VALIDATION_FAILED, VERSION_CONFLICT, INVALID_TRANSITION or
 * FORBIDDEN (§10), with the message for the screen and the form field it is
 * about (if any). Added by hand.
 */
final class BreachException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }
}
