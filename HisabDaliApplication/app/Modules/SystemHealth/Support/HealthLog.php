<?php

namespace App\Modules\SystemHealth\Support;

use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;

/**
 * The log channels of M26.03: the named channel when config/logging.php
 * has it (the "monitor" and "alerts" channels of the SHARED CHANGES), else
 * the default channel, so nothing breaks before the lead adds them.
 * Added by hand.
 */
final class HealthLog
{
    public static function channel(?string $name): LoggerInterface
    {
        if ($name !== null && $name !== '' && is_array(config('logging.channels.'.$name))) {
            return Log::channel($name);
        }

        return Log::channel();
    }
}
