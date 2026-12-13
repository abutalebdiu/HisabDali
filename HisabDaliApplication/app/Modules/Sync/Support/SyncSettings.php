<?php

namespace App\Modules\Sync\Support;

/**
 * M25.05 / M31.04 sync settings from config('hisabdali.sync.*'), with the
 * batch-8 defaults below until the lead copies them into config/hisabdali.php
 * (batch report, CONFIG). Agent D's queue keys (idempotency, conflicts) live in
 * the same block; read every key only through ::get(). Added by hand.
 */
final class SyncSettings
{
    public const DEFAULTS = [
        // FR-M25.05-07 / BR-M25.05-03: transaction history kept on the phone.
        'history_days' => 400,
        // A cursor older than this needs a full download (AC-M25.05-05, BR-M26.06-02);
        // tombstones are kept as long.
        'tombstone_days' => 90,
        // Pull page size: [min, max]; default = max (SRS M25.05 §2 "50–500, 500").
        'pull_limit' => [50, 500],
        // Rows changed in the last N seconds wait for the next pull, so a row
        // saved by a transaction that has not committed yet is not skipped
        // (stand-in for the (txid, seq) horizon of BR-M25.05-02).
        'pull_lag_seconds' => 2,
        // §3.0.6 batch limits are Agent D's batch_max_ops / batch_max_bytes (SyncQueueSettings).
        // Requests per device (or user when no device id) per minute; RATE_LIMITED above.
        'push_rate_per_minute' => 30,
        'pull_rate_per_minute' => 60,
        // FR-M31.04-11: the "limited mode" hook. False = always pass in R1.
        'block_push_when_limited' => false,
        // Push must be a JSON body (keeps a cross-site form from posting with the session).
        'require_json' => true,
        // Platform used for the app version check when the app sends none.
        'default_platform' => 'android',
        // The phone's queue settings (retry_seconds, background_minutes …) are Agent D's
        // keys in the same block, read through SyncQueueSettings and sent in the pull config.
        // Extra or changed entities: entity => definition (same shape as SyncEntities).
        'entities' => [],
        // Entities switched off for sync without a code change: list of keys.
        'disabled_entities' => [],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.sync.'.$key, data_get(self::DEFAULTS, $key));
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = array_values((array) self::get($key));

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }

    /** First day of the history window (FR-M25.05-07), Y-m-d in Asia/Dhaka. */
    public static function historyFrom(): string
    {
        return now('Asia/Dhaka')->subDays((int) self::get('history_days'))->toDateString();
    }
}
