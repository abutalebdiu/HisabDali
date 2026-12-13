<?php

namespace App\Modules\DataExports\Support;

use RuntimeException;

/**
 * M26.07 A refused export request or download, with the SRS error code
 * (RATE_LIMITED, FORBIDDEN, VALIDATION_FAILED, INVALID_TRANSITION,
 * NOT_FOUND) and the message to show. Added by hand.
 */
final class ExportException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }
}
