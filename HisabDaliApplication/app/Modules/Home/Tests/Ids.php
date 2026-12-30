<?php

namespace App\Modules\Home\Tests;

/**
 * Rows written out as text, without the random ids, hashes and encrypted
 * values in them: now and then one holds the very digits of a sum or a year
 * that a test looks for.
 * Everything else stays. Added by hand (batch 34).
 */
final class Ids
{
    public static function without(string|false $rows): string
    {
        return (string) preg_replace('/\b(?:[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}|[0-9a-f]{40,64})\b|k:[0-9a-f]{8}:eyJpdiI6[A-Za-z0-9+\/\\\\=]*/i', '#', (string) $rows);
    }
}
