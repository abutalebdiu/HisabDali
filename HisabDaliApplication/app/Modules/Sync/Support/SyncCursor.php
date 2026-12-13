<?php

namespace App\Modules\Sync\Support;

use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Throwable;

/**
 * M25.05 The pull cursor. The phone stores it and sends it back, and never
 * reads it (BR-M25.05-02: "the cursor is opaque"). Inside, compressed JSON:
 *
 *     v  format version (1)
 *     t  when it was issued (ISO 8601, UTC)
 *     p  entity => position [updated_at, id, tombstone_at, tombstone_id] of the last row sent
 *     s  the entities the person could see when it was issued, so the next
 *        pull can name what was gained (resync_entities) or lost
 *        (purge_entities) without any server-side state (FR-M25.05-08)
 *
 * Stand-in: the SRS cursor is (txid, seq) of sync_changes. That feed needs
 * every module to write sync_changes in its own transaction (FR-M25.05-03),
 * which this batch may not change; positions on updated_at with a short lag
 * (sync.pull_lag_seconds) take its place. Added by hand.
 */
final class SyncCursor
{
    public const VERSION = 1;

    /**
     * @param  array<string, array{0: ?string, 1: ?string, 2: ?string, 3: ?string}>  $positions
     * @param  list<string>  $seen
     */
    public static function encode(array $positions, array $seen, ?CarbonImmutable $issued = null): string
    {
        $json = json_encode([
            'v' => self::VERSION,
            't' => ($issued ?? CarbonImmutable::now('UTC'))->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'p' => (object) $positions,
            's' => array_values($seen),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return rtrim(strtr(base64_encode(gzdeflate($json, 9)), '+/', '-_'), '=');
    }

    /**
     * Empty string or null = first download.
     *
     * @return array{t: ?CarbonImmutable, p: array<string, array{0: ?string, 1: ?string, 2: ?string, 3: ?string}>, s: ?list<string>}
     *
     * @throws InvalidArgumentException a cursor that cannot be read (VALIDATION_FAILED)
     */
    public static function decode(?string $cursor): array
    {
        if ($cursor === null || trim($cursor) === '') {
            return ['t' => null, 'p' => [], 's' => null];
        }

        if (strlen($cursor) > 16384 || preg_match('/^[A-Za-z0-9_-]+$/', $cursor) !== 1) {
            throw new InvalidArgumentException('bad cursor');
        }

        try {
            $raw = base64_decode(strtr($cursor, '-_', '+/'), true);
            $json = $raw === false ? false : @gzinflate($raw);
            $data = $json === false ? null : json_decode($json, true, 8, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            $data = null;
        }

        if (! is_array($data) || ($data['v'] ?? null) !== self::VERSION || ! is_string($data['t'] ?? null)) {
            throw new InvalidArgumentException('bad cursor');
        }

        try {
            $issued = CarbonImmutable::parse($data['t'])->utc();
        } catch (Throwable) {
            throw new InvalidArgumentException('bad cursor');
        }

        $positions = [];
        foreach ((array) ($data['p'] ?? []) as $entity => $position) {
            $position = array_values((array) $position);
            $positions[(string) $entity] = [
                self::str($position[0] ?? null), self::str($position[1] ?? null),
                self::str($position[2] ?? null), self::str($position[3] ?? null),
            ];
        }

        $seen = isset($data['s']) && is_array($data['s']) ? array_values(array_map('strval', $data['s'])) : null;

        return ['t' => $issued, 'p' => $positions, 's' => $seen];
    }

    private static function str(mixed $value): ?string
    {
        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }
}
