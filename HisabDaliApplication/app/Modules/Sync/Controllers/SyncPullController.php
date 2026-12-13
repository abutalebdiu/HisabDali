<?php

namespace App\Modules\Sync\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\User;
use App\Modules\AccountSecurity\Models\UserDevice;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Sync\Models\SyncDeviceState;
use App\Modules\Sync\Support\SyncCursor;
use App\Modules\Sync\Support\SyncEntities;
use App\Modules\Sync\Support\SyncErrors;
use App\Modules\Sync\Support\SyncGate;
use App\Modules\Sync\Support\SyncQueueSettings;
use App\Modules\Sync\Support\SyncScope;
use App\Modules\Sync\Support\SyncSettings;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * M25.05 / M31.04 GET panel/api/sync/pull (route name panel.api_sync_pull).
 * Added by hand.
 *
 *   ?since= (or cursor=)  the opaque cursor of the last page; empty = first download
 *   &entities=a,b         re-download only these (resync_entities), from an empty cursor
 *   &limit=500            50–500 changes per page (sync.pull_limit)
 *   &format=srs           changes as one list [{entity, action: upsert|delete, record|id}]
 *
 * Answer: {changes: {entity: [rows]}, deletes: {entity: [ids]}, server_time,
 * next_since (= next_cursor), has_more, config: {enabled_modules,
 * resync_entities, purge_entities, hidden_entities, history_from,
 * server_time, settings, messages}}.
 *
 * Only entities whose module is on and whose view key the person holds are
 * read (FR-M25.05-05, FR-M31.04-06). The cursor remembers what the person
 * could see, so the next pull names what was gained (resync_entities,
 * downloaded from the start), lost with the role (purge_entities: the
 * phone deletes them, MSG-M25.05-03) or hidden with its module
 * (hidden_entities: kept, not shown, MSG-M31.04-03). A cursor older than
 * sync.tombstone_days answers resync_entities ["*"] and the first page of
 * a full download (FR-M25.05-08, AC-M25.05-05). A cursor that cannot be
 * read: 422 VALIDATION_FAILED.
 */
