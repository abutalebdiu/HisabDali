<?php

namespace App\Modules\Sync\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Sync\Models\SyncTombstone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use InvalidArgumentException;
use Throwable;

/**
 * M31.04 sync scope and M25.05 pull reads: which entities a member may pull
 * (module on + view key, FR-M25.05-05, FR-M31.04-06) and one page of one
 * entity's changes after a position. Added by hand.
 *
 *     SyncScope::rows($business, $user, 'party', $since, 500);
 *     // ['rows' => [[...record...], ...], 'deletes' => ['uuid', ...],
 *     //  'next' => 'position', 'has_more' => false, 'allowed' => true]
 *
 * $since is the entity's position from the pull cursor (SyncCursor; null =
 * from the start), an opaque string. Rows come ordered by (cursor column,
 * id); rows changed in the last sync.pull_lag_seconds wait for the next pull
 * (BR-M25.05-02 stand-in). History entities keep to the last
 * sync.history_days days (FR-M25.05-07). Records the person may not see are
 * never returned (voucher types by their view key, asset and operation
 * types by theirs, the owner's own entries). Soft-deleted records and
 * sync_tombstones rows come back as deletes (ids only, FR-M25.05-06).
 */
final class SyncScope
{
    /**
     * One page of one entity.
     *
     * @return array{rows: list<array<string, mixed>>, deletes: list<string>, next: ?string, has_more: bool, allowed: bool}
     */
    public static function rows(Business $b, User $u, string $entity, ?string $since, int $limit): array
    {
        $empty = ['rows' => [], 'deletes' => [], 'next' => $since, 'has_more' => false, 'allowed' => false];
        $def = SyncEntities::get($entity);

        if ($def === null || ! $def['pull'] || ! self::visible($b, $u, $entity)) {
            return $empty;
        }

        $empty['allowed'] = true;

        if ($limit < 1) {
            return ['has_more' => true] + $empty;
        }

        [$at, $id, $tombAt, $tombId] = self::position($since);
        $horizon = CarbonImmutable::now()->subSeconds(max(0, (int) SyncSettings::get('pull_lag_seconds')));
        $column = $def['cursor'];

        $query = self::query($b, $u, $def);
        $query->where($query->qualifyColumn($column), '<=', $horizon);

        if ($at !== null) {
            $query->where(function (Builder $w) use ($query, $column, $at, $id) {
                $w->where($query->qualifyColumn($column), '>', $at)
                    ->orWhere(fn (Builder $same) => $same->where($query->qualifyColumn($column), '=', $at)->where($query->qualifyColumn('id'), '>', (string) $id));
            });
        }

        $models = $query->orderBy($query->qualifyColumn($column))->orderBy($query->qualifyColumn('id'))
            ->limit($limit + 1)->get();

        $hasMore = $models->count() > $limit;
        $models = $models->take($limit);

        $rows = [];
        $deletes = [];
        $softDeletes = in_array(SoftDeletes::class, class_uses_recursive($def['model']), true);

        foreach ($models as $model) {
            if ($softDeletes && $model->trashed()) {
                $deletes[] = (string) $model->getKey();
            } else {
                $rows[] = self::present($entity, $model);
            }
            $at = self::stamp($model->getAttribute($column));
            $id = (string) $model->getKey();
        }

        // Tombstones of records deleted for good, after their own position.
        $room = $limit - count($rows) - count($deletes);
        if ($room > 0 && in_array($def['scope'], ['business'], true)) {
            $tombs = self::tombstones($b, $entity, $tombAt, $tombId, $horizon, $room + 1);
            $hasMore = $hasMore || $tombs->count() > $room;

            foreach ($tombs->take($room) as $tomb) {
                $deletes[] = (string) $tomb->record_id;
                $tombAt = self::stamp($tomb->deleted_at);
                $tombId = (string) $tomb->getKey();
            }
        } elseif ($room <= 0) {
            $hasMore = true;
        }

        return [
            'rows' => $rows,
            'deletes' => array_values(array_unique($deletes)),
            'next' => self::encodePosition($at, $id, $tombAt, $tombId),
            'has_more' => $hasMore,
            'allowed' => true,
        ];
    }

    /** May the member pull this entity now: module on and the view key held (FR-M25.05-05)? */
    public static function visible(Business $b, User $u, string $entity): bool
    {
        $def = SyncEntities::get($entity);

        return $def !== null && $def['pull']
            && SyncGate::moduleOn($b, $def['module_key'])
            && SyncGate::allows($b, $u, $def['view']);
    }

    /** Entities the member may pull now, in download order. @return list<string> */
    public static function visibleEntities(Business $b, User $u): array
    {
        return array_values(array_filter(SyncEntities::keys(), fn (string $e) => self::visible($b, $u, $e)));
    }

    /** Is the entity's module switched off for the business (hide, not purge)? */
    public static function moduleOff(Business $b, string $entity): bool
    {
        $def = SyncEntities::get($entity);

        return $def !== null && ! SyncGate::moduleOn($b, $def['module_key']);
    }

