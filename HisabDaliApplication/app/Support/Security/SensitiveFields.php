<?php

namespace App\Support\Security;

use App\Support\Audit\Mask;
use App\Support\BanglaInput;

/**
 * M26.01 The one list of sensitive fields (SRS R1 Part 2b BR-M26.01-01,
 * Plan rules 7 and 22): which field of which table is encrypted, which has
 * a lookup hash, which keeps its last 4 characters for display, and how it
 * leaves the system in an export. Read from config('hisabdali.security.sensitive_fields'):
 *
 *     'parties' => [
 *         'mobile' => ['kind' => 'mobile', 'hash' => true, 'last4' => true, 'export' => 'mask'],
 *     ],
 *
 * kind   mobile | nid | bank_account | secret | text — how the value is
 *        normalized before hashing (BR-M26.01-02) and masked;
 * hash   true: a "<field>_hash" column (HMAC-SHA256) for lookups and unique indexes;
 * last4  true: a "<field>_last4" column shown on screens;
 * export mask (last 4 only, the default), drop (left out) or plain (shown
 *        whole: only for the person's own data export, M26.07).
 *
 * The encrypted value itself lives in "<field>_enc" (EncryptedWithHash,
 * EncryptsSensitive). Columns can be renamed per field with 'enc_column',
 * 'hash_column', 'last4_column'.
 */
class SensitiveFields
{
    public const KINDS = ['mobile', 'nid', 'bank_account', 'secret', 'text'];

    public const EXPORTS = ['mask', 'drop', 'plain'];

    /** @return array<string, array<string, array<string, mixed>>> table => field => spec */
    public static function all(): array
    {
        $all = [];

        foreach ((array) config('hisabdali.security.sensitive_fields', []) as $table => $fields) {
            foreach ((array) $fields as $field => $spec) {
                $all[(string) $table][(string) $field] = self::spec((string) $field, (array) $spec);
            }
        }

        return $all;
    }

    /** @return array<string, array<string, mixed>> field => spec for one table */
    public static function for(string $table): array
    {
        return self::all()[$table] ?? [];
    }

    public static function isSensitive(string $table, string $field): bool
    {
        return isset(self::for($table)[$field]);
    }

    /** @return array<string, mixed>|null */
    public static function field(string $table, string $field): ?array
    {
        return self::for($table)[$field] ?? null;
    }

    /**
     * Every stored column a sensitive field uses (for the FR-M26.01-09 test,
     * audit and log scrubbing). @return list<string>
     */
    public static function storedColumns(string $table): array
    {
        $columns = [];

        foreach (self::for($table) as $spec) {
            $columns[] = $spec['enc_column'];

            if ($spec['hash']) {
                $columns[] = $spec['hash_column'];
            }
        }

        return $columns;
    }

    /**
     * The value as it is hashed (BR-M26.01-02): a mobile number as E.164
     * ("০১৭১১-০০০০০১" → "+8801711000001"), an NID or a bank or wallet number
     * as digits only, other text trimmed.
     */
    public static function normalize(string $kind, ?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) BanglaInput::digits($value));

        if ($value === '') {
            return null;
        }

        return match ($kind) {
            'mobile' => (string) BanglaInput::mobile($value),
            'nid', 'bank_account' => preg_replace('/\D/', '', $value) ?? '',
            default => $value,
        };
    }

    /** Last 4 characters of the normalized value, or null. */
    public static function last4(string $kind, ?string $value): ?string
    {
        $normal = self::normalize($kind, $value);

        return $normal === null || $normal === '' ? null : mb_substr($normal, -4);
    }

    /**
     * A value as screens and exports may show it: "•••••••0001" for a
     * mobile, "••••1234" for an NID or bank number, "••••" for a secret.
     */
    public static function mask(string $kind, ?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        return match ($kind) {
            'mobile' => Mask::mobile($value),
            'secret' => Mask::DOTS,
            default => Mask::DOTS.(self::last4($kind, $value) ?? ''),
        };
    }

    /**
     * One row of an export (CSV, Excel, PDF) with its sensitive fields
     * masked, dropped or kept as the list says. Encrypted and hash columns
     * are always dropped.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public static function forExport(string $table, array $row, bool $ownData = false): array
    {
        foreach (self::for($table) as $field => $spec) {
            unset($row[$spec['enc_column']], $row[$spec['hash_column']]);

            if (! array_key_exists($field, $row)) {
                continue;
            }

            $export = $spec['export'] === 'plain' && ! $ownData ? 'mask' : $spec['export'];

            if ($export === 'drop') {
                unset($row[$field]);
            } elseif ($export === 'mask') {
                $row[$field] = self::mask($spec['kind'], $row[$field] === null ? null : (string) $row[$field]);
            }
        }

        return $row;
    }

    /** @param array<string, mixed> $spec @return array<string, mixed> */
    private static function spec(string $field, array $spec): array
    {
        $kind = in_array($spec['kind'] ?? null, self::KINDS, true) ? $spec['kind'] : 'text';

        return [
            'kind' => $kind,
            'hash' => (bool) ($spec['hash'] ?? false),
            'last4' => (bool) ($spec['last4'] ?? false),
            'export' => in_array($spec['export'] ?? null, self::EXPORTS, true) ? $spec['export'] : 'mask',
            'enc_column' => (string) ($spec['enc_column'] ?? "{$field}_enc"),
            'hash_column' => (string) ($spec['hash_column'] ?? "{$field}_hash"),
            'last4_column' => (string) ($spec['last4_column'] ?? "{$field}_last4"),
        ];
    }
}
