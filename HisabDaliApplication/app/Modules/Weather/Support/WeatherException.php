<?php

namespace App\Modules\Weather\Support;

use RuntimeException;

/**
 * M28.01 Why the weather could not be asked or a setting not be saved.
 * "key" is a word of ours (lang weather_admin.faults), never the text of the
 * service or of the connection: both can hold the address with the key.
 * Added by hand (batch 25).
 */
class WeatherException extends RuntimeException
{
    /** Failures that asking again at once cannot mend. */
    private const LASTING = ['no_key', 'key_refused', 'too_many'];

    public function __construct(public readonly string $key, public readonly string $field = 'service', public readonly ?int $status = null)
    {
        parent::__construct('weather.'.$key);
    }

    public function lasts(): bool
    {
        return in_array($this->key, self::LASTING, true);
    }

    public function userMessage(): string
    {
        return (string) __('weather_admin.faults.'.$this->key);
    }
}
