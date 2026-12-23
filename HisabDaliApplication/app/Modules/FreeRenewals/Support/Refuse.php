<?php

namespace App\Modules\FreeRenewals\Support;

use App\Modules\FreeProjects\Support\FreeException;

/** M47.05 What the pages of renewals refuse; the words are lang free_renewals.errors.<reason>. Added by hand (batch 29). */
final class Refuse
{
    /** @param array<string, mixed> $values */
    public static function because(string $reason, array $values = [], string $field = 'form'): FreeException
    {
        return new FreeException($reason, $values, $field, 'free_renewals');
    }
}
