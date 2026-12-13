<?php

namespace App\Support\Sync;

use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * M25.01 Helpers for client-side IDs (see HasClientId):
 *
 *     // in a migration
 *     Schema::table('parties', fn (Blueprint $t) => ClientId::addColumns($t));
 *     // → client_uuid uuid nullable + unique (business_id, client_uuid)
 *
 *     ClientId::hash($payload);       // SHA-256 of the normalized payload (FR-ID-03)
 *     ClientId::isValid($id);         // a UUID (v7 from the phone, any version accepted)
 */
class ClientId
{
    /**
     * Add the client id column and its unique index to a table.
     * Pass $scope null for a platform-wide unique id; $hash true for a
     * client_hash column (64 hex characters).
     */
    public static function addColumns(Blueprint $table, ?string $scope = 'business_id', string $column = 'client_uuid', bool $hash = false): void
    {
        $table->uuid($column)->nullable();

        if ($hash) {
            $table->string('client_hash', 64)->nullable();
        }

        $table->unique($scope !== null ? [$scope, $column] : [$column]);
    }

    public static function isValid(mixed $id): bool
    {
        return is_string($id) && Str::isUuid($id);
    }

    public static function assertValid(mixed $id): void
    {
        if (! self::isValid($id)) {
            throw new InvalidArgumentException('A client id must be a UUID.');
        }
    }

    /**
     * SHA-256 of the payload after normalization: keys sorted at every
     * level, numbers as plain strings ("12500.50" and 12500.5 match),
     * dates as ISO 8601, true/false as "1"/"0".
     *
     * @param  array<string, mixed>  $payload
     */
    public static function hash(array $payload): string
    {
        return hash('sha256', json_encode(self::normalize($payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** One value in a form that compares equal however it was typed or cast. */
    public static function normalize(mixed $value): mixed
    {
        if (is_array($value)) {
            $out = [];

            foreach ($value as $key => $item) {
                $out[$key] = self::normalize($item);
            }

            if (! array_is_list($out)) {
                ksort($out);
            }

            return $out;
        }

        return match (true) {
            $value === null => null,
            is_bool($value) => $value ? '1' : '0',
            is_int($value), is_float($value) => self::number((string) $value),
            $value instanceof DateTimeInterface => $value->format(DATE_ATOM),
            $value instanceof BackedEnum => (string) $value->value,
            is_string($value) && is_numeric($value) => self::number($value),
            is_object($value) && method_exists($value, '__toString') => (string) $value,
            default => is_scalar($value) ? (string) $value : json_encode($value),
        };
    }

    /** "12500.50" → "12500.5", "007" → "7", "1e3" → "1000". */
    private static function number(string $value): string
    {
        if (preg_match('/^(-?)0*(\d+)$/', $value, $m) === 1) {
            return $m[2] === '0' ? '0' : $m[1].$m[2];
        }

        $text = rtrim(rtrim(sprintf('%.6F', (float) $value), '0'), '.');

        return $text === '-0' ? '0' : $text;
    }
}
