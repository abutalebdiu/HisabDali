<?php

namespace App\Modules\Home\Tests;

/**
 * Rows written out as text, without the random ids and hashes in them: now
 * and then an id holds the very digits of a sum that a test looks for.
 * Everything else stays. Added by hand (batch 34).
 */
final class Ids
{
    public static function without(string|false $rows): string
    {
        return (string) preg_replace('/\b(?:[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}|[0-9a-f]{40,64})\b/i', '#', (string) $rows);
    }
}
