<?php

namespace App\Modules\Sync\Support;

use App\Modules\Sync\Models\SyncTombstone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * FR-M25.05-06 tombstones for synced records deleted for good.
 *
 *  - observe(): called once at boot (AppServiceProvider, SHARED CHANGES);
 *    listens to "deleted" of every synced model without soft deletes, and to
 *    "forceDeleted" of those with them, and writes one sync_tombstones row in
 *    the same transaction as the delete (FR-M25.05-03 spirit).
 *  - record(): for code that deletes with a query instead of a model.
 *  - prune(): removes rows older than sync.tombstone_days (daily schedule).
 *
 * A delete made with a bare query builder (no model event) leaves no
 * tombstone unless that code calls record(). Added by hand.
 */
final class Tombstones
{
    private static bool $observing = false;

    public static function observe(): void
    {
        if (self::$observing) {
            return;
        }

        self::$observing = true;
        $byModel = [];

        foreach (SyncEntities::all() as $entity => $def) {
            if (($def['scope'] ?? 'business') !== 'business') {
                continue;
            }
            $byModel[$def['model']] ??= $entity;
        }

        foreach ($byModel as $model => $entity) {
            $event = in_array(SoftDeletes::class, class_uses_recursive($model), true) ? 'forceDeleted' : 'deleted';
            $model::$event(fn (Model $record) => self::record($entity, $record));
        }
    }

    public static function record(string $entity, Model|string $record, ?string $businessId = null): void
    {
        try {
            $id = $record instanceof Model ? (string) $record->getKey() : $record;
            $businessId ??= $record instanceof Model ? $record->getAttribute('business_id') : null;

            SyncTombstone::query()->create([
                'business_id' => $businessId,
                'entity' => $entity,
                'record_id' => $id,
                'module_key' => SyncEntities::get($entity)['module_key'] ?? null,
                'deleted_at' => now(),
            ]);
        } catch (Throwable $e) {
            // A missing table (before the migration runs) must never stop a delete.
            if (Schema::hasTable('sync_tombstones')) {
                throw $e;
            }
        }
    }

    /** Remove tombstones older than the cursor horizon. Returns rows removed. */
    public static function prune(): int
    {
        return SyncTombstone::query()
            ->where('deleted_at', '<', now()->subDays((int) SyncSettings::get('tombstone_days')))
            ->delete();
    }
}
