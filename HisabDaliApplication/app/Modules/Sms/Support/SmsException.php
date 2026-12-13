<?php

namespace App\Modules\Sms\Support;

use RuntimeException;

/**
 * A change BusinessSms refuses (for example a delivery status on a message
 * that already has one). $key is a key under "sms.errors" in the lang files.
 * Written by hand.
 */
final class SmsException extends RuntimeException
{
    public function __construct(public readonly string $key)
    {
        parent::__construct(__('sms.errors.'.$key));
    }
}