class SyncPullController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var Business $business */
        $business = CurrentBusiness::get();
        /** @var User $user */
        $user = $request->user();

        $raw = $request->query('since', $request->query('cursor'));

        try {
            $cursor = SyncCursor::decode(is_string($raw) ? $raw : null);
        } catch (InvalidArgumentException) {
            return SyncErrors::response(SyncErrors::VALIDATION_FAILED, ['fields' => ['cursor' => __('sync.errors.bad_cursor')]], __('sync.errors.bad_cursor'));
        }

        [$min, $max] = SyncSettings::range('pull_limit');
        $limit = $request->query('limit');
        $limit = is_numeric($limit) ? max($min, min($max, (int) $limit)) : $max;

        $visible = SyncScope::visibleEntities($business, $user);
        $wanted = self::wanted($request->query('entities'));
        $positions = $cursor['p'];
        $resync = [];
        $purge = [];
        $hidden = [];

        $tooOld = $cursor['t'] !== null
            && $cursor['t']->lt(CarbonImmutable::now()->subDays((int) SyncSettings::get('tombstone_days')));

        if ($tooOld) {
            // AC-M25.05-05: push first, then download everything again.
            $resync = ['*'];
            $positions = [];
        } elseif ($cursor['s'] !== null) {
            foreach (array_diff($visible, $cursor['s']) as $gained) {
                $resync[] = $gained;
                unset($positions[$gained]);
            }

            foreach (array_diff($cursor['s'], $visible) as $lost) {
                if (SyncEntities::get($lost) !== null && SyncScope::moduleOff($business, $lost)) {
                    $hidden[] = $lost;
                } else {
                    $purge[] = $lost;
                }
                unset($positions[$lost]);
            }
        }

        $read = $wanted === null ? $visible : array_values(array_intersect($visible, $wanted));
        $changes = [];
        $deletes = [];
        $hasMore = false;
        $budget = $limit;

        foreach ($read as $entity) {
            if ($budget <= 0) {
                $hasMore = true;
                break;
            }

            $since = isset($positions[$entity]) ? SyncScope::encodePosition(...$positions[$entity]) : null;

            try {
                $page = SyncScope::rows($business, $user, $entity, $since, $budget);
            } catch (InvalidArgumentException) {
                // A position that no longer reads: that entity starts again.
                $page = SyncScope::rows($business, $user, $entity, null, $budget);
                $resync[] = $entity;
            }

            if ($page['rows'] !== []) {
                $changes[$entity] = $page['rows'];
            }

            if ($page['deletes'] !== []) {
                $deletes[$entity] = $page['deletes'];
            }

            if ($page['next'] !== null) {
                $positions[$entity] = SyncScope::position($page['next']);
            }

            $budget -= count($page['rows']) + count($page['deletes']);
            $hasMore = $hasMore || $page['has_more'];

            if ($page['has_more']) {
                // Finish this entity before the next one (download order: config, masters, balances, history).
                break;
            }
        }

        // Positions only for entities the person may still see.
        $positions = array_intersect_key($positions, array_flip($visible));
        $next = SyncCursor::encode($positions, $visible);
        $now = now();

        $config = [
            'enabled_modules' => self::enabledModules($business),
            'resync_entities' => array_values(array_unique($resync)),
            'purge_entities' => array_values(array_unique($purge)),
            'hidden_entities' => array_values(array_unique($hidden)),
            'entities' => $visible,
            'history_from' => SyncSettings::historyFrom(),
            'server_time' => $now->toIso8601String(),
            'settings' => SyncQueueSettings::phoneConfig(),
            'messages' => self::messages($resync, $purge, $hidden),
        ];

        self::remember($request, $business, $user, $cursor['t'] === null || $resync === ['*'], $wanted === null && ! $hasMore, $config);

        $body = [
            'changes' => $request->query('format') === 'srs' ? self::feed($changes, $deletes) : (object) $changes,
            'deletes' => (object) $deletes,
            'server_time' => $now->toIso8601String(),
            'next_since' => $next,
            'next_cursor' => $next,
            'has_more' => $hasMore,
            'config' => $config,
        ];

        if ($request->query('format') === 'srs') {
            unset($body['deletes']);
        }

        return response()->json($body);
    }

    /** @return list<string>|null */
    private static function wanted(mixed $value): ?array
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }

        $list = is_array($value) ? $value : explode(',', (string) $value);
        $list = array_values(array_filter(array_map(fn ($e) => trim((string) $e), $list)));

        return $list === [] || in_array('*', $list, true) ? null : $list;
    }

    /** The SRS's flat feed. @return list<array<string, mixed>> */
    private static function feed(array $changes, array $deletes): array
    {
        $out = [];

        foreach ($changes as $entity => $rows) {
            foreach ($rows as $row) {
                $out[] = ['entity' => $entity, 'action' => 'upsert', 'record' => $row];
            }
        }

        foreach ($deletes as $entity => $ids) {
            foreach ($ids as $id) {
                $out[] = ['entity' => $entity, 'action' => 'delete', 'id' => $id];
            }
        }

        return $out;
    }

    /** Module keys on for the business. @return list<string> */
    private static function enabledModules(Business $business): array
    {
        return array_values(array_filter(ModuleSwitch::keys(), fn (string $key) => SyncGate::moduleOn($business, $key)));
    }

    /** Texts the phone shows for this answer (MSG-M25.05-01..03, MSG-M31.04-03). @return array<string, string> */
    private static function messages(array $resync, array $purge, array $hidden): array
    {
        $out = [];

        if ($resync === ['*']) {
            $out['core.sync.full_resync'] = __('sync.msg.full_resync');
        } elseif ($resync !== []) {
            $out['core.sync.resync_running'] = __('sync.msg.resync_running');
        }

        if ($purge !== []) {
            $out['core.sync.purged_no_access'] = __('sync.msg.purged_no_access');
        }

        if ($hidden !== []) {
            $out['core.registry.module.hidden_data'] = __('sync.msg.hidden_data', ['module' => implode(', ', array_unique(array_map(
                fn ($e) => (string) (SyncEntities::get($e)['module_key'] ?? $e), $hidden)))]);
        }

        $out['core.sync.history_online'] = __('sync.msg.history_online', ['date' => SyncSettings::historyFrom()]);

        return $out;
    }

    /** $restart: a full download begins; $reachedEnd: the feed is read to its end. */
    private static function remember(Request $request, Business $business, User $user, bool $restart, bool $reachedEnd, array $config): void
    {
        $deviceUuid = $request->attributes->get('sync.device_uuid');

        try {
            $state = SyncDeviceState::withoutGlobalScope('business')->firstOrNew([
                'business_id' => $business->getKey(),
                'user_id' => $user->getKey(),
                'device_uuid' => $deviceUuid ?? SyncDeviceState::WEB,
            ]);
            $build = $request->header('X-App-Build');
            $platform = (string) $request->header('X-App-Platform', 'android');
            $state->forceFill([
                'platform' => $deviceUuid ? (in_array($platform, ['android', 'ios'], true) ? $platform : 'android') : 'web',
                'app_build' => is_numeric($build) ? (int) $build : $state->app_build,
                'last_pull_at' => now(),
                'last_full_pull_at' => match (true) {
                    $reachedEnd && ($restart || $state->last_full_pull_at === null) => now(),
                    $restart => null,
                    default => $state->last_full_pull_at,
                },
                'last_config' => array_intersect_key($config, array_flip(['resync_entities', 'purge_entities', 'hidden_entities', 'history_from'])),
            ])->save();

            if ($deviceUuid && Str::isUuid($deviceUuid)) {
                UserDevice::query()->where('user_id', $user->getKey())->where('device_uuid', $deviceUuid)->whereNull('revoked_at')
                    ->update(['last_pull_at' => now()]);
            }
        } catch (Throwable $e) {
            Log::warning('Sync device state not saved', ['error' => $e->getMessage()]);
        }
    }
}
