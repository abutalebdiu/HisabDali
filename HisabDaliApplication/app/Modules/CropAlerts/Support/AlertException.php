<?php

namespace App\Modules\CropAlerts\Support;

use RuntimeException;

/** Something the alerts refuse; the words are lang crop_alerts.errors.<reason>. Added by hand (batch 25). */
final class AlertException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'alert')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('crop_alerts.errors.'.$this->reason, $this->values);
    }
}
