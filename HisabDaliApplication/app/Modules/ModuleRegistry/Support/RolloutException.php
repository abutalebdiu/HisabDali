<?php

namespace App\Modules\ModuleRegistry\Support;

use RuntimeException;

/** M24.10 A step of the rollout that cannot be done, with a sentence for the admin (lang modules.errors.*). Added by hand (batch 49). */
final class RolloutException extends RuntimeException
{
    /** @param array<string, string> $replace */
    public function __construct(public readonly string $key, public readonly array $replace = [])
    {
        parent::__construct($key);
    }

    public function userMessage(): string
    {
        return (string) __('modules.errors.'.$this->key, $this->replace);
    }
}
