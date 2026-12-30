<?php

namespace App\Modules\Sync\Support;

use App\Models\Business;
use App\Modules\Sync\Models\SyncReceipt;
use App\Support\Sync\ClientId;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * M25.03 Op-level duplicate prevention (FR-M25.03-01, -02, -11; sync
 * contract, batch 8). Added by hand.
 *
 *     if ($stored = Idempotency::seen($business, $clientUuid)) {
 *         return $stored;                   // the answer first given, not run again
 *     }
 *     $result = …run the change…;
 *     Idempotency::remember($business, $clientUuid, $result);
 *
 * seen() returns only FINAL answers that are younger than receipt_days (30):
 * applied (and duplicate), conflict, and rejected for a field or rule error.
 * An answer with a held code (MODULE_DISABLED, BUSINESS_SUSPENDED,
 * TOKEN_EXPIRED, APP_VERSION_UNSUPPORTED), SERVER_ERROR or RATE_LIMITED is
 * stored for support but never replayed, so the same change runs again when
 * it comes back. After 30 days the record-level check of FR-ID-03
 * (HasClientId) still stops a second record.
 *
 * remember() writes or replaces the answer: a final answer is never
 * replaced by a later one (the first answer wins, AC-M25.03-01); a
 * non-final one is replaced. Two copies arriving at once: the unique index
 * (business_id, client_uuid) keeps the first.
 */
final class Idempotency
{
    /** Error codes that are not final: the change is processed again when it comes back. */
    public const NOT_FINAL = ['MODULE_DISABLED', 'BUSINESS_SUSPENDED', 'BUSINESS_LIMITED', 'TOKEN_EXPIRED', 'UNAUTHENTICATED', 'DEVICE_REVOKED', 'APP_VERSION_UNSUPPORTED', 'SERVER_ERROR', 'RATE_LIMITED'];

    /** The stored final answer to this change, or null when it must run (again). @return array<string, mixed>|null */
    public static function seen(Business $b, string $clientUuid): ?array
    {
        if (! ClientId::isValid($clientUuid)) {
            return null;
        }

        $row = SyncReceipt::query()
            ->where('business_id', $b->getKey())
            ->where('client_uuid', strtolower($clientUuid))
            ->where('is_final', true)
            ->where('created_at', '>=', self::oldest())
            ->first();

        return $row ? (array) $row->result : null;
    }

    /**
     * Store the answer given to a change.
     *
     * @param  array<string, mixed>  $result  SyncInbox's answer; may carry '_entity', '_op', '_user_id', '_device_uuid',
     *                                        '_payload_hash', '_client_time' (kept in columns, never in the stored answer)
     */
    public static function remember(Business $b, string $clientUuid, array $result): void
    {
        if (! ClientId::isValid($clientUuid)) {
            return;
        }

        $clientUuid = strtolower($clientUuid);
        $meta = [];
        foreach (array_keys($result) as $key) {
            if (is_string($key) && str_starts_with($key, '_')) {
                $meta[$key] = $result[$key];
                unset($result[$key]);
            }
        }

        $final = self::isFinal($result);
        $values = [
            'user_id' => $meta['_user_id'] ?? null,
            'device_uuid' => ClientId::isValid($meta['_device_uuid'] ?? null) ? strtolower($meta['_device_uuid']) : null,
            'entity' => mb_substr((string) ($meta['_entity'] ?? 'unknown'), 0, 40),
            'op' => in_array($meta['_op'] ?? null, SyncInbox::OPS, true) ? $meta['_op'] : 'create',
            'status' => in_array($result['status'] ?? null, ['applied', 'duplicate', 'conflict', 'rejected'], true) ? $result['status'] : 'rejected',
            'error_code' => isset($result['error_code']) ? mb_substr((string) $result['error_code'], 0, 40) : null,
            'record_id' => isset($result['server_id']) ? mb_substr((string) $result['server_id'], 0, 64) : null,
            'version' => isset($result['version']) ? (int) $result['version'] : null,
            'flags' => array_values((array) ($result['flags'] ?? [])),
            'merged_fields' => isset($result['merged_fields']) ? array_values((array) $result['merged_fields']) : null,
            'conflict' => isset($result['conflict']) ? (array) $result['conflict'] : null,
            'noop' => (bool) ($result['noop'] ?? false),
            'is_final' => $final,
            'payload_hash' => is_string($meta['_payload_hash'] ?? null) ? $meta['_payload_hash'] : null,
            'result' => $result,
            'client_time' => self::time($meta['_client_time'] ?? null),
        ];

        $existing = SyncReceipt::query()->where('business_id', $b->getKey())->where('client_uuid', $clientUuid)->first();

        if ($existing) {
            // The first final answer stays; a stale or non-final one is replaced.
            if ($existing->is_final && $existing->created_at?->gte(self::oldest())) {
                return;
            }

            $existing->forceFill($values + ['created_at' => now()])->save();

            return;
        }

        try {
            DB::transaction(function () use ($b, $clientUuid, $values) {
                $row = new SyncReceipt;
                $row->forceFill($values + ['business_id' => $b->getKey(), 'client_uuid' => $clientUuid])->save();
            });
        } catch (UniqueConstraintViolationException) {
            // The same change was stored by a request running at the same moment: its answer stays.
        }
    }

    /** Final answers are replayed; held codes, SERVER_ERROR and RATE_LIMITED are not (FR-M25.03-11). @param array<string, mixed> $result */
    public static function isFinal(array $result): bool
    {
        if (($result['status'] ?? null) !== 'rejected') {
            return true;
        }

        return ! in_array($result['error_code'] ?? null, self::NOT_FINAL, true);
    }

    /** Delete answers older than receipt_days (daily, routes/console.php). Returns rows deleted. */
    public static function purge(?CarbonInterface $now = null): int
    {
        return \App\Support\Privacy\Retention::free(SyncReceipt::query(), 'sync_results', 'business_id', ['user_id'])->where('created_at', '<', \App\Support\Privacy\Retention::before('sync_results', self::oldest($now), $now))->delete();
    }

    private static function oldest(?CarbonInterface $now = null): CarbonInterface
    {
        return ($now ?? now())->copy()->subDays(max(1, (int) SyncQueueSettings::get('receipt_days')));
    }

    private static function time(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return \Carbon\CarbonImmutable::parse($value)->utc()->toDateTimeString();
        } catch (\Throwable) {
            return null;
        }
    }
}
