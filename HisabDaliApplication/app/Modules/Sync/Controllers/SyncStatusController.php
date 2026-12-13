<?php

namespace App\Modules\Sync\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\User;
use App\Modules\Sync\Models\SyncConflict;
use App\Modules\Sync\Models\SyncDeviceState;
use App\Modules\Sync\Support\SyncEntities;
use App\Modules\Sync\Support\SyncErrors;
use App\Modules\Sync\Support\SyncGate;
use App\Modules\Sync\Support\SyncQueueSettings;
use App\Modules\Sync\Support\SyncScope;
use App\Modules\Sync\Support\SyncSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * M25.05 GET panel/api/sync/status (route name panel.api_sync_status).
 * Added by hand. What the phone (or a support person in the panel) needs
 * before it syncs: the business state, this device's last push and pull,
 * the entities this person may pull and the actions each may push now
 * (module on + permission, FR-M31.04-05), open conflicts, and the queue
 * settings (SyncQueueSettings::phoneConfig). Reads only.
 */
class SyncStatusController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var Business $business */
        $business = CurrentBusiness::get();
        /** @var User $user */
        $user = $request->user();
        $deviceUuid = $request->attributes->get('sync.device_uuid');

        $entities = [];
        foreach (SyncScope::visibleEntities($business, $user) as $entity) {
            $def = SyncEntities::get($entity);
            $actions = [];

            foreach (array_keys((array) ($def['actions'] ?? [])) as $action) {
                // Types decide some keys (vouchers, assets, operations): those are checked per op.
                if (SyncScope::pushBlock($business, $user, $entity, $action) === null) {
                    $actions[] = $action;
                }
            }

            $entities[$entity] = [
                'module' => $def['module_key'],
                'tier' => $def['tier'],
                'history' => $def['history'] !== null,
                'push' => $actions,
                'schema' => $def['schema'] ?? 1,
            ];
        }

        $state = SyncDeviceState::withoutGlobalScope('business')
            ->where('business_id', $business->getKey())
            ->where('user_id', $user->getKey())
            ->where('device_uuid', $deviceUuid ?? SyncDeviceState::WEB)
            ->first();

        try {
            $openConflicts = SyncConflict::withoutGlobalScopes()->where('business_id', $business->getKey())
                ->where('user_id', $user->getKey())->where('status', SyncConflict::OPEN)->count();
        } catch (Throwable) {
            $openConflicts = null;
        }

        $writeBlock = SyncGate::writeBlock($business);

        return response()->json([
            'server_time' => now()->toIso8601String(),
            'business' => [
                'id' => (string) $business->getKey(),
                'name' => $business->name,
                'status' => $business->status,
                'limited' => SyncGate::limited($business),
                'push_allowed' => $writeBlock === null,
                'push_block' => $writeBlock === null ? null : SyncErrors::body($writeBlock)['error'],
            ],
            'device' => [
                'device_uuid' => $deviceUuid,
                'last_pull_at' => $state?->last_pull_at?->toIso8601String(),
                'last_full_pull_at' => $state?->last_full_pull_at?->toIso8601String(),
                'last_push_at' => $state?->last_push_at?->toIso8601String(),
                'last_push_counts' => $state?->last_push_counts ?? (object) [],
                'pending_ops' => $state?->pending_ops,
            ],
            'open_conflicts' => $openConflicts,
            'entities' => (object) $entities,
            'history_from' => SyncSettings::historyFrom(),
            'settings' => SyncQueueSettings::phoneConfig(),
        ]);
    }
}
