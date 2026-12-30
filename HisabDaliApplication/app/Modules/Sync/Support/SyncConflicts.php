<?php

namespace App\Modules\Sync\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Sync\Models\SyncConflict;
use App\Modules\Sync\Models\SyncFailure;
use App\Support\Audit\Audit;
use App\Support\Sync\ClientId;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * M25.04 Settling a change that waits on a person, from the web page
 * (FR-M25.04-07; the phone settles its own copy the same way and sends a new
 * change with resolves_client_uuid). Added by hand.
 *
 *  - keepCurrent(): "এখনকারটা রাখুন" — nothing is sent; the row closes as resolved;
 *  - keepMine(): "আমারটা রাখুন" per field — one new update through SyncInbox
 *    (base_version = the current version, base_values = the current values,
 *    the clean fields and the fields the person kept, resolves_client_uuid);
 *    it is checked like any change, so a record that moved on again meets a
 *    new conflict;
 *  - recreate(): for a record deleted or closed meanwhile — a create with a
 *    new id and the person's values (MSG-M25.04-08, -09);
 *  - discard(): "আমার বদল বাদ দিন".
 * Each writes core.sync.conflict.resolved (choice per field or outcome).
 *
 * Also: deviceReported() (FR-M25.04-16: the phone's open-conflict count at
 * each push), remind() (NTF-16 after conflict_remind_hours, FR-M25.04-15),
 * purge() (old rows).
 */
final class SyncConflicts
{
    /** May this person settle this row? The person who made it, or the Owner (§6). */
    public static function canSettle(SyncConflict $row, User $u, Business $b): bool
    {
        return (string) $row->user_id === (string) $u->getKey() || SyncAccess::isOwner($b, $u);
    }

    /** Key the settling change needs (FR-M25.04 §7): update for keep mine, create for recreate. Null = none declared. */
    /**
     * Permission key(s) the settling change needs (any one is enough): SyncEntities::permissionFor() for an
     * entry with 'actions' (Agent C), else its 'permissions', else the sync.entity_permissions setting.
     * Empty list = any member. SyncInbox checks the same again when the change is sent.
     *
     * @return list<string>
     */
    public static function keyFor(string $entity, string $op, array $data = []): array
    {
        $entry = class_exists(SyncEntities::class) ? (SyncEntities::get($entity) ?? []) : [];

        if (array_key_exists('actions', $entry)) {
            $need = SyncEntities::permissionFor($entity, $op, $data);
        } else {
            $need = ((array) ($entry['permissions'] ?? []))[$op] ?? (((array) SyncQueueSettings::get('entity_permissions'))[$entity][$op] ?? null);
        }

        return array_values(array_filter((array) ($need === false ? [] : $need), fn ($k) => is_string($k) && $k !== ''));
    }

    public static function keepCurrent(SyncConflict $row, User $u): void
    {
        self::close($row, $u, SyncConflict::RESOLVED, ['all' => 'theirs']);
    }

    public static function discard(SyncConflict $row, User $u): void
    {
        self::close($row, $u, SyncConflict::DISCARDED, ['outcome' => 'discard']);
    }

