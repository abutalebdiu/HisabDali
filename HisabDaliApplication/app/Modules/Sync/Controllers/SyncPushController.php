<?php

namespace App\Modules\Sync\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\User;
use App\Modules\AccountSecurity\Models\UserDevice;
use App\Modules\Sync\Models\SyncDeviceState;
use App\Modules\Sync\Support\SyncEntities;
use App\Modules\Sync\Support\SyncErrors;
use App\Modules\Sync\Support\SyncInbox;
use App\Modules\Sync\Support\SyncQueueSettings;
use App\Modules\Sync\Support\SyncScope;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * M25.05 / M31.04 POST panel/api/sync/push (route name panel.api_sync_push).
 * Added by hand. Takes either shape (API.md):
 *
 *   contract  {device_uuid, changes: [{entity, op: create|update|delete, client_uuid,
 *              base_version, data, client_time, record_id?, base_values?, resolves_client_uuid?, depends_on?}]}
 *   SRS §3.0.6 {batch_id, device_id, app_build, ops: [{op_id, entity, action, id, base_version,
 *              device_time, payload, depends_on, base_values?, resolves_op_id?}]}
 *
 * For each change, in order: shape check; depends_on (an op of this batch
 * that was not applied → DEPENDENCY_REJECTED, nothing written); the
 * entity's module and the action's permission for this record
 * (SyncScope::pushBlock: MODULE_DISABLED is held on the phone, FORBIDDEN,
 * UNKNOWN_ENTITY, UNSUPPORTED_ACTION, FR-M31.04-05); then Agent D's
 * SyncInbox::apply(), which is idempotent and resolves conflicts and calls
 * the entity's writer. archive, transition and reverse go to SyncInbox as
 * update (status) and delete (BaseWriter's mapping).
 *
 * Answer: {results: [...], server_time, batch_id}. Each result carries
 * D's fields (client_uuid, status, server_id, version, error, conflict,
 * error_code …) and op_id, entity and action.
 */
