<?php

namespace App\Modules\SystemHealth\Support;

use RuntimeException;

/**
 * An admin action on an alert that cannot be done. $reason is a key of
 * system_health.alert_errors (changed = VERSION_CONFLICT, MSG-M26.03-08;
 * silence_too_long = MSG-M26.03-07 ...). Added by hand.
 */
final class AlertActionException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $vars = [])
    {
        parent::__construct('alert action refused: '.$reason);
    }

    public function userMessage(): string
    {
        return __('system_health.alert_errors.'.$this->reason, $this->vars);
    }
}
