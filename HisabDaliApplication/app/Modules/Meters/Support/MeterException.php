<?php

namespace App\Modules\Meters\Support;

/**
 * A meter rule refused the step (MSG-M13.14-*, meter_tree, unique ...).
 * The message is a lang key with its values; field is the form field to
 * show it under. Added by hand.
 */
final class MeterException extends \RuntimeException
{
    /** @param array<string, mixed> $params */
    public function __construct(public readonly string $key, public readonly array $params = [], public readonly ?string $fieldName = null)
    {
        parent::__construct($key);
    }

    public function userMessage(): string
    {
        return (string) __($this->key, $this->params);
    }

    public function field(): string
    {
        return $this->fieldName ?? 'reading_value';
    }
}