    /**
     * Push check for one change (FR-M31.04-05, FR-M02.03-02): null when it may
     * go on, else the error code (MODULE_DISABLED, FORBIDDEN, UNKNOWN_ENTITY,
     * UNSUPPORTED_ACTION, BUSINESS_SUSPENDED, NOT_FOUND).
     */
    public static function pushBlock(Business $b, User $u, string $entity, string $action, array $data = []): ?string
    {
        $def = SyncEntities::get($entity);

        if ($def === null) {
            return SyncErrors::UNKNOWN_ENTITY;
        }

        if (! $def['push'] || ! in_array($action, SyncEntities::ACTIONS, true)) {
            return SyncErrors::UNSUPPORTED_ACTION;
        }

        // The module first: a switched-off module holds the op whatever the payload (BR-M25.01-06).
        if (! SyncGate::moduleOn($b, $def['module_key'])) {
            return SyncGate::keys($b, $u) === null ? SyncErrors::NOT_FOUND : SyncErrors::MODULE_DISABLED;
        }

        $permission = SyncEntities::permissionFor($entity, $action, $data);

        if ($permission === false) {
            return SyncErrors::UNSUPPORTED_ACTION;
        }

        return SyncGate::check($b, $u, SyncEntities::moduleFor($entity, $data, $action), $permission, true);
    }

    /** The record as the phone stores it (columns, relations, version). @return array<string, mixed> */
    public static function present(string $entity, Model $model): array
    {
        $def = SyncEntities::get($entity) ?? [];

        if (is_callable($def['present'] ?? null)) {
            return (array) ($def['present'])($model);
        }

        $data = $model->attributesToArray();

        if (is_array($def['columns'] ?? null)) {
            $data = Arr::only($data, $def['columns']);
        }

        $data = Arr::except($data, (array) ($def['hidden'] ?? []));

        foreach ((array) ($def['with'] ?? []) as $relation) {
            if ($model->relationLoaded($relation)) {
                $related = $model->getRelation($relation);
                $data[$relation] = $related === null ? null : (method_exists($related, 'map')
                    ? $related->map(fn (Model $m) => Arr::except($m->attributesToArray(), ['client_hash']))->values()->all()
                    : Arr::except($related->attributesToArray(), ['client_hash']));
            }
        }

        $data['id'] = (string) $model->getKey();

        return $data;
    }

    /** Base query of an entity for the member: business, filters, history window, relations. */
    public static function query(Business $b, User $u, array $def): Builder
    {
        /** @var Model $model */
        $model = new $def['model'];
        $query = $model->newQueryWithoutScopes();

        match ($def['scope']) {
            'self' => $query->whereKey($b->getKey()),
            'global_or_business' => $query->where(fn (Builder $w) => $w->whereNull($model->qualifyColumn('business_id'))->orWhere($model->qualifyColumn('business_id'), $b->getKey())),
            'proposer' => $query->where($model->qualifyColumn('proposed_by'), $u->getKey()),
            default => $query->where($model->qualifyColumn('business_id'), $b->getKey()),
        };

        if (is_callable($def['filter'] ?? null)) {
            ($def['filter'])($query, $b, $u, SyncGate::keys($b, $u) ?? []);
        }

        $from = SyncSettings::historyFrom();

        if (is_callable($def['history_filter'] ?? null)) {
            ($def['history_filter'])($query, $from);
        } elseif (is_string($def['history'] ?? null)) {
            $query->where($model->qualifyColumn($def['history']), '>=', $from);
        }

        if ($def['with'] !== []) {
            $query->with($def['with']);
        }

        return $query;
    }

    /** @return \Illuminate\Support\Collection<int, SyncTombstone> */
    private static function tombstones(Business $b, string $entity, ?string $at, ?string $id, CarbonImmutable $horizon, int $take)
    {
        try {
            $query = SyncTombstone::query()->where('business_id', $b->getKey())->where('entity', $entity)
                ->where('deleted_at', '<=', $horizon);

            if ($at !== null) {
                $query->where(fn (Builder $w) => $w->where('deleted_at', '>', $at)
                    ->orWhere(fn (Builder $s) => $s->where('deleted_at', '=', $at)->where('id', '>', (string) $id)));
            }

            return $query->orderBy('deleted_at')->orderBy('id')->limit($take)->get();
        } catch (Throwable) {
            return collect(); // no tombstone table yet
        }
    }

    /** "2026-12-13 10:00:00.123456" for a cursor value. */
    private static function stamp(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->format('Y-m-d H:i:s.u');
        } catch (Throwable) {
            return (string) $value;
        }
    }

    /** Opaque entity position: [at, id, tombstone at, tombstone id]. */
    public static function encodePosition(?string $at, ?string $id, ?string $tombAt, ?string $tombId): ?string
    {
        if ($at === null && $tombAt === null) {
            return null;
        }

        return json_encode([$at, $id, $tombAt, $tombId]);
    }

    /** @return array{0: ?string, 1: ?string, 2: ?string, 3: ?string} */
    public static function position(?string $since): array
    {
        if ($since === null || $since === '') {
            return [null, null, null, null];
        }

        $value = json_decode($since, true);

        if (! is_array($value) || count($value) !== 4) {
            throw new InvalidArgumentException('bad position');
        }

        foreach ([0, 2] as $i) {
            if ($value[$i] !== null && (! is_string($value[$i]) || strtotime($value[$i]) === false)) {
                throw new InvalidArgumentException('bad position');
            }
        }

        return [$value[0], $value[1] === null ? null : (string) $value[1], $value[2], $value[3] === null ? null : (string) $value[3]];
    }
}
