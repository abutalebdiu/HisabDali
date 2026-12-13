<?php

namespace App\Modules\Sync\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Sync\Models\SyncFailure;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * M25.02 Server faults on a phone's change (SERVER_ERROR), counted per
 * change (BR-M25.02-03, FR-M25.02-04, -05). Added by hand.
 *
 *  - record(): one more SERVER_ERROR for this change; logs the error with
 *    its trace id (the "server already logged each SERVER_ERROR with its
 *    trace ID", §11) and marks the row stuck at stuck_after (5). The phone
 *    keeps its own count (QUEUE.md); this copy lets the owner and support
 *    see it and find it by the support code.
 *  - applied(): the same change went through later; the row closes.
 *
 * Not built: NTF-10 posting_error to admins (needs the admin audience in
 * Notifications; batch 8 report).
 */
final class SyncFailures
{
    /** @return array{trace_id: string, attempts: int, stuck: bool, support_code: string} */
    public static function record(Business $b, ?User $u, string $clientUuid, string $entity, string $op, Throwable $e, ?string $deviceUuid = null): array
    {
        $trace = strtoupper(Str::random(10));

        Log::error('Sync change failed on the server', [
            'trace_id' => $trace,
            'business_id' => $b->getKey(),
            'client_uuid' => $clientUuid,
            'entity' => $entity,
            'op' => $op,
            'error' => get_class($e).': '.Str::limit($e->getMessage(), 300),
        ]);

        try {
            $row = SyncFailure::withoutGlobalScope('business')
                ->where('business_id', $b->getKey())->where('client_uuid', $clientUuid)->first();

            $now = now();
            if ($row) {
                $attempts = $row->attempts + 1;
                $row->forceFill([
                    'attempts' => $attempts,
                    'trace_id' => $trace,
                    'error_class' => Str::limit(get_class($e), 117, ''),
                    'last_failed_at' => $now,
                    'stuck' => $attempts >= (int) SyncQueueSettings::get('stuck_after'),
                    'status' => SyncFailure::OPEN,
                ])->save();
            } else {
                $row = new SyncFailure;
                $row->forceFill([
                    'business_id' => $b->getKey(),
                    'client_uuid' => $clientUuid,
                    'user_id' => $u?->getKey(),
                    'device_uuid' => $deviceUuid && Str::isUuid($deviceUuid) ? strtolower($deviceUuid) : null,
                    'entity' => mb_substr($entity, 0, 40),
                    'op' => mb_substr($op, 0, 10),
                    'error_class' => Str::limit(get_class($e), 117, ''),
                    'trace_id' => $trace,
                    'attempts' => 1,
                    'stuck' => 1 >= (int) SyncQueueSettings::get('stuck_after'),
                    'first_failed_at' => $now,
                    'last_failed_at' => $now,
                ])->save();
            }

            return ['trace_id' => $trace, 'attempts' => (int) $row->attempts, 'stuck' => (bool) $row->stuck, 'support_code' => $row->supportCode()];
        } catch (Throwable $inner) {
            Log::error('Sync failure could not be stored', ['trace_id' => $trace, 'error' => $inner->getMessage()]);

            return ['trace_id' => $trace, 'attempts' => 1, 'stuck' => false, 'support_code' => strtoupper(substr(str_replace('-', '', $clientUuid), 0, 8)).'-'.$trace];
        }
    }

    /** The change went through after earlier failures: close its row. */
    public static function applied(Business $b, string $clientUuid): void
    {
        SyncFailure::withoutGlobalScope('business')
            ->where('business_id', $b->getKey())->where('client_uuid', $clientUuid)->where('status', SyncFailure::OPEN)
            ->update(['status' => SyncFailure::APPLIED, 'updated_at' => now()]);
    }
}