    /**
     * Send the person's values for the fields they keep.
     *
     * @param  array<string, string>  $choices  field => mine | theirs (fields not named: theirs)
     * @return array<string, mixed> SyncInbox's answer
     */
    public static function keepMine(SyncConflict $row, User $u, Business $b, array $choices): array
    {
        $incoming = (array) $row->incoming;
        $mineData = (array) ($incoming['data'] ?? []);
        unset($mineData['id']);

        $record = self::record($b, $row);
        if ($record === null) {
            return ['status' => 'rejected', 'error_code' => 'NOT_FOUND', 'error' => __('sync_conflicts.errors.deleted')];
        }

        // The values as ConflictRule compared them (the writer's phone shape), so base_values match on the next try.
        $current = SyncInbox::serverValues((array) (SyncEntities::get($row->entity) ?? []), $record);
        $data = [];
        $base = [];
        $kept = [];

        // Clean fields always go; a conflicting field goes when the person chose "mine".
        $send = (array) $row->clean_fields;
        foreach ((array) $row->conflicts as $c) {
            $field = (string) ($c['field'] ?? '');
            if ($field !== '' && ($choices[$field] ?? 'theirs') === 'mine') {
                $send[] = $field;
                $kept[] = $field;
            }
        }

        foreach (array_unique($send) as $field) {
            $top = explode('.', $field)[0];
            if (! array_key_exists($top, $mineData)) {
                continue;
            }

            if ($field === $top || ! is_array($mineData[$top])) {
                $data[$top] = $mineData[$top];
            } else {
                $data[$top] ??= is_array($current[$top] ?? null) ? $current[$top] : [];
                data_set($data[$top], substr($field, strlen($top) + 1), data_get($mineData, $field));
            }
            $base[$top] = $current[$top] ?? null;
        }

        if ($kept === []) {
            self::keepCurrent($row, $u);

            return ['status' => 'applied', 'noop' => true];
        }

        $answer = SyncInbox::apply($b, $u, [
            'entity' => $row->entity,
            'op' => 'update',
            'client_uuid' => (string) Str::uuid7(),
            'record_id' => (string) $record->getKey(),
            'base_version' => isset($current['version']) ? (int) $current['version'] : null,
            'base_values' => $base,
            'data' => $data,
            'resolves_client_uuid' => (string) $row->client_uuid,
            'client_time' => now()->toIso8601String(),
        ]);

        $row->refresh();
        if (in_array($answer['status'] ?? null, ['applied', 'duplicate'], true)) {
            // SyncInbox closed it through resolves_client_uuid; keep the person's choice per field with it.
            $row->isOpen()
                ? self::close($row, $u, SyncConflict::RESOLVED, ['fields' => $choices])
                : $row->forceFill(['choices' => [...(array) $row->choices, 'fields' => $choices]])->save();
        } elseif (($answer['status'] ?? null) === 'conflict' && $row->isOpen()) {
            // The record moved on again: the new row (made by SyncInbox) carries the change now.
            self::close($row, $u, SyncConflict::RESOLVED, ['fields' => $choices, 'moved_to' => $answer['client_uuid'] ?? null]);
        }

        return $answer;
    }

    /** "নতুন করে তৈরি করুন": a new record with a new id and the person's values. @return array<string, mixed> */
    public static function recreate(SyncConflict $row, User $u, Business $b): array
    {
        $incoming = (array) $row->incoming;
        $data = (array) ($incoming['data'] ?? []);
        unset($data['id'], $data['version'], $data['client_uuid']);

        if ($row->kind === 'closed' && ($record = self::record($b, $row))) {
            $keep = array_diff_key($record->attributesToArray(), array_flip([
                'id', 'business_id', 'client_uuid', 'client_hash', 'version', 'status', 'number', 'flags',
                'created_by', 'created_at', 'updated_at', 'cancelled_at', 'cancelled_by', 'cancel_reason', 'reversed_at', 'reversed_by',
            ]));
            $data = [...$keep, ...$data];
        }

        $answer = SyncInbox::apply($b, $u, [
            'entity' => $row->entity,
            'op' => 'create',
            'client_uuid' => (string) Str::uuid7(),
            'data' => $data,
            'client_time' => now()->toIso8601String(),
        ]);

        if (in_array($answer['status'] ?? null, ['applied', 'duplicate'], true)) {
            self::close($row, $u, SyncConflict::RESOLVED, ['outcome' => 'recreate', 'new_id' => $answer['server_id'] ?? null]);
        }

        return $answer;
    }

    /** Close a row and write core.sync.conflict.resolved. */
    public static function close(SyncConflict $row, User $u, string $status, array $choices, bool $onlyIfOpen = false): void
    {
        if ($onlyIfOpen && ! $row->isOpen()) {
            return;
        }

        DB::transaction(function () use ($row, $u, $status, $choices) {
            $row->forceFill([
                'status' => $status,
                'choices' => $choices,
                'resolved_by' => $u->getKey(),
                'resolved_at' => now(),
            ])->save();

            Audit::record('core.sync.conflict.resolved', $row,
                summary: __('sync_conflicts.audit.resolved', ['status' => __('sync_conflicts.options.status.'.$status, [], 'bn')], 'bn'),
                meta: ['client_uuid' => $row->client_uuid, 'entity' => $row->entity, 'record_id' => $row->record_id, 'choices' => $choices],
                business: (string) $row->business_id, actor: $u);
        });
    }