class SyncPushController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var Business $business */
        $business = CurrentBusiness::get();
        /** @var User $user */
        $user = $request->user();

        $body = (array) $request->json()->all();
        $srs = array_key_exists('ops', $body);
        $changes = $srs ? ($body['ops'] ?? null) : ($body['changes'] ?? null);

        if (! is_array($changes) || ! array_is_list($changes)) {
            return SyncErrors::response(SyncErrors::VALIDATION_FAILED, ['fields' => ['changes' => __('sync.errors.changes_list')]], __('sync.errors.changes_list'));
        }

        $maxOps = (int) SyncQueueSettings::get('batch_max_ops');
        $maxBytes = (int) SyncQueueSettings::get('batch_max_bytes');

        if (($maxOps > 0 && count($changes) > $maxOps) || ($maxBytes > 0 && strlen((string) $request->getContent()) > $maxBytes)) {
            return SyncErrors::response(SyncErrors::VALIDATION_FAILED, ['max_ops' => $maxOps, 'max_bytes' => $maxBytes], __('sync.errors.batch_too_big', ['n' => $maxOps]));
        }

        $deviceUuid = $request->attributes->get('sync.device_uuid') ?? self::str($body['device_uuid'] ?? $body['device_id'] ?? null);
        $batchId = self::str($body['batch_id'] ?? null) ?? (string) Str::uuid7();
        $results = [];
        $outcome = []; // op id => status, for depends_on
        $counts = ['applied' => 0, 'duplicate' => 0, 'conflict' => 0, 'rejected' => 0];

        foreach ($changes as $raw) {
            $change = is_array($raw) ? self::normalize($raw, $srs, $deviceUuid) : null;
            $result = $change === null
                ? self::rejected(is_array($raw) ? $raw : [], SyncErrors::VALIDATION_FAILED, __('sync.errors.change_shape'))
                : self::one($business, $user, $change, $outcome);

            $results[] = $result;
            $counts[$result['status']] = ($counts[$result['status']] ?? 0) + 1;

            if ($change !== null && $change['op_id'] !== '') {
                $outcome[$change['op_id']] = $result['status'];
                $outcome[$change['client_uuid']] = $result['status'];
            }
        }

        self::remember($request, $business, $user, $deviceUuid, $counts, $body);

        try {
            Audit::record('core.sync.batch.received', null,
                summary: __('sync.audit.batch', ['n' => count($results), 'applied' => $counts['applied']], 'bn'),
                meta: ['batch_id' => $batchId, 'device_uuid' => $deviceUuid, 'counts' => $counts],
                business: $business, actor: $user);
        } catch (Throwable) {
            // The audit never stops the answer.
        }

        return response()->json([
            'batch_id' => $batchId,
            'results' => $results,
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /**
     * One change in the contract shape plus op_id and action (create, update, archive, delete, reverse, transition).
     *
     * @return array<string, mixed>|null null = not a change
     */
    public static function normalize(array $raw, bool $srs, ?string $deviceUuid): ?array
    {
        $entity = self::str($raw['entity'] ?? null);

        if ($entity === null) {
            return null;
        }

        $data = $raw[$srs ? 'payload' : 'data'] ?? ($raw['data'] ?? $raw['payload'] ?? []);

        if (! is_array($data)) {
            return null;
        }

        $action = strtolower((string) ($raw['action'] ?? $raw['op'] ?? ''));
        $opId = strtolower((string) (self::str($raw['op_id'] ?? null) ?? self::str($raw['client_uuid'] ?? null) ?? ''));
        $recordId = self::str($raw['id'] ?? $raw['record_id'] ?? null);

        if (! in_array($action, SyncEntities::ACTIONS, true) || ! Str::isUuid($opId)) {
            return null;
        }

        // The brief's three ops: a status alone is an archive or a transition, a delete of a posted entry its reversal.
        if (! $srs || ! isset($raw['action'])) {
            $action = self::actionOf($entity, $action, $data);
        }

        [$op, $data] = match ($action) {
            'archive' => ['update', ['status' => 'archived'] + $data],
            'transition' => ['update', ['status' => $data['to'] ?? $data['status'] ?? null] + $data],
            'reverse' => ['delete', $data],
            default => [$action, $data],
        };

        // A create is keyed by the record's own id (FR-ID-02); every other op by its op id.
        $clientUuid = $action === 'create' ? strtolower((string) ($recordId ?? $opId)) : $opId;

        if (! Str::isUuid($clientUuid)) {
            return null;
        }

        unset($data['to']);

        return array_filter([
            'entity' => $entity,
            'op' => $op,
            'action' => $action,
            'op_id' => $opId,
            'client_uuid' => $clientUuid,
            'record_id' => $action === 'create' ? null : ($recordId !== null ? strtolower($recordId) : self::str($data['id'] ?? null)),
            'base_version' => is_numeric($raw['base_version'] ?? null) ? (int) $raw['base_version'] : null,
            'base_values' => is_array($raw['base_values'] ?? null) ? $raw['base_values'] : null,
            'resolves_client_uuid' => self::str($raw['resolves_client_uuid'] ?? $raw['resolves_op_id'] ?? null),
            'data' => $data,
            'device_uuid' => $deviceUuid,
            'client_time' => self::str($raw['client_time'] ?? $raw['device_time'] ?? null),
            'depends_on' => array_values(array_filter(array_map(fn ($d) => is_string($d) ? strtolower($d) : null, (array) ($raw['depends_on'] ?? [])))),
        ], fn ($v) => $v !== null) + ['data' => [], 'depends_on' => []];
    }

    /** The SRS action of a contract op. */
    public static function actionOf(string $entity, string $op, array $data): string
    {
        if ($op === 'update' && is_string($data['status'] ?? null) && $data['status'] !== '') {
            $rest = array_diff_key($data, array_flip(['status', 'to', 'on', 'reason', 'id']));

            if ($rest === []) {
                return $data['status'] === 'archived' ? 'archive' : 'transition';
            }
        }

        if ($op === 'delete' && SyncEntities::writer($entity)?->reverses()) {
            return 'reverse';
        }

        return $op;
    }

    /** @param  array<string, string>  $outcome  @return array<string, mixed> */
    private static function one(Business $business, User $user, array $change, array $outcome): array
    {
        if ($change['action'] === 'transition' && ! is_string($change['data']['status'] ?? null)) {
            return self::rejected($change, SyncErrors::VALIDATION_FAILED, __('sync.errors.to_required'), ['errors' => ['to' => [__('sync.errors.to_required')]]]);
        }

        foreach ($change['depends_on'] as $dep) {
            if (isset($outcome[$dep]) && ! in_array($outcome[$dep], ['applied', 'duplicate'], true)) {
                return self::rejected($change, SyncErrors::DEPENDENCY_REJECTED, __('sync.errors.dependency_rejected'));
            }
        }

        // The record's type decides its module and keys (voucher_type, asset_type, operation_type).
        $facts = $change['data'];
        if ($change['action'] !== 'create' && ($writer = SyncEntities::writer($change['entity'])) && isset($change['record_id'])) {
            $record = $writer->find($business, (string) $change['record_id']);
            $facts = $record ? array_replace($facts, $writer->describe($record)) : $facts;
        }

        if (($code = SyncScope::pushBlock($business, $user, $change['entity'], $change['action'], $facts)) !== null) {
            return self::rejected($change, $code, SyncErrors::message($code), $code === SyncErrors::MODULE_DISABLED
                ? ['module' => SyncEntities::moduleFor($change['entity'], $facts, $change['action']), 'held' => true] : []);
        }

        try {
            $result = SyncInbox::apply($business, $user, $change);
        } catch (Throwable $e) {
            Log::error('Sync push failed', ['entity' => $change['entity'], 'op_id' => $change['op_id'], 'error' => $e->getMessage()]);
            $result = self::rejected($change, SyncErrors::SERVER_ERROR, SyncErrors::message(SyncErrors::SERVER_ERROR), ['trace_id' => SyncErrors::traceId()]);
        }

        return ['op_id' => $change['op_id'], 'entity' => $change['entity'], 'action' => $change['action']] + $result;
    }

    /** @return array<string, mixed> */
    private static function rejected(array $change, string $code, string $message, array $extra = []): array
    {
        $opId = self::str($change['op_id'] ?? $change['client_uuid'] ?? null);

        return [
            'op_id' => $opId,
            'entity' => self::str($change['entity'] ?? null),
            'action' => self::str($change['action'] ?? $change['op'] ?? null),
            'client_uuid' => self::str($change['client_uuid'] ?? null) ?? $opId,
            'status' => 'rejected',
            'server_id' => null,
            'version' => null,
            'error' => $message,
            'error_code' => $code,
            'conflict' => null,
            'flags' => [],
            'noop' => false,
            'replayed' => false,
            ...$extra,
        ];
    }

    private static function remember(Request $request, Business $business, User $user, ?string $deviceUuid, array $counts, array $body): void
    {
        try {
            $state = SyncDeviceState::withoutGlobalScope('business')->firstOrNew([
                'business_id' => $business->getKey(),
                'user_id' => $user->getKey(),
                'device_uuid' => $deviceUuid ?? SyncDeviceState::WEB,
            ]);
            $build = $request->header('X-App-Build') ?? ($body['app_build'] ?? null);
            $state->forceFill([
                'platform' => $deviceUuid ? (in_array($p = (string) ($request->header('X-App-Platform') ?? $body['platform'] ?? 'android'), ['android', 'ios'], true) ? $p : 'android') : 'web',
                'app_build' => is_numeric($build) ? (int) $build : $state->app_build,
                'last_push_at' => now(),
                'last_push_counts' => $counts,
                'pending_ops' => is_numeric($body['pending_ops'] ?? null) ? (int) $body['pending_ops'] : $state->pending_ops,
            ])->save();

            if ($deviceUuid && Str::isUuid($deviceUuid)) {
                UserDevice::query()->where('user_id', $user->getKey())->where('device_uuid', $deviceUuid)->whereNull('revoked_at')
                    ->update(['last_push_at' => now()]);

                if (is_numeric($body['open_conflicts'] ?? null) && class_exists(\App\Modules\Sync\Support\SyncConflicts::class)) {
                    \App\Modules\Sync\Support\SyncConflicts::deviceReported($business, $user, $deviceUuid, (int) $body['open_conflicts']);
                }
            }
        } catch (Throwable $e) {
            Log::warning('Sync device state not saved', ['error' => $e->getMessage()]);
        }
    }

    private static function str(mixed $value): ?string
    {
        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }
}
