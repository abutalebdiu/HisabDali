<?php

namespace App\Modules\ExpiryWatch\Support;

use App\Support\FieldRules;

/**
 * M60.04 The tick and the word with which feed that is out of date is sold
 * all the same, for the sale form and the credit of a farmer
 * (expiry_watch::partials.knowingly). SaleBuilder keeps the word on the lines;
 * who may is asked by SaleStops. Added by hand (batch 37).
 */
final class Knowingly
{
    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return ['expired_ok' => ['nullable', 'boolean'], 'expired_note' => ['nullable', 'required_if_accepted:expired_ok', ...FieldRules::shortText(200)]];
    }

    /** The word, only when it is ticked. @param array<string, mixed> $data */
    public static function note(array $data): ?string
    {
        return empty($data['expired_ok']) || blank($data['expired_note'] ?? null) ? null : (string) $data['expired_note'];
    }
}