    /**
     * FR-M25.04-16: each push reports the phone's open conflicts. Stored on
     * user_devices.open_conflicts; at 0, the server copies of that phone's
     * conflicts close (the person settled them on the phone, perhaps by
     * keeping the current values, which sends nothing). Agent C's push
     * endpoint calls this.
     */
    public static function deviceReported(Business $b, User $u, ?string $deviceUuid, int $openConflicts): void
    {
        if (! ClientId::isValid($deviceUuid)) {
            return;
        }

        $deviceUuid = strtolower((string) $deviceUuid);

        if (Schema::hasColumn('user_devices', 'open_conflicts')) {
            DB::table('user_devices')->where('user_id', $u->getKey())->where('device_uuid', $deviceUuid)
                ->update(['open_conflicts' => max(0, $openConflicts), 'updated_at' => now()]);
        }

        if ($openConflicts === 0) {
            SyncConflict::withoutGlobalScope('business')->where('business_id', $b->getKey())
                ->where('user_id', $u->getKey())->where('device_uuid', $deviceUuid)->where('status', SyncConflict::OPEN)
                ->each(fn (SyncConflict $row) => self::close($row, $u, SyncConflict::RESOLVED, ['outcome' => 'settled_on_phone']));
        }
    }

    /** Open conflicts per member of a business (PG-A62, MSG-M25.04-17). @return array<string, int> user id => count */
    public static function openByUser(Business $b): array
    {
        return SyncConflict::withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', SyncConflict::OPEN)
            ->selectRaw('user_id, count(*) as n')->groupBy('user_id')->pluck('n', 'user_id')
            ->map(fn ($n) => (int) $n)->all();
    }

    /**
     * NTF-16 to the maker when a conflict has waited conflict_remind_hours,
     * then again every as many hours (FR-M25.04-15). Hourly, routes/console.php.
     * Returns the number of reminders sent.
     */
    public static function remind(?CarbonInterface $now = null): int
    {
        $now ??= now();
        $hours = max(1, (int) SyncQueueSettings::get('conflict_remind_hours'));
        $due = $now->copy()->subHours($hours);
        $sent = 0;

        SyncConflict::withoutGlobalScope('business')->where('status', SyncConflict::OPEN)->whereNotNull('user_id')
            ->where('created_at', '<=', $due)
            ->where(fn ($q) => $q->whereNull('reminded_at')->orWhere('reminded_at', '<=', $due))
            ->orderBy('business_id')->get()
            ->groupBy(fn (SyncConflict $r) => $r->business_id.'|'.$r->user_id)
            ->each(function ($rows) use ($now, &$sent) {
                /** @var SyncConflict $first */
                $first = $rows->first();
                $business = Business::query()->find($first->business_id);
                $days = max(1, (int) floor($rows->min('created_at')->diffInHours($now) / 24));

                if ($business && class_exists(\App\Modules\Notifications\Support\Notify::class)) {
                    \App\Modules\Notifications\Support\Notify::send($business, [(string) $first->user_id], (string) SyncQueueSettings::get('notify_type'), [
                        'n' => $rows->count(),
                        'days' => $days,
                        'title' => __('sync_conflicts.title', [], 'bn'),
                        'body' => __('sync_conflicts.msg.reminder', ['n' => $rows->count(), 'days' => $days], 'bn'),
                        '_dedupe' => 'sync-'.$first->user_id.'-'.$now->format('Ymd'),
                    ], route('panel.sync_conflicts.index', absolute: false));
                    $sent++;
                }

                SyncConflict::withoutGlobalScope('business')->whereIn('id', $rows->pluck('id'))->update(['reminded_at' => $now]);
            });

        return $sent;
    }

    /** Delete closed conflicts and closed failures older than closed_keep_days (daily). @return array<string, int> */
    public static function purge(?CarbonInterface $now = null): array
    {
        $before = \App\Support\Privacy\Retention::before('sync_results', ($now ?? now())->copy()->subDays(max(1, (int) SyncQueueSettings::get('closed_keep_days'))), $now);

        return [
            'conflicts' => \App\Support\Privacy\Retention::free(SyncConflict::withoutGlobalScope('business'), 'sync_results', 'business_id', ['user_id'])->where('status', '!=', SyncConflict::OPEN)->where('updated_at', '<', $before)->delete(),
            'failures' => \App\Support\Privacy\Retention::free(SyncFailure::withoutGlobalScope('business'), 'sync_results', 'business_id', ['user_id'])->where('status', '!=', SyncFailure::OPEN)->where('updated_at', '<', $before)->delete(),
        ];
    }

    /** The record a row is about, in its business. */
    public static function record(Business $b, SyncConflict $row): ?Model
    {
        $entry = class_exists(SyncEntities::class) ? SyncEntities::get($row->entity) : null;
        $model = is_array($entry) ? ($entry['model'] ?? null) : null;

        if (! is_string($model) || ! class_exists($model) || ! ClientId::isValid($row->record_id)) {
            return null;
        }

        return $model::withoutGlobalScopes()->where('business_id', $b->getKey())->whereKey($row->record_id)->first();
    }
}
