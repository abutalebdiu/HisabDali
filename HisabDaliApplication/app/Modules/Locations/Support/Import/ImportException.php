<?php

namespace App\Modules\Locations\Support\Import;

use RuntimeException;

/** M03.05 A refusal with words for the admin (lang location_imports.errors.*). Added by hand (batch 50). */
final class ImportException extends RuntimeException
{
    /** @param array<string, string|int> $with */
    public static function of(string $key, array $with = []): self
    {
        return new self(__('location_imports.errors.'.$key, $with));
    }
}
