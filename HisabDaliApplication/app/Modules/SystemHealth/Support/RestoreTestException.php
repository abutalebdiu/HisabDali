<?php

namespace App\Modules\SystemHealth\Support;

use RuntimeException;

/**
 * A restore-test action that cannot be done; $reason is a key of
 * system_health.restore_errors (final, cannot_sign, already_signed,
 * step_up, cannot_destroy). Added by hand.
 */
final class RestoreTestException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('restore test action refused: '.$reason);
    }

    public function userMessage(): string
    {
        return __('system_health.restore_errors.'.$this->reason);
    }
}
